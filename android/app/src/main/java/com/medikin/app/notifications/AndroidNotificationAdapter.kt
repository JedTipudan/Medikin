package com.medikin.app.notifications

import android.app.AlarmManager
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.os.Build
import androidx.core.app.NotificationCompat
import com.medikin.app.R
import com.medikin.app.data.local.MediKinDatabaseHelper
import com.medikin.app.data.remote.ApiClient
import com.medikin.app.ui.MainActivity
import java.util.Calendar
import java.util.Locale
import java.util.TimeZone

/**
 * Native Android Notification & Exact Alarm Adapter.
 * Supports both Normal Reminder and Persistent Alarm modes per medication,
 * uses AlarmManager exact scheduling where Android permits, cancels outdated alarms,
 * schedules snoozes, and restores alarms after reboot or timezone changes.
 */
class AndroidNotificationAdapter(private val context: Context) {

    companion object {
        const val CHANNEL_ID = "medikin_reminders_channel_v2"
        const val EXTRA_TITLE = "extra_title"
        const val EXTRA_BODY = "extra_body"
        const val EXTRA_NOTIF_ID = "extra_notif_id"
        const val EXTRA_REMINDER_MODE = "extra_reminder_mode"
        const val EXTRA_MED_NAME = "extra_med_name"
        const val EXTRA_PATIENT_NAME = "extra_patient_name"
        const val EXTRA_SCHEDULED_TIME = "extra_scheduled_time"

        /** Philippine Standard Time (UTC+8) — used consistently across scheduling and display. */
        val PH_TIMEZONE: TimeZone = TimeZone.getTimeZone("Asia/Manila")

        /**
         * Converts 24-hour HH:mm strings (e.g. "13:00", "18:30", "13:00 (Snoozed)")
         * into human-friendly 12-hour AM/PM format (e.g. "1:00 PM", "6:30 PM", "1:00 PM (Snoozed)").
         */
        fun formatTime12h(raw: String): String {
            val trimmed = raw.trim()
            if (trimmed.isEmpty()) return ""
            if (trimmed.contains(",")) {
                return trimmed.split(",").map { formatTime12h(it) }.filter { it.isNotEmpty() }.joinToString(", ")
            }
            val suffixTag = if (trimmed.contains("(Snoozed)")) " (Snoozed)" else ""
            val core = trimmed.substringBefore(" ").trim()
            val parts = core.split(":")
            val h = parts.getOrNull(0)?.toIntOrNull() ?: return trimmed
            val m = parts.getOrNull(1)?.toIntOrNull() ?: 0
            val ampm = if (h >= 12) "PM" else "AM"
            val h12 = when {
                h % 24 == 0 -> 12
                h % 24 > 12 -> (h % 24) - 12
                else -> h % 24
            }
            return String.format(Locale.US, "%d:%02d %s%s", h12, m, ampm, suffixTag)
        }
    }

    init {
        ensureChannel()
    }

    private fun ensureChannel() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val soundUri = android.media.RingtoneManager.getDefaultUri(android.media.RingtoneManager.TYPE_NOTIFICATION)
            val attrs = android.media.AudioAttributes.Builder()
                .setUsage(android.media.AudioAttributes.USAGE_NOTIFICATION_RINGTONE)
                .setContentType(android.media.AudioAttributes.CONTENT_TYPE_SONIFICATION)
                .build()
            val channel = NotificationChannel(
                CHANNEL_ID,
                "Medication Reminders",
                NotificationManager.IMPORTANCE_HIGH
            ).apply {
                description = "Scheduled medication reminders with sound from MediKin"
                enableVibration(true)
                setSound(soundUri, attrs)
            }
            val nm = context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
            nm.createNotificationChannel(channel)
        }
    }

    fun canScheduleExactAlarms(): Boolean {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.S) return true
        val am = context.getSystemService(Context.ALARM_SERVICE) as AlarmManager
        return am.canScheduleExactAlarms()
    }

    fun showImmediateReminder(title: String, body: String, notifId: Int = 1001) {
        ensureChannel()
        val openIntent = Intent(context, MainActivity::class.java).apply {
            addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP)
        }
        val piFlags = PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        val openPi = PendingIntent.getActivity(context, notifId + 40000, openIntent, piFlags)
        val api = ApiClient(context)
        val chosenUri = (api.alarmSoundOriginalUri ?: api.alarmSoundUri)
            ?.takeIf { it.isNotBlank() }
            ?.let { try { android.net.Uri.parse(it) } catch (_: Exception) { null } }
        val soundUri = chosenUri?.takeIf { it.scheme != "file" }
            ?: android.media.RingtoneManager.getDefaultUri(android.media.RingtoneManager.TYPE_NOTIFICATION)

        val notification = NotificationCompat.Builder(context, CHANNEL_ID)
            .setSmallIcon(R.drawable.ic_medikin_logo)
            .setContentTitle(title)
            .setContentText(body)
            .setSound(soundUri)
            .setPriority(NotificationCompat.PRIORITY_HIGH)
            .setContentIntent(openPi)
            .setAutoCancel(true)
            .build()

        val nm = context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        nm.notify(notifId, notification)

        // Also play user's cached custom sound once on USAGE_ALARM if a custom sound was selected
        val customPath = api.alarmSoundUri?.takeIf { it.startsWith("file://") }?.let {
            try { android.net.Uri.parse(it).path } catch (_: Exception) { null }
        }
        if (!customPath.isNullOrBlank()) {
            try {
                val mp = android.media.MediaPlayer().apply {
                    setAudioAttributes(
                        android.media.AudioAttributes.Builder()
                            .setUsage(android.media.AudioAttributes.USAGE_ALARM)
                            .setContentType(android.media.AudioAttributes.CONTENT_TYPE_SONIFICATION)
                            .build()
                    )
                    setDataSource(customPath)
                    isLooping = false
                    setOnCompletionListener { player -> try { player.release() } catch (_: Exception) {} }
                    prepare()
                    start()
                }
                mp.setOnErrorListener { player, _, _ -> try { player.release() } catch (_: Exception) {}; true }
            } catch (_: Exception) {}
        }
    }

    fun scheduleDailyReminder(
        requestCode: Int,
        medicationName: String,
        patientName: String,
        hhmm: String,
        reminderMode: String = "normal"
    ) {
        val timeSlots = hhmm.split(",").map { it.trim() }.filter { it.contains(":") }
        val slotsToSchedule = if (timeSlots.isEmpty()) listOf("08:00") else timeSlots
        val nowMs = System.currentTimeMillis()
        slotsToSchedule.forEachIndexed { idx, slot ->
            val parts = slot.split(":")
            val hour = parts.getOrNull(0)?.toIntOrNull() ?: 8
            val minute = parts.getOrNull(1)?.toIntOrNull() ?: 0

            val cal = Calendar.getInstance(PH_TIMEZONE).apply {
                timeInMillis = nowMs
                set(Calendar.HOUR_OF_DAY, hour)
                set(Calendar.MINUTE, minute)
                set(Calendar.SECOND, 0)
                set(Calendar.MILLISECOND, 0)
                if (timeInMillis <= nowMs + 1_000L) {
                    add(Calendar.DAY_OF_YEAR, 1)
                }
            }
            val slotReqCode = if (idx == 0) requestCode else (requestCode * 100 + idx)
            scheduleAtMillis(slotReqCode, medicationName, patientName, slot, reminderMode, cal.timeInMillis)
        }
    }

    fun scheduleSnoozeAlarm(
        requestCode: Int,
        medicationName: String,
        patientName: String,
        scheduledTime: String,
        snoozeMinutes: Int
    ) {
        val triggerAt = System.currentTimeMillis() + (snoozeMinutes * 60_000L)
        scheduleAtMillis(
            requestCode + 50000,
            medicationName,
            patientName,
            "$scheduledTime (Snoozed)",
            "persistent_alarm",
            triggerAt
        )
    }

    fun cancelReminder(requestCode: Int) {
        val intent = Intent(context, ReminderReceiver::class.java)
        val flags = PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        val pi = PendingIntent.getBroadcast(context, requestCode, intent, flags)
        val am = context.getSystemService(Context.ALARM_SERVICE) as AlarmManager
        am.cancel(pi)
    }

    fun rescheduleAllActiveAlarms(db: MediKinDatabaseHelper) {
        val api = ApiClient(context)
        if (!api.remindersEnabled) return
        val email = api.currentAccountEmail ?: return
        val meds = db.getMedications(accountEmail = email)
        for (med in meds) {
            if (med.status == "active") {
                scheduleDailyReminder(med.id.toInt(), med.name, med.patientName, med.scheduleTime, med.reminderMode)
            }
        }
    }

    private fun scheduleAtMillis(
        requestCode: Int,
        medicationName: String,
        patientName: String,
        hhmm: String,
        reminderMode: String,
        triggerAtMillis: Long
    ) {
        val displayTime = formatTime12h(hhmm)
        val intent = Intent(context, ReminderReceiver::class.java).apply {
            putExtra(EXTRA_TITLE, "Time for $medicationName")
            putExtra(EXTRA_BODY, "$patientName — scheduled at $displayTime")
            putExtra(EXTRA_NOTIF_ID, requestCode)
            putExtra(EXTRA_REMINDER_MODE, reminderMode)
            putExtra(EXTRA_MED_NAME, medicationName)
            putExtra(EXTRA_PATIENT_NAME, patientName)
            putExtra(EXTRA_SCHEDULED_TIME, hhmm)
        }
        val flags = PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        val pendingIntent = PendingIntent.getBroadcast(context, requestCode, intent, flags)
        val am = context.getSystemService(Context.ALARM_SERVICE) as AlarmManager

        // Use AlarmManager.setAlarmClock() so Android fires to the exact second even in
        // Deep Doze and completely offline (no internet required, no Doze deferral).
        val showIntent = PendingIntent.getActivity(
            context,
            requestCode + 30000,
            Intent(context, MainActivity::class.java).apply {
                addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP)
            },
            flags
        )
        try {
            if (canScheduleExactAlarms()) {
                val alarmInfo = AlarmManager.AlarmClockInfo(triggerAtMillis, showIntent)
                am.setAlarmClock(alarmInfo, pendingIntent)
            } else {
                am.setExactAndAllowWhileIdle(AlarmManager.RTC_WAKEUP, triggerAtMillis, pendingIntent)
            }
        } catch (_: SecurityException) {
            try {
                am.setExactAndAllowWhileIdle(AlarmManager.RTC_WAKEUP, triggerAtMillis, pendingIntent)
            } catch (_: SecurityException) {
                am.setAndAllowWhileIdle(AlarmManager.RTC_WAKEUP, triggerAtMillis, pendingIntent)
            }
        }
    }
}
