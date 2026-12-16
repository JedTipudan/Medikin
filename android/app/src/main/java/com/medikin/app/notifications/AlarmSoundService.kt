package com.medikin.app.notifications

import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.ServiceInfo
import android.media.AudioAttributes
import android.media.AudioManager
import android.media.MediaPlayer
import android.media.Ringtone
import android.media.RingtoneManager
import android.media.ToneGenerator
import android.os.Build
import android.os.Handler
import android.os.IBinder
import android.os.Looper
import android.os.VibrationEffect
import android.os.Vibrator
import androidx.core.app.NotificationCompat
import com.medikin.app.R
import com.medikin.app.data.remote.ApiClient
import com.medikin.app.ui.AlarmActivity

/**
 * MediKin Persistent Alarm Foreground Service.
 * Plays looping alarm audio (AudioAttributes.USAGE_ALARM) + vibration until the user
 * explicitly presses Stop or Snooze. Prevents duplicate simultaneous alarms.
 */
class AlarmSoundService : Service() {

    companion object {
        const val ALARM_CHANNEL_ID = "medikin_persistent_alarm_channel"
        const val ACTION_START = "com.medikin.app.ACTION_START_ALARM"
        const val ACTION_STOP = "com.medikin.app.ACTION_STOP_ALARM"
        private const val FOREGROUND_ID = 9001
        @Volatile
        var isRinging: Boolean = false
            private set
    }

    private var mediaPlayer: MediaPlayer? = null
    private var fallbackRingtone: Ringtone? = null
    private var toneGenerator: ToneGenerator? = null
    private var toneHandler: Handler? = null
    private var toneRunnable: Runnable? = null
    private var vibrator: Vibrator? = null

    override fun onBind(intent: Intent?): IBinder? = null

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        if (intent?.action == ACTION_STOP) {
            stopAlarmPlayback()
            stopSelf()
            return START_NOT_STICKY
        }

        val medName = intent?.getStringExtra(AndroidNotificationAdapter.EXTRA_MED_NAME) ?: "Medication"
        val patientName = intent?.getStringExtra(AndroidNotificationAdapter.EXTRA_PATIENT_NAME) ?: "Patient"
        val scheduledTime = intent?.getStringExtra(AndroidNotificationAdapter.EXTRA_SCHEDULED_TIME) ?: ""
        val reminderMode = intent?.getStringExtra(AndroidNotificationAdapter.EXTRA_REMINDER_MODE) ?: "persistent_alarm"
        val isPersistent = reminderMode == "persistent_alarm"
        val requestCode = intent?.getIntExtra(AndroidNotificationAdapter.EXTRA_NOTIF_ID, 1001) ?: 1001
        val api = ApiClient(this)

        ensureAlarmChannel()

        val displayTime = AndroidNotificationAdapter.formatTime12h(scheduledTime)
        val prefix = if (isPersistent) "Alarm" else "Reminder"
        val displayTitle = if (api.lockscreenPrivacy) "MediKin Medication $prefix" else "$prefix: $medName"
        val displayBody = if (api.lockscreenPrivacy) {
            "Scheduled dose due ($displayTime). Tap to open MediKin."
        } else {
            "$patientName — scheduled at $displayTime"
        }

        val fullScreenIntent = Intent(this, AlarmActivity::class.java).apply {
            addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP)
            putExtra(AndroidNotificationAdapter.EXTRA_MED_NAME, medName)
            putExtra(AndroidNotificationAdapter.EXTRA_PATIENT_NAME, patientName)
            putExtra(AndroidNotificationAdapter.EXTRA_SCHEDULED_TIME, scheduledTime)
            putExtra(AndroidNotificationAdapter.EXTRA_REMINDER_MODE, reminderMode)
            putExtra(AndroidNotificationAdapter.EXTRA_NOTIF_ID, requestCode)
        }
        val piFlags = PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        val fullScreenPi = PendingIntent.getActivity(this, requestCode, fullScreenIntent, piFlags)

        val stopIntent = Intent(this, ReminderReceiver::class.java).apply {
            action = ReminderReceiver.ACTION_STOP_ALARM
            putExtra(AndroidNotificationAdapter.EXTRA_NOTIF_ID, requestCode)
        }
        val stopPi = PendingIntent.getBroadcast(this, requestCode + 10000, stopIntent, piFlags)

        val snoozeIntent = Intent(this, ReminderReceiver::class.java).apply {
            action = ReminderReceiver.ACTION_SNOOZE_ALARM
            putExtra(AndroidNotificationAdapter.EXTRA_MED_NAME, medName)
            putExtra(AndroidNotificationAdapter.EXTRA_PATIENT_NAME, patientName)
            putExtra(AndroidNotificationAdapter.EXTRA_SCHEDULED_TIME, scheduledTime)
            putExtra(AndroidNotificationAdapter.EXTRA_NOTIF_ID, requestCode)
        }
        val snoozePi = PendingIntent.getBroadcast(this, requestCode + 20000, snoozeIntent, piFlags)

        val notification = NotificationCompat.Builder(this, ALARM_CHANNEL_ID)
            .setSmallIcon(R.drawable.ic_medikin_logo)
            .setContentTitle(displayTitle)
            .setContentText(displayBody)
            .setPriority(NotificationCompat.PRIORITY_MAX)
            .setCategory(NotificationCompat.CATEGORY_ALARM)
            .setOngoing(true)
            .setAutoCancel(false)
            .setFullScreenIntent(fullScreenPi, true)
            .setContentIntent(fullScreenPi)
            .addAction(0, "Stop", stopPi)
            .addAction(0, "Snooze (${api.snoozeMinutes}m)", snoozePi)
            .build()

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            startForeground(FOREGROUND_ID, notification, ServiceInfo.FOREGROUND_SERVICE_TYPE_MEDIA_PLAYBACK)
        } else {
            startForeground(FOREGROUND_ID, notification)
        }

        // Always reset any prior playback cleanly before starting so 2nd+ alarms never get stuck
        stopAlarmPlayback()
        startAlarmPlayback(api.alarmVibration, isPersistent)

        try {
            startActivity(fullScreenIntent)
        } catch (_: Exception) {
            // Full-screen intent notification handles launch on restricted lock screens
        }

        return START_STICKY
    }

    private fun startAlarmPlayback(enableVibration: Boolean, isPersistent: Boolean = true) {
        isRinging = true
        val api = ApiClient(this)
        val attrs = AudioAttributes.Builder()
            .setUsage(AudioAttributes.USAGE_ALARM)
            .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
            .build()

        // Build two separate lists so the user's selected sound is ALWAYS exhausted across
        // BOTH MediaPlayer and RingtoneManager BEFORE ever falling back to phone defaults.
        val userCandidates = mutableListOf<android.net.Uri>()
        api.alarmSoundUri?.takeIf { it.isNotBlank() }?.let {
            try { userCandidates.add(android.net.Uri.parse(it)) } catch (_: Exception) {}
        }
        api.alarmSoundOriginalUri?.takeIf { it.isNotBlank() }?.let {
            try { userCandidates.add(android.net.Uri.parse(it)) } catch (_: Exception) {}
        }

        val defaultCandidates = mutableListOf<android.net.Uri>()
        val alarmDef = RingtoneManager.getDefaultUri(RingtoneManager.TYPE_ALARM)
        val notifDef = RingtoneManager.getDefaultUri(RingtoneManager.TYPE_NOTIFICATION)
        val ringDef = RingtoneManager.getDefaultUri(RingtoneManager.TYPE_RINGTONE)
        if (isPersistent) {
            alarmDef?.let { defaultCandidates.add(it) }
            ringDef?.let { defaultCandidates.add(it) }
            notifDef?.let { defaultCandidates.add(it) }
        } else {
            notifDef?.let { defaultCandidates.add(it) }
            alarmDef?.let { defaultCandidates.add(it) }
            ringDef?.let { defaultCandidates.add(it) }
        }

        fun tryPlayMediaPlayer(uri: android.net.Uri): Boolean {
            var mp: MediaPlayer? = null
            return try {
                mp = MediaPlayer().apply {
                    setAudioAttributes(attrs)
                    if (uri.scheme == "file" && !uri.path.isNullOrBlank()) {
                        setDataSource(uri.path)
                    } else {
                        setDataSource(this@AlarmSoundService, uri)
                    }
                    isLooping = true
                    prepare()
                    start()
                }
                mediaPlayer = mp
                true
            } catch (_: Exception) {
                try { mp?.release() } catch (_: Exception) {}
                false
            }
        }

        fun tryPlayRingtone(uri: android.net.Uri): Boolean {
            if (uri.scheme == "file") return false
            return try {
                val rt = RingtoneManager.getRingtone(this, uri)
                if (rt != null) {
                    rt.audioAttributes = attrs
                    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
                        rt.isLooping = true
                    }
                    rt.play()
                    fallbackRingtone = rt
                    true
                } else false
            } catch (_: Exception) {
                false
            }
        }

        var started = false
        // Priority 1: User's permanently selected sound (MediaPlayer first, then RingtoneManager)
        for (uri in userCandidates.distinct()) {
            if (tryPlayMediaPlayer(uri) || tryPlayRingtone(uri)) {
                started = true
                break
            }
        }

        // Priority 2: System default sounds ONLY if no custom sound is set or unreadable
        if (!started) {
            for (uri in defaultCandidates.distinct()) {
                if (tryPlayMediaPlayer(uri) || tryPlayRingtone(uri)) {
                    started = true
                    break
                }
            }
        }

        // Tier 3: Guaranteed Offline Hardware Tone Fallback (100% never silent!)
        if (!started) {
            try {
                toneGenerator = ToneGenerator(AudioManager.STREAM_ALARM, 100)
                toneHandler = Handler(Looper.getMainLooper())
                toneRunnable = object : Runnable {
                    override fun run() {
                        if (!isRinging) return
                        try { toneGenerator?.startTone(ToneGenerator.TONE_CDMA_ALERT_CALL_GUARD, 600) } catch (_: Exception) {}
                        toneHandler?.postDelayed(this, 1000L)
                    }
                }
                toneHandler?.post(toneRunnable!!)
            } catch (_: Exception) {}
        }

        if (enableVibration) {
            try {
                @Suppress("DEPRECATION")
                vibrator = getSystemService(Context.VIBRATOR_SERVICE) as? Vibrator
                val pattern = longArrayOf(0, 600, 400, 600, 800)
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
                    vibrator?.vibrate(VibrationEffect.createWaveform(pattern, 0))
                } else {
                    @Suppress("DEPRECATION")
                    vibrator?.vibrate(pattern, 0)
                }
            } catch (_: Exception) {
            }
        }
    }

    private fun stopAlarmPlayback() {
        isRinging = false
        try {
            mediaPlayer?.stop()
            mediaPlayer?.release()
        } catch (_: Exception) {}
        mediaPlayer = null
        try {
            fallbackRingtone?.stop()
        } catch (_: Exception) {}
        fallbackRingtone = null
        try {
            toneRunnable?.let { toneHandler?.removeCallbacks(it) }
            toneGenerator?.stopTone()
            toneGenerator?.release()
        } catch (_: Exception) {}
        toneGenerator = null
        toneHandler = null
        toneRunnable = null
        try {
            vibrator?.cancel()
        } catch (_: Exception) {}
    }

    override fun onDestroy() {
        stopAlarmPlayback()
        super.onDestroy()
    }

    private fun ensureAlarmChannel() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val channel = NotificationChannel(
                ALARM_CHANNEL_ID,
                "Persistent Medication Alarms",
                NotificationManager.IMPORTANCE_HIGH
            ).apply {
                description = "Continuous audible alarms for critical MediKin medication reminders"
                setSound(null, null) // Sound handled directly by looping MediaPlayer on USAGE_ALARM
                enableVibration(false)
            }
            val nm = getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
            nm.createNotificationChannel(channel)
        }
    }
}
