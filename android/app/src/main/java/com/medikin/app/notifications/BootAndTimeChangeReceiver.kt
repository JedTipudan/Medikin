package com.medikin.app.notifications

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import com.medikin.app.data.local.MediKinDatabaseHelper

/**
 * Restores all active MediKin medication alarms from local SQLite automatically
 * after device reboot, clock change, timezone change, or app update.
 */
class BootAndTimeChangeReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        val action = intent.action ?: return
        if (action == Intent.ACTION_BOOT_COMPLETED ||
            action == Intent.ACTION_TIME_CHANGED ||
            action == Intent.ACTION_TIMEZONE_CHANGED ||
            action == Intent.ACTION_MY_PACKAGE_REPLACED
        ) {
            val db = MediKinDatabaseHelper(context)
            AndroidNotificationAdapter(context).rescheduleAllActiveAlarms(db)
        }
    }
}
