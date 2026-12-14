package com.medikin.app.notifications

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.os.PowerManager
import androidx.core.content.ContextCompat
import com.medikin.app.data.remote.ApiClient

class ReminderReceiver : BroadcastReceiver() {

    companion object {
        const val ACTION_STOP_ALARM = "com.medikin.app.ACTION_RECEIVER_STOP_ALARM"
        const val ACTION_SNOOZE_ALARM = "com.medikin.app.ACTION_RECEIVER_SNOOZE_ALARM"
    }

    override fun onReceive(context: Context, intent: Intent) {
        val pm = context.getSystemService(Context.POWER_SERVICE) as? PowerManager
        val wakeLock = pm?.newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "MediKin:AlarmWakeLock")
        try {
            wakeLock?.acquire(10_000L)
            handleReceive(context, intent)
        } finally {
            if (wakeLock?.isHeld == true) {
                try { wakeLock.release() } catch (_: Exception) {}
            }
        }
    }

    private fun handleReceive(context: Context, intent: Intent) {
        val adapter = AndroidNotificationAdapter(context)
        val api = ApiClient(context)

        when (intent.action) {
            ACTION_STOP_ALARM -> {
                context.stopService(Intent(context, AlarmSoundService::class.java))
                return
            }
            ACTION_SNOOZE_ALARM -> {
                context.stopService(Intent(context, AlarmSoundService::class.java))
                val reqCode = intent.getIntExtra(AndroidNotificationAdapter.EXTRA_NOTIF_ID, 1001)
                val medName = intent.getStringExtra(AndroidNotificationAdapter.EXTRA_MED_NAME) ?: "Medication"
                val patName = intent.getStringExtra(AndroidNotificationAdapter.EXTRA_PATIENT_NAME) ?: "Patient"
                val schedTime = intent.getStringExtra(AndroidNotificationAdapter.EXTRA_SCHEDULED_TIME) ?: ""
                adapter.scheduleSnoozeAlarm(reqCode, medName, patName, schedTime, api.snoozeMinutes)
                return
            }
        }

        val mode = intent.getStringExtra(AndroidNotificationAdapter.EXTRA_REMINDER_MODE) ?: "normal"
        val medName = intent.getStringExtra(AndroidNotificationAdapter.EXTRA_MED_NAME) ?: "Medication"
        val patName = intent.getStringExtra(AndroidNotificationAdapter.EXTRA_PATIENT_NAME) ?: "Patient"
        val schedTime = intent.getStringExtra(AndroidNotificationAdapter.EXTRA_SCHEDULED_TIME) ?: ""
        val displayTime = AndroidNotificationAdapter.formatTime12h(schedTime)
        val id = intent.getIntExtra(AndroidNotificationAdapter.EXTRA_NOTIF_ID, 1001)

        if (mode == "persistent_alarm") {
            val svcIntent = Intent(context, AlarmSoundService::class.java).apply {
                action = AlarmSoundService.ACTION_START
                putExtra(AndroidNotificationAdapter.EXTRA_MED_NAME, medName)
                putExtra(AndroidNotificationAdapter.EXTRA_PATIENT_NAME, patName)
                putExtra(AndroidNotificationAdapter.EXTRA_SCHEDULED_TIME, schedTime)
                putExtra(AndroidNotificationAdapter.EXTRA_NOTIF_ID, id)
            }
            ContextCompat.startForegroundService(context, svcIntent)
        } else {
            val title = if (api.lockscreenPrivacy) "MediKin Reminder" else (intent.getStringExtra(AndroidNotificationAdapter.EXTRA_TITLE) ?: "MediKin Reminder")
            val body = if (api.lockscreenPrivacy) "You have a scheduled dose at $displayTime." else (intent.getStringExtra(AndroidNotificationAdapter.EXTRA_BODY) ?: "You have a scheduled medication.")
            adapter.showImmediateReminder(title, body, id)
        }

        // Automatically schedule the next day's recurring alarm if this wasn't a one-off snooze
        if (id < 50000 && schedTime.length >= 5 && !schedTime.contains("Snoozed")) {
            adapter.scheduleDailyReminder(id, medName, patName, schedTime.take(5), mode)
        }
    }
}
