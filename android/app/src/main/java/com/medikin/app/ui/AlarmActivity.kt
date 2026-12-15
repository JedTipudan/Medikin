package com.medikin.app.ui

import android.content.Intent
import android.graphics.Color
import android.graphics.Typeface
import android.os.Bundle
import android.view.Gravity
import android.widget.Button
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import com.medikin.app.R
import com.medikin.app.data.remote.ApiClient
import com.medikin.app.notifications.AlarmSoundService
import com.medikin.app.notifications.AndroidNotificationAdapter

/**
 * MediKin Persistent Alarm Screen.
 * Displays prominent Stop, Snooze (configurable duration), and View Reminder controls.
 * Stopping the alarm silences the audio ONLY — never auto-marks the medication as Taken.
 */
class AlarmActivity : AppCompatActivity() {

    private fun dp(v: Int): Int = (v * resources.displayMetrics.density).toInt()

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        InsetsHelper.setupEdgeToEdge(this)

        val api = ApiClient(this)
        val adapter = AndroidNotificationAdapter(this)

        val medName = intent.getStringExtra(AndroidNotificationAdapter.EXTRA_MED_NAME) ?: "Scheduled Medication"
        val patientName = intent.getStringExtra(AndroidNotificationAdapter.EXTRA_PATIENT_NAME) ?: "Patient"
        val scheduledTime = intent.getStringExtra(AndroidNotificationAdapter.EXTRA_SCHEDULED_TIME) ?: ""
        val reminderMode = intent.getStringExtra(AndroidNotificationAdapter.EXTRA_REMINDER_MODE) ?: "persistent_alarm"
        val requestCode = intent.getIntExtra(AndroidNotificationAdapter.EXTRA_NOTIF_ID, 1001)
        val snoozeMins = api.snoozeMinutes

        val root = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            gravity = Gravity.CENTER_HORIZONTAL
            setBackgroundColor(ContextCompat.getColor(context, R.color.mk_bg))
            setPadding(dp(24), dp(24), dp(24), dp(24))
        }

        val topContent = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            gravity = Gravity.CENTER_HORIZONTAL
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, 0, 1f)
        }

        topContent.addView(ImageView(this).apply {
            setImageResource(R.drawable.ic_medikin_logo)
            val lp = LinearLayout.LayoutParams(dp(72), dp(72))
            lp.topMargin = dp(24)
            lp.bottomMargin = dp(16)
            layoutParams = lp
        })

        topContent.addView(TextView(this).apply {
            text = if (reminderMode == "persistent_alarm") "PERSISTENT ALARM" else "MEDICATION REMINDER"
            textSize = 12f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            setBackgroundResource(R.drawable.bg_nav_pill)
            setPadding(dp(14), dp(6), dp(14), dp(6))
        })

        topContent.addView(TextView(this).apply {
            text = if (api.lockscreenPrivacy) "Time for your medication" else medName
            textSize = 28f
            gravity = Gravity.CENTER
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_text))
            setPadding(0, dp(18), 0, dp(6))
        })

        val displayTime = AndroidNotificationAdapter.formatTime12h(scheduledTime)
        topContent.addView(TextView(this).apply {
            text = if (api.lockscreenPrivacy) {
                "Scheduled at $displayTime"
            } else {
                "$patientName · Scheduled at $displayTime"
            }
            textSize = 15f
            gravity = Gravity.CENTER
            setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
            setPadding(0, 0, 0, dp(22))
        })

        val noticeCard = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setBackgroundResource(R.drawable.bg_callout)
            setPadding(dp(16), dp(14), dp(16), dp(14))
        }
        noticeCard.addView(TextView(this).apply {
            text = "Stopping this alarm silences the sound only. Open MediKin to explicitly record Taken, Given, or Skipped."
            textSize = 13f
            gravity = Gravity.CENTER
            setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
        })
        topContent.addView(noticeCard)
        root.addView(topContent)

        val actions = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            layoutParams = LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT,
                LinearLayout.LayoutParams.WRAP_CONTENT
            )
        }

        val stopBtn = Button(this).apply {
            text = "Stop Alarm"
            isAllCaps = false
            textSize = 16f
            setTypeface(null, Typeface.BOLD)
            setTextColor(Color.WHITE)
            setBackgroundResource(R.drawable.bg_button_primary)
            val lp = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, dp(54))
            lp.bottomMargin = dp(10)
            layoutParams = lp
            setOnClickListener {
                stopService(Intent(context, AlarmSoundService::class.java))
                Toast.makeText(context, "Alarm stopped. Record your dose in MediKin.", Toast.LENGTH_SHORT).show()
                finish()
            }
        }

        val snoozeBtn = Button(this).apply {
            text = "Snooze ($snoozeMins minutes)"
            isAllCaps = false
            textSize = 15f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            setBackgroundResource(R.drawable.bg_card_selected)
            val lp = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, dp(50))
            lp.bottomMargin = dp(10)
            layoutParams = lp
            setOnClickListener {
                stopService(Intent(context, AlarmSoundService::class.java))
                adapter.scheduleSnoozeAlarm(requestCode, medName, patientName, scheduledTime, snoozeMins)
                Toast.makeText(context, "Snoozed for $snoozeMins minutes.", Toast.LENGTH_SHORT).show()
                finish()
            }
        }

        val viewBtn = Button(this).apply {
            text = "View Reminder & Record Dose"
            isAllCaps = false
            textSize = 14f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_text))
            setBackgroundResource(R.drawable.bg_card)
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, dp(48))
            setOnClickListener {
                stopService(Intent(context, AlarmSoundService::class.java))
                startActivity(Intent(context, MainActivity::class.java).apply {
                    addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP)
                })
                finish()
            }
        }

        actions.addView(stopBtn)
        actions.addView(snoozeBtn)
        actions.addView(viewBtn)
        root.addView(actions)

        setContentView(root)
        InsetsHelper.applySafePadding(rootView = root, topTarget = topContent, bottomTarget = actions)
    }
}
