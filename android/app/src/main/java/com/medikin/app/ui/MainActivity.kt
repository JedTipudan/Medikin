package com.medikin.app.ui

import android.app.AlertDialog
import android.content.Intent
import android.graphics.Color
import android.graphics.Typeface
import android.media.RingtoneManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.provider.Settings
import android.view.Gravity
import android.view.View
import android.view.inputmethod.EditorInfo
import android.widget.ArrayAdapter
import android.widget.Button
import android.widget.CheckBox
import android.widget.EditText
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.Spinner
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import com.medikin.app.R
import com.medikin.app.data.local.MediKinDatabaseHelper
import com.medikin.app.data.remote.ApiClient
import com.medikin.app.notifications.AlarmSoundService
import com.medikin.app.notifications.AndroidNotificationAdapter
import java.text.SimpleDateFormat
import java.util.Calendar
import java.util.Date
import java.util.Locale

/**
 * MediKin Native Android MainActivity.
 * - Enforces authentication guard (prevents Back navigation after Sign Out).
 * - Account-scoped SQLite storage (isolates data per signed-in user).
 * - Automatic background reachability & synchronization (no manual sync needed).
 * - Continuous notification permission monitoring with warning banner.
 * - Per-medication Normal Reminder vs Persistent Alarm support.
 * - Reminder & Alarm Settings + Prominent Sign Out with confirmation dialog.
 */
class MainActivity : AppCompatActivity() {

    private lateinit var db: MediKinDatabaseHelper
    private lateinit var api: ApiClient
    private lateinit var notifier: AndroidNotificationAdapter

    private lateinit var contentContainer: FrameLayout
    private lateinit var patientBadgeBtn: TextView
    private lateinit var syncStatusPill: TextView
    private lateinit var permWarningBanner: LinearLayout
    private val navTabs = mutableMapOf<String, Triple<LinearLayout, ImageView, TextView>>()

    private var activeTab = "today"
    private var selectedPatientId: Long? = null
    private var calendarMonth = Calendar.getInstance()
    private var selectedDateIso = SimpleDateFormat("yyyy-MM-dd", Locale.US).format(Date())
    private var medSearchQuery = ""
    private var medModeFilter = "all" // all | normal | persistent_alarm
    private var latestAnnouncements: ApiClient.AnnouncementsPayload? = null

    private val ringtonePickerLauncher = registerForActivityResult(
        ActivityResultContracts.StartActivityForResult()
    ) { result ->
        if (result.resultCode == RESULT_OK) {
            @Suppress("DEPRECATION")
            val pickedUri: Uri? = result.data?.getParcelableExtra(RingtoneManager.EXTRA_RINGTONE_PICKED_URI)
            if (pickedUri != null) {
                val ringtone = RingtoneManager.getRingtone(this, pickedUri)
                val title = ringtone?.getTitle(this)?.takeIf { it.isNotBlank() } ?: "Custom Alarm Sound"
                // Persist read permission if supported, and cache a local copy in app storage
                // so the chosen sound ALWAYS plays offline on the 2nd, 3rd, and future alarms.
                try {
                    contentResolver.takePersistableUriPermission(
                        pickedUri,
                        Intent.FLAG_GRANT_READ_URI_PERMISSION
                    )
                } catch (_: Exception) {}
                val savedUri = cacheAlarmSoundLocally(pickedUri) ?: pickedUri.toString()
                api.alarmSoundUri = savedUri
                api.alarmSoundOriginalUri = pickedUri.toString()
                api.alarmSoundTitle = title
                Toast.makeText(this, "Alarm sound set to: $title (used for all reminders & alarms)", Toast.LENGTH_SHORT).show()
            } else {
                clearCachedAlarmSound()
                api.alarmSoundUri = null
                api.alarmSoundOriginalUri = null
                api.alarmSoundTitle = "Default Alarm Sound"
                Toast.makeText(this, "Alarm sound reset to Default.", Toast.LENGTH_SHORT).show()
            }
            if (activeTab == "more") renderActiveTab()
        }
    }

    private fun cachedAlarmSoundFile(): java.io.File {
        val key = (api.currentAccountEmail ?: "local").lowercase().hashCode()
        return java.io.File(filesDir, "medikin_alarm_$key.audio")
    }

    private fun cacheAlarmSoundLocally(uri: Uri): String? {
        return try {
            val dest = cachedAlarmSoundFile()
            contentResolver.openInputStream(uri)?.use { input ->
                java.io.FileOutputStream(dest).use { output ->
                    input.copyTo(output)
                }
            }
            if (dest.exists() && dest.length() > 0L) Uri.fromFile(dest).toString() else null
        } catch (_: Exception) {
            null
        }
    }

    private fun clearCachedAlarmSound() {
        try { cachedAlarmSoundFile().delete() } catch (_: Exception) {}
    }

    private fun openAlarmSoundPicker() {
        val currentUri = (api.alarmSoundOriginalUri ?: api.alarmSoundUri)?.let { Uri.parse(it) }
            ?.takeIf { it.scheme != "file" }
            ?: RingtoneManager.getDefaultUri(RingtoneManager.TYPE_ALARM)
        val intent = Intent(RingtoneManager.ACTION_RINGTONE_PICKER).apply {
            putExtra(RingtoneManager.EXTRA_RINGTONE_TYPE, RingtoneManager.TYPE_ALL)
            putExtra(RingtoneManager.EXTRA_RINGTONE_TITLE, "Choose Your MediKin Alarm Sound")
            putExtra(RingtoneManager.EXTRA_RINGTONE_SHOW_DEFAULT, true)
            putExtra(RingtoneManager.EXTRA_RINGTONE_SHOW_SILENT, false)
            putExtra(RingtoneManager.EXTRA_RINGTONE_EXISTING_URI, currentUri)
        }
        try {
            ringtonePickerLauncher.launch(intent)
        } catch (_: Exception) {
            Toast.makeText(this, "No sound picker available on this device.", Toast.LENGTH_SHORT).show()
        }
    }

    private fun dp(v: Int): Int = (v * resources.displayMetrics.density).toInt()
    private fun acctEmail(): String = api.currentAccountEmail ?: "local"

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        InsetsHelper.setupEdgeToEdge(this)

        db = MediKinDatabaseHelper(this)
        api = ApiClient(this)
        notifier = AndroidNotificationAdapter(this)

        // Require authenticated session — prevents reopening after Sign Out
        if (!api.isSignedIn()) {
            startActivity(Intent(this, LoginActivity::class.java).apply {
                flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
            })
            finish()
            return
        }

        val root = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setBackgroundColor(ContextCompat.getColor(context, R.color.mk_bg))
        }

        // Top Bar: Subtle Auto-Sync Status Pill (Left) + Patient Selector (Right)
        val topBar = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER_VERTICAL
            setPadding(dp(16), dp(10), dp(16), dp(8))
        }
        syncStatusPill = TextView(this).apply {
            text = "● Checking..."
            textSize = 12f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            setBackgroundResource(R.drawable.bg_nav_pill)
            setPadding(dp(10), dp(5), dp(10), dp(5))
        }
        val spacer = View(this).apply { layoutParams = LinearLayout.LayoutParams(0, 1, 1f) }
        val isMyselfOnly = api.trackingMode == "myself"
        patientBadgeBtn = TextView(this).apply {
            text = if (isMyselfOnly) "Myself" else "Everyone ▾"
            textSize = 13.5f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_text))
            setBackgroundResource(R.drawable.bg_card)
            setPadding(dp(14), dp(7), dp(14), dp(7))
            if (!isMyselfOnly) setOnClickListener { showPatientSelectorDialog() }
        }
        topBar.addView(syncStatusPill)
        topBar.addView(spacer)
        topBar.addView(patientBadgeBtn)
        root.addView(topBar)

        // Continuous Permission Monitoring Warning Banner (Hidden when permissions are healthy)
        permWarningBanner = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER_VERTICAL
            setBackgroundColor(Color.parseColor("#FEE2E2"))
            setPadding(dp(14), dp(10), dp(14), dp(10))
            visibility = View.GONE
        }
        permWarningBanner.addView(TextView(this).apply {
            text = "Notifications disabled — reminders & alarms are paused."
            textSize = 12.5f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_red))
            layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)
        })
        permWarningBanner.addView(TextView(this).apply {
            text = "Open Settings"
            textSize = 12.5f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            setPadding(dp(10), dp(4), dp(4), dp(4))
            setOnClickListener { openAppNotificationSettings() }
        })
        root.addView(permWarningBanner)

        // Dynamic Tab Container
        contentContainer = FrameLayout(this).apply {
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, 0, 1f)
        }
        root.addView(contentContainer)

        // 5-Tab Bottom Navigation Bar with vector icons + mint pill highlight
        val bottomNav = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            setBackgroundColor(ContextCompat.getColor(context, R.color.mk_surface))
            setPadding(dp(6), dp(8), dp(6), dp(10))
            elevation = dp(8).toFloat()
        }
        val tabs = listOf(
            Triple("today", "Today", R.drawable.ic_home),
            Triple("medications", "Medications", R.drawable.ic_pill),
            Triple("calendar", "Calendar", R.drawable.ic_calendar),
            Triple("history", "History", R.drawable.ic_history),
            Triple("more", "More", R.drawable.ic_more_grid)
        )
        for ((key, label, iconRes) in tabs) {
            val tabCol = LinearLayout(this).apply {
                orientation = LinearLayout.VERTICAL
                gravity = Gravity.CENTER
                layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)
                setOnClickListener { activeTab = key; renderActiveTab() }
            }
            val iconPill = LinearLayout(this).apply {
                gravity = Gravity.CENTER
                setPadding(dp(14), dp(4), dp(14), dp(4))
            }
            val iconView = ImageView(this).apply {
                setImageResource(iconRes)
                layoutParams = LinearLayout.LayoutParams(dp(20), dp(20))
            }
            iconPill.addView(iconView)
            val labelView = TextView(this).apply {
                text = label; textSize = 10.5f; maxLines = 1; isSingleLine = true; gravity = Gravity.CENTER; setPadding(0, dp(3), 0, 0)
            }
            tabCol.addView(iconPill); tabCol.addView(labelView)
            navTabs[key] = Triple(iconPill, iconView, labelView)
            bottomNav.addView(tabCol)
        }
        root.addView(bottomNav)

        setContentView(root)
        InsetsHelper.applySafePadding(rootView = root, topTarget = topBar, bottomTarget = bottomNav, includeIme = false)
        notifier.rescheduleAllActiveAlarms(db)
        renderActiveTab()
    }

    override fun onResume() {
        super.onResume()
        if (!api.isSignedIn()) {
            finish()
            return
        }
        checkPermissionHealth()
        triggerAutomaticSync()
        renderActiveTab()
    }

    private fun checkPermissionHealth() {
        val enabled = NotificationManagerCompat.from(this).areNotificationsEnabled()
        permWarningBanner.visibility = if (enabled) View.GONE else View.VISIBLE
    }

    private fun triggerAutomaticSync() {
        val pendingCount = db.getPendingSyncOps(acctEmail()).size
        Thread {
            val reachable = api.isServerReachable()
            if (!reachable) {
                runOnUiThread {
                    syncStatusPill.text = if (pendingCount > 0) "● Offline ($pendingCount pending)" else "● Offline"
                    syncStatusPill.setTextColor(ContextCompat.getColor(this, R.color.mk_amber))
                }
                return@Thread
            }
            if (pendingCount > 0) {
                runOnUiThread { syncStatusPill.text = "● Syncing ($pendingCount)..." }
                api.syncPendingOperations(db)
            }
            val pulled = api.pullServerData(db)
            if (pulled > 0) {
                notifier.rescheduleAllActiveAlarms(db)
            }
            val remaining = db.getPendingSyncOps(acctEmail()).size
            val freshAnnouncements = api.fetchActiveAnnouncements()
            runOnUiThread {
                val changed = latestAnnouncements != freshAnnouncements || pulled > 0
                latestAnnouncements = freshAnnouncements
                syncStatusPill.text = if (remaining > 0) "● Online ($remaining pending)" else "● Online · Synced"
                syncStatusPill.setTextColor(ContextCompat.getColor(this, R.color.mk_teal))
                if (changed && (activeTab == "today" || activeTab == "medications")) {
                    renderActiveTab()
                }
            }
        }.start()
    }

    private fun openAppNotificationSettings() {
        val intent = Intent().apply {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
                action = Settings.ACTION_APP_NOTIFICATION_SETTINGS
                putExtra(Settings.EXTRA_APP_PACKAGE, packageName)
            } else {
                action = Settings.ACTION_APPLICATION_DETAILS_SETTINGS
                data = Uri.parse("package:$packageName")
            }
        }
        startActivity(intent)
    }

    private fun updateNavHighlights() {
        val teal = ContextCompat.getColor(this, R.color.mk_teal)
        val muted = ContextCompat.getColor(this, R.color.mk_text_secondary)
        for ((key, triple) in navTabs) {
            val (pill, icon, label) = triple
            val active = key == activeTab
            pill.setBackgroundResource(if (active) R.drawable.bg_nav_pill else 0)
            icon.setColorFilter(if (active) teal else muted)
            label.setTextColor(if (active) teal else muted)
            label.setTypeface(null, if (active) Typeface.BOLD else Typeface.NORMAL)
        }
    }

    private fun renderActiveTab() {
        updateNavHighlights()
        contentContainer.removeAllViews()
        val scroll = ScrollView(this).apply { isFillViewport = true }
        val body = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(dp(18), dp(6), dp(18), dp(24))
        }
        when (activeTab) {
            "today" -> buildTodayScreen(body)
            "medications" -> buildMedicationsScreen(body)
            "calendar" -> buildCalendarScreen(body)
            "history" -> buildHistoryScreen(body)
            "more" -> buildMoreScreen(body)
        }
        scroll.addView(body)
        contentContainer.addView(scroll)
    }

    private fun showPatientSelectorDialog() {
        val patients = db.getPatients(acctEmail())
        val labels = mutableListOf("Everyone", "+ Add Patient Profile")
        labels.addAll(1, patients.map { "${it.fullName} (${it.relationship})" })

        AlertDialog.Builder(this)
            .setTitle("Select Patient")
            .setItems(labels.toTypedArray()) { _, which ->
                when {
                    which == 0 -> { selectedPatientId = null; patientBadgeBtn.text = "Everyone ▾"; renderActiveTab() }
                    which == labels.lastIndex -> showAddPatientDialog()
                    else -> { val p = patients[which - 1]; selectedPatientId = p.id; patientBadgeBtn.text = "${p.fullName} ▾"; renderActiveTab() }
                }
            }.show()
    }

    private fun showAddPatientDialog() {
        val layout = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(dp(20), dp(12), dp(20), dp(8)) }
        val nameEt = EditText(this).apply { hint = "Full name (e.g. Elena Rivera)" }
        val relEt = EditText(this).apply { hint = "Relationship (e.g. Mother)" }
        layout.addView(nameEt); layout.addView(relEt)
        AlertDialog.Builder(this).setTitle("Add Patient Profile").setView(layout)
            .setPositiveButton("Save") { _, _ ->
                val name = nameEt.text.toString().trim()
                if (name.isNotEmpty()) {
                    db.addPatient(name, relEt.text.toString().trim().ifEmpty { "Family" }, "", acctEmail())
                    triggerAutomaticSync()
                    renderActiveTab()
                }
            }.setNegativeButton("Cancel", null).show()
    }

    private fun buildAnnouncementsBanner(parent: LinearLayout) {
        val payload = latestAnnouncements ?: api.getCachedAnnouncements()
        if (payload.maintenanceMode) {
            val maintCard = LinearLayout(this).apply {
                orientation = LinearLayout.VERTICAL
                setBackgroundColor(Color.parseColor("#FEF3C7"))
                setPadding(dp(14), dp(12), dp(14), dp(12))
                layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(10) }
            }
            maintCard.addView(TextView(this).apply {
                text = "MAINTENANCE NOTICE"
                textSize = 11f; setTypeface(null, Typeface.BOLD)
                setTextColor(Color.parseColor("#92400E"))
            })
            maintCard.addView(TextView(this).apply {
                text = payload.maintenanceMessage.ifBlank { "Scheduled maintenance is currently in progress. Offline medication tracking remains available." }
                textSize = 13f; setTextColor(Color.parseColor("#78350F")); setPadding(0, dp(3), 0, 0)
            })
            parent.addView(maintCard)
        }

        val visible = payload.announcements.filter { !api.isAnnouncementDismissed(it.id) }
        for (ann in visible) {
            val card = LinearLayout(this).apply {
                orientation = LinearLayout.HORIZONTAL
                gravity = Gravity.TOP
                setBackgroundResource(R.drawable.bg_card_selected)
                setPadding(dp(14), dp(12), dp(10), dp(12))
                layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(10) }
            }
            val textCol = LinearLayout(this).apply {
                orientation = LinearLayout.VERTICAL
                layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)
            }
            textCol.addView(TextView(this).apply {
                text = "ANNOUNCEMENT"
                textSize = 10.5f; setTypeface(null, Typeface.BOLD)
                setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            })
            textCol.addView(TextView(this).apply {
                text = ann.title
                textSize = 14.5f; setTypeface(null, Typeface.BOLD)
                setTextColor(ContextCompat.getColor(context, R.color.mk_text))
                setPadding(0, dp(2), 0, dp(2))
            })
            textCol.addView(TextView(this).apply {
                text = ann.body
                textSize = 13f
                setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
            })
            val dismissBtn = ImageView(this).apply {
                setImageResource(R.drawable.ic_close)
                setPadding(dp(6), dp(4), dp(6), dp(6))
                contentDescription = "Dismiss announcement"
                layoutParams = LinearLayout.LayoutParams(dp(28), dp(28))
                setOnClickListener {
                    api.dismissAnnouncement(ann.id)
                    renderActiveTab()
                }
            }
            card.addView(textCol)
            card.addView(dismissBtn)
            parent.addView(card)
        }
    }

    // ==================== TAB 1: REDESIGNED TODAY DASHBOARD ====================
    private fun buildTodayScreen(parent: LinearLayout) {
        val dateStr = SimpleDateFormat("EEEE, MMMM d", Locale.US).apply { timeZone = AndroidNotificationAdapter.PH_TIMEZONE }.format(Date())
        val hour = Calendar.getInstance(AndroidNotificationAdapter.PH_TIMEZONE).get(Calendar.HOUR_OF_DAY)
        val greeting = when { hour in 5..11 -> "Good morning"; hour in 12..17 -> "Good afternoon"; else -> "Good evening" }

        // 1. Compact Welcome Header
        parent.addView(TextView(this).apply { text = dateStr; textSize = 13.5f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_teal)) })
        parent.addView(TextView(this).apply { text = "$greeting, ${api.userName}"; textSize = 25f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)) })
        parent.addView(TextView(this).apply { text = "Let's keep your medication routine on track."; textSize = 13.5f; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary)); setPadding(0, dp(2), 0, dp(14)) })

        // 1b. Active Maintenance Notices & Admin Announcements
        buildAnnouncementsBanner(parent)

        val meds = db.getMedications(selectedPatientId, acctEmail())
        val today = db.todayIso()
        val todayActs = db.getActivities(selectedPatientId, today, acctEmail())
        val recordedByMed = todayActs.associateBy { it.medicationId }

        if (meds.isEmpty()) {
            // Welcoming First-Time User Experience (Rich, balanced, zero wasted void)
            val emptyCard = createCard().apply {
                gravity = Gravity.CENTER_HORIZONTAL
                setPadding(dp(22), dp(26), dp(22), dp(24))
                layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(14) }
            }
            val pillHalo = LinearLayout(this).apply {
                gravity = Gravity.CENTER
                setBackgroundResource(R.drawable.bg_icon_mint)
                layoutParams = LinearLayout.LayoutParams(dp(58), dp(58))
            }
            pillHalo.addView(ImageView(this).apply { setImageResource(R.drawable.ic_pill); setColorFilter(ContextCompat.getColor(context, R.color.mk_teal)); layoutParams = LinearLayout.LayoutParams(dp(28), dp(28)) })
            emptyCard.addView(pillHalo)
            emptyCard.addView(TextView(this).apply { text = "Your medication list is empty"; textSize = 19f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)); setPadding(0, dp(12), 0, dp(6)) })
            emptyCard.addView(TextView(this).apply { text = "Add your first medication to start organizing schedules, persistent alarms, and offline tracking."; textSize = 13.5f; gravity = Gravity.CENTER; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary)); setPadding(0, 0, 0, dp(18)) })
            emptyCard.addView(createPrimaryButton("+ Add First Medication") { openAddMedicationScreen() })
            parent.addView(emptyCard)

            buildQuickActionsCard(parent)

            // Getting Started 3-Step Checklist Card
            val guideCard = createCard().apply {
                layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(14) }
            }
            guideCard.addView(TextView(this).apply { text = "GETTING STARTED"; textSize = 11.5f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_teal)); setPadding(0, 0, 0, dp(8)) })
            val steps = listOf(
                "1. Add a medication" to "Enter dosage, schedule time, and starting stock.",
                "2. Pick your reminder mode" to "Choose Normal Reminder or Persistent Alarm.",
                "3. Track doses anywhere" to "Works 100% offline and syncs automatically when online."
            )
            steps.forEachIndexed { i, (t, d) ->
                guideCard.addView(TextView(this).apply { text = t; textSize = 14f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)) })
                guideCard.addView(TextView(this).apply { text = d; textSize = 12.5f; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary)); setPadding(0, dp(2), 0, if (i < steps.lastIndex) dp(10) else 0) })
            }
            parent.addView(guideCard)

            // Device Readiness Card (Real Permission & Offline Status)
            val readyCard = createCard().apply {
                layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(12) }
            }
            val notifOk = NotificationManagerCompat.from(this).areNotificationsEnabled()
            val exactOk = notifier.canScheduleExactAlarms()
            readyCard.addView(TextView(this).apply { text = "REMINDER & OFFLINE STATUS"; textSize = 11.5f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_teal)); setPadding(0, 0, 0, dp(6)) })
            readyCard.addView(TextView(this).apply {
                text = "Notifications: ${if (notifOk) "Active ✓" else "Disabled"}  ·  Exact Alarms: ${if (exactOk) "Ready ✓" else "Standard"}\nOffline SQLite Storage: Active ✓  ·  Auto-Sync: Enabled"
                textSize = 12.5f; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
            })
            parent.addView(readyCard)
            return
        }

        // 2. Today's Medication Overview Card with Visual Progress Bar
        val completed = todayActs.count { it.status == "taken" || it.status == "given" }
        val skipped = todayActs.count { it.status == "skipped" }
        val missed = todayActs.count { it.status == "missed" }
        val remaining = (meds.size - todayActs.size).coerceAtLeast(0)
        val pct = (completed * 100) / meds.size

        val overviewCard = createCard().apply {
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(12) }
        }
        overviewCard.addView(TextView(this).apply { text = "TODAY'S OVERVIEW · $pct%"; textSize = 11.5f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_teal)) })
        overviewCard.addView(TextView(this).apply { text = "${todayActs.size} of ${meds.size} medications recorded"; textSize = 17f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)); setPadding(0, dp(4), 0, dp(8)) })

        // Progress Track
        val track = LinearLayout(this).apply {
            setBackgroundResource(R.drawable.bg_input)
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, dp(8)).apply { bottomMargin = dp(10) }
        }
        val fill = View(this).apply {
            setBackgroundColor(ContextCompat.getColor(context, R.color.mk_teal))
            layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.MATCH_PARENT, pct.coerceAtLeast(2).toFloat())
        }
        val rest = View(this).apply { layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.MATCH_PARENT, (100 - pct.coerceAtLeast(2)).coerceAtLeast(0).toFloat()) }
        track.addView(fill); track.addView(rest)
        overviewCard.addView(track)

        overviewCard.addView(TextView(this).apply {
            text = "Taken/Given: $completed  ·  Remaining: $remaining  ·  Skipped: $skipped  ·  Missed: $missed"
            textSize = 12f; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
        })
        parent.addView(overviewCard)

        // 3. Next Medication Reminder Featured Card
        val nextMed = meds.firstOrNull { recordedByMed[it.id] == null }
        if (nextMed != null) {
            val nextCard = LinearLayout(this).apply {
                orientation = LinearLayout.VERTICAL
                setBackgroundResource(R.drawable.bg_card_selected)
                setPadding(dp(16), dp(14), dp(16), dp(14))
                layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(14) }
            }
            val modeLbl = if (nextMed.reminderMode == "persistent_alarm") "PERSISTENT ALARM" else "NORMAL REMINDER"
            nextCard.addView(TextView(this).apply { text = "NEXT REMINDER · $modeLbl"; textSize = 11f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_teal)) })
            nextCard.addView(TextView(this).apply { text = "${nextMed.name} ${nextMed.strength}".trim(); textSize = 18f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)); setPadding(0, dp(3), 0, dp(2)) })
            nextCard.addView(TextView(this).apply { text = "${AndroidNotificationAdapter.formatTime12h(nextMed.scheduleTime)} · ${nextMed.patientName} · ${nextMed.dosage} ${nextMed.unit}"; textSize = 13f; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary)); setPadding(0, 0, 0, dp(10)) })
            nextCard.addView(createPrimaryButton("Mark as Taken") {
                db.recordActivity(nextMed, "taken", today, api.userName, "", acctEmail())
                triggerAutomaticSync()
                Toast.makeText(this, "${nextMed.name} marked as Taken.", Toast.LENGTH_SHORT).show()
                renderActiveTab()
            })
            parent.addView(nextCard)
        }

        // 4. Today's Medication Timeline (Grouped: Morning / Afternoon / Evening / Night)
        parent.addView(TextView(this).apply { text = "Today's Timeline"; textSize = 17f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)); setPadding(0, dp(4), 0, dp(8)) })
        val groups = linkedMapOf("Morning" to mutableListOf<com.medikin.app.model.Medication>(), "Afternoon" to mutableListOf(), "Evening" to mutableListOf(), "Night" to mutableListOf())
        for (m in meds) {
            val h = m.scheduleTime.split(":").firstOrNull()?.toIntOrNull() ?: 8
            val bucket = when { h in 5..11 -> "Morning"; h in 12..16 -> "Afternoon"; h in 17..20 -> "Evening"; else -> "Night" }
            groups[bucket]?.add(m)
        }

        for ((bucket, bucketMeds) in groups) {
            if (bucketMeds.isEmpty()) continue
            parent.addView(TextView(this).apply { text = bucket.uppercase(); textSize = 11f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_teal)); setPadding(dp(2), dp(6), 0, dp(4)) })
            for (med in bucketMeds) {
                val act = recordedByMed[med.id]
                val card = createCard().apply { layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(8) } }
                val modeLabel = if (med.reminderMode == "persistent_alarm") "Persistent Alarm" else "Normal Reminder"
                card.addView(TextView(this).apply { text = "${AndroidNotificationAdapter.formatTime12h(med.scheduleTime)} · ${med.name} ${med.strength}".trim(); textSize = 15.5f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)) })
                card.addView(TextView(this).apply { text = "${med.patientName} · ${med.dosage} ${med.unit} · $modeLabel"; textSize = 12.5f; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary)); setPadding(0, dp(2), 0, dp(8)) })
                if (act != null) {
                    card.addView(TextView(this).apply { text = "Status: ${act.status.uppercase()} (${if (act.synced) "Synced" else "Local"})"; textSize = 12.5f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_teal)) })
                } else {
                    val btnRow = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
                    val statuses = if (api.trackingMode == "myself") listOf("taken", "skipped") else listOf("taken", "given", "skipped")
                    for (st in statuses) {
                        val b = Button(this).apply {
                            text = st.replaceFirstChar { it.uppercase() }; isAllCaps = false; textSize = 12f
                            setTextColor(if (st == "skipped") ContextCompat.getColor(context, R.color.mk_text) else Color.WHITE)
                            setBackgroundResource(if (st == "skipped") R.drawable.bg_input else R.drawable.bg_button_primary)
                            layoutParams = LinearLayout.LayoutParams(0, dp(36), 1f).apply { setMargins(dp(3), 0, dp(3), 0) }
                            setOnClickListener {
                                db.recordActivity(med, st, today, api.userName, "", acctEmail())
                                triggerAutomaticSync()
                                Toast.makeText(context, "${med.name} marked as $st.", Toast.LENGTH_SHORT).show()
                                renderActiveTab()
                            }
                        }
                        btnRow.addView(b)
                    }
                    card.addView(btnRow)
                }
                parent.addView(card)
            }
        }

        // 5. Weekly Adherence Summary Card (Real SQLite Activity Data)
        val allRecentActs = db.getActivities(selectedPatientId, null, acctEmail())
        val weekDone = allRecentActs.count { it.status == "taken" || it.status == "given" }
        val weekMissed = allRecentActs.count { it.status == "missed" }
        val adhCard = createCard().apply {
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { topMargin = dp(8); bottomMargin = dp(12) }
        }
        adhCard.addView(TextView(this).apply { text = "ADHERENCE SUMMARY"; textSize = 11.5f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_teal)) })
        adhCard.addView(TextView(this).apply {
            text = "Total recorded doses: ${allRecentActs.size}  ·  Taken/Given: $weekDone  ·  Missed: $weekMissed"
            textSize = 13.5f; setTextColor(ContextCompat.getColor(context, R.color.mk_text)); setPadding(0, dp(4), 0, 0)
        })
        parent.addView(adhCard)

        // 6. Quick Actions
        buildQuickActionsCard(parent)

        // 7. Recent Activity (Real SQLite records)
        if (allRecentActs.isNotEmpty()) {
            val recCard = createCard().apply {
                layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(12) }
            }
            recCard.addView(TextView(this).apply { text = "RECENT ACTIVITY"; textSize = 11.5f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_teal)); setPadding(0, 0, 0, dp(6)) })
            for (a in allRecentActs.take(3)) {
                recCard.addView(TextView(this).apply {
                    text = "${a.medicationName} — ${a.status.uppercase()} (${a.patientName})\n${a.actualAt}"
                    textSize = 12.5f; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary)); setPadding(0, dp(4), 0, dp(6))
                })
            }
            parent.addView(recCard)
        }
    }

    private fun buildQuickActionsCard(parent: LinearLayout) {
        val card = createCard().apply {
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(14) }
        }
        card.addView(TextView(this).apply { text = "QUICK ACTIONS"; textSize = 11.5f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_teal)); setPadding(0, 0, 0, dp(10)) })

        fun makeActionTile(iconRes: Int, title: String, sub: String, onClick: () -> Unit): LinearLayout {
            return LinearLayout(this).apply {
                orientation = LinearLayout.HORIZONTAL
                gravity = Gravity.CENTER_VERTICAL
                setBackgroundResource(R.drawable.bg_card_selected)
                setPadding(dp(12), dp(12), dp(10), dp(12))
                layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f).apply { setMargins(dp(4), dp(4), dp(4), dp(4)) }
                setOnClickListener { onClick() }
                addView(ImageView(context).apply {
                    setImageResource(iconRes)
                    setColorFilter(ContextCompat.getColor(context, R.color.mk_teal))
                    layoutParams = LinearLayout.LayoutParams(dp(20), dp(20)).apply { marginEnd = dp(10) }
                })
                addView(LinearLayout(context).apply {
                    orientation = LinearLayout.VERTICAL
                    addView(TextView(context).apply { text = title; textSize = 13f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)) })
                    addView(TextView(context).apply { text = sub; textSize = 11f; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary)) })
                })
            }
        }

        val row1 = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        row1.addView(makeActionTile(R.drawable.ic_pill, "Add Med", "New schedule") { openAddMedicationScreen() })
        row1.addView(makeActionTile(R.drawable.ic_calendar, "Calendar", "Monthly view") { activeTab = "calendar"; renderActiveTab() })

        val row2 = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        row2.addView(makeActionTile(R.drawable.ic_history, "History", "Past doses") { activeTab = "history"; renderActiveTab() })
        row2.addView(makeActionTile(R.drawable.ic_bell, "Alarms", "Sound & snooze") { activeTab = "more"; renderActiveTab() })

        card.addView(row1)
        card.addView(row2)
        parent.addView(card)
    }

    private fun openAddMedicationScreen() {
        startActivity(Intent(this, AddMedicationActivity::class.java))
    }

    private fun showMedicationFilterDialog() {
        val options = arrayOf(
            "All Reminder Modes",
            "Normal Reminder Only",
            "Persistent Alarm Only",
            "Reset Search & Filters"
        )
        val checked = when (medModeFilter) {
            "normal" -> 1
            "persistent_alarm" -> 2
            else -> 0
        }
        AlertDialog.Builder(this)
            .setTitle("Filter Medications")
            .setSingleChoiceItems(options, checked) { dialog, which ->
                when (which) {
                    0 -> medModeFilter = "all"
                    1 -> medModeFilter = "normal"
                    2 -> medModeFilter = "persistent_alarm"
                    3 -> { medModeFilter = "all"; medSearchQuery = "" }
                }
                dialog.dismiss()
                renderActiveTab()
            }
            .setNegativeButton("Close", null)
            .show()
    }

    // ==================== TAB 2: MEDICATIONS WITH SEARCH & MODE FILTER ====================
    private fun buildMedicationsScreen(parent: LinearLayout) {
        val header = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL; gravity = Gravity.CENTER_VERTICAL; setPadding(0, 0, 0, dp(14)) }
        header.addView(TextView(this).apply { text = "Medications"; textSize = 26f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)); layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f) })

        // Sleek Pill Add Button with crisp vector + icon
        val addPillBtn = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER
            setBackgroundResource(R.drawable.bg_pill_add)
            elevation = dp(2).toFloat()
            setPadding(dp(16), 0, dp(18), 0)
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.WRAP_CONTENT, dp(40))
            contentDescription = "Add medication"
            setOnClickListener { openAddMedicationScreen() }
            addView(ImageView(context).apply {
                setImageResource(R.drawable.ic_add)
                layoutParams = LinearLayout.LayoutParams(dp(17), dp(17)).apply { marginEnd = dp(6) }
            })
            addView(TextView(context).apply {
                text = "Add"
                textSize = 14f
                setTypeface(null, Typeface.BOLD)
                setTextColor(Color.WHITE)
            })
        }
        header.addView(addPillBtn)
        parent.addView(header)

        // Modern Search Bar (leading icon + borderless input + clear icon) + Sliders Filter Icon Button
        val searchRow = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL; gravity = Gravity.CENTER_VERTICAL; setPadding(0, 0, 0, dp(12)) }
        val searchBox = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER_VERTICAL
            setBackgroundResource(R.drawable.bg_filter_btn)
            setPadding(dp(12), 0, dp(8), 0)
            layoutParams = LinearLayout.LayoutParams(0, dp(46), 1f).apply { marginEnd = dp(10) }
        }
        searchBox.addView(ImageView(this).apply {
            setImageResource(R.drawable.ic_search)
            layoutParams = LinearLayout.LayoutParams(dp(18), dp(18)).apply { marginEnd = dp(10) }
        })
        val searchEt = EditText(this).apply {
            hint = "Search medications..."
            setText(medSearchQuery)
            setHintTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
            setTextColor(ContextCompat.getColor(context, R.color.mk_text))
            background = null
            textSize = 14f
            isSingleLine = true
            imeOptions = EditorInfo.IME_ACTION_SEARCH
            layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.MATCH_PARENT, 1f)
            setOnEditorActionListener { _, actionId, _ ->
                if (actionId == EditorInfo.IME_ACTION_SEARCH || actionId == EditorInfo.IME_ACTION_DONE) {
                    medSearchQuery = text.toString().trim()
                    renderActiveTab()
                    true
                } else false
            }
        }
        searchBox.addView(searchEt)
        if (medSearchQuery.isNotEmpty()) {
            searchBox.addView(ImageView(this).apply {
                setImageResource(R.drawable.ic_close)
                setPadding(dp(6), dp(6), dp(6), dp(6))
                contentDescription = "Clear search"
                layoutParams = LinearLayout.LayoutParams(dp(30), dp(30))
                setOnClickListener { medSearchQuery = ""; renderActiveTab() }
            })
        }

        val hasActiveFilter = medModeFilter != "all" || medSearchQuery.isNotEmpty()
        val filterBtn = FrameLayout(this).apply {
            setBackgroundResource(if (hasActiveFilter) R.drawable.bg_card_selected else R.drawable.bg_filter_btn)
            layoutParams = LinearLayout.LayoutParams(dp(46), dp(46))
            contentDescription = "Filter medications"
            setOnClickListener {
                val typed = searchEt.text.toString().trim()
                if (typed != medSearchQuery) {
                    medSearchQuery = typed
                    renderActiveTab()
                } else {
                    showMedicationFilterDialog()
                }
            }
            addView(ImageView(context).apply {
                setImageResource(R.drawable.ic_filter)
                layoutParams = FrameLayout.LayoutParams(dp(20), dp(20), Gravity.CENTER)
            })
            if (medModeFilter != "all") {
                addView(View(context).apply {
                    setBackgroundResource(R.drawable.bg_pill_add)
                    layoutParams = FrameLayout.LayoutParams(dp(7), dp(7), Gravity.TOP or Gravity.END).apply {
                        topMargin = dp(8); marginEnd = dp(8)
                    }
                })
            }
        }
        searchRow.addView(searchBox)
        searchRow.addView(filterBtn)
        parent.addView(searchRow)

        val modeRow = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL; setPadding(0, 0, 0, dp(14)) }
        for ((k, lbl) in listOf("all" to "All Modes", "normal" to "Normal", "persistent_alarm" to "Persistent Alarm")) {
            val active = medModeFilter == k
            modeRow.addView(TextView(this).apply {
                text = lbl; textSize = 12f; gravity = Gravity.CENTER; setTypeface(null, Typeface.BOLD)
                setTextColor(if (active) Color.WHITE else ContextCompat.getColor(context, R.color.mk_teal))
                setBackgroundResource(if (active) R.drawable.bg_pill_add else R.drawable.bg_nav_pill)
                setPadding(dp(8), dp(8), dp(8), dp(8))
                layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f).apply { setMargins(dp(3), 0, dp(3), 0) }
                setOnClickListener { medModeFilter = k; renderActiveTab() }
            })
        }
        parent.addView(modeRow)

        val meds = db.getMedications(selectedPatientId, acctEmail()).filter { m ->
            val matchQ = medSearchQuery.isEmpty() || m.name.contains(medSearchQuery, true) || m.patientName.contains(medSearchQuery, true)
            val matchM = medModeFilter == "all" || m.reminderMode == medModeFilter
            matchQ && matchM
        }
        if (meds.isEmpty()) {
            val empty = createCard().apply {
                gravity = Gravity.CENTER_HORIZONTAL
                setPadding(dp(22), dp(26), dp(22), dp(24))
            }
            empty.addView(FrameLayout(this).apply {
                setBackgroundResource(R.drawable.bg_icon_mint)
                layoutParams = LinearLayout.LayoutParams(dp(56), dp(56))
                addView(ImageView(context).apply {
                    setImageResource(R.drawable.ic_pill)
                    setColorFilter(ContextCompat.getColor(context, R.color.mk_teal))
                    layoutParams = FrameLayout.LayoutParams(dp(28), dp(28), Gravity.CENTER)
                })
            })
            empty.addView(TextView(this).apply {
                text = if (hasActiveFilter) "No matching medications" else "No medications yet"
                textSize = 17f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text))
                gravity = Gravity.CENTER; setPadding(0, dp(12), 0, dp(4))
            })
            empty.addView(TextView(this).apply {
                text = if (hasActiveFilter) "Try adjusting your search or filter mode." else "Tap Add above to create your first medication and reminder schedule."
                textSize = 13.5f; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
                gravity = Gravity.CENTER; setPadding(0, 0, 0, dp(16))
            })
            if (hasActiveFilter) {
                empty.addView(createPrimaryButton("Clear Filters") {
                    medSearchQuery = ""; medModeFilter = "all"; renderActiveTab()
                })
            } else {
                empty.addView(createPrimaryButton("+ Add Medication") { openAddMedicationScreen() })
            }
            parent.addView(empty)
            return
        }

        for (med in meds) {
            val card = createCard().apply { layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(10) } }
            val modeBadge = if (med.reminderMode == "persistent_alarm") "PERSISTENT ALARM" else "NORMAL REMINDER"
            card.addView(TextView(this).apply { text = "${med.name} ${med.strength}".trim(); textSize = 16f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)) })
            card.addView(TextView(this).apply {
                text = modeBadge; textSize = 11f; setTypeface(null, Typeface.BOLD)
                setTextColor(ContextCompat.getColor(context, if (med.reminderMode == "persistent_alarm") R.color.mk_amber else R.color.mk_teal))
                setPadding(0, dp(2), 0, dp(4))
            })
            val lowTag = if (med.stockQuantity <= med.lowStockThreshold) " · LOW STOCK" else ""
            card.addView(TextView(this).apply {
                text = "${med.patientName} · ${med.dosage} ${med.unit} at ${AndroidNotificationAdapter.formatTime12h(med.scheduleTime)}\nStock: ${med.stockQuantity.toInt()} ${med.unit}$lowTag"
                textSize = 13f
                setTextColor(if (lowTag.isNotEmpty()) ContextCompat.getColor(context, R.color.mk_red) else ContextCompat.getColor(context, R.color.mk_text_secondary))
                setPadding(0, 0, 0, dp(8))
            })
            card.addView(TextView(this).apply {
                text = "Delete & Cancel Alarm"; textSize = 13f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_red))
                setOnClickListener {
                    notifier.cancelReminder(med.id.toInt())
                    db.deleteMedication(med.id, acctEmail())
                    renderActiveTab()
                    triggerAutomaticSync()
                }
            })
            parent.addView(card)
        }
    }

    // ==================== TAB 3: CALENDAR ====================
    private fun buildCalendarScreen(parent: LinearLayout) {
        parent.addView(TextView(this).apply { text = "Calendar"; textSize = 26f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)); setPadding(0, 0, 0, dp(14)) })

        val calCard = createCard().apply { layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(18) } }
        val monthFmt = SimpleDateFormat("MMMM yyyy", Locale.US)
        val ymPrefix = SimpleDateFormat("yyyy-MM", Locale.US).format(calendarMonth.time)
        val states = db.getDayActivityStatesForMonth(ymPrefix, selectedPatientId, acctEmail())

        val navRow = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL; gravity = Gravity.CENTER_VERTICAL; setPadding(0, 0, 0, dp(12)) }
        navRow.addView(TextView(this).apply { text = monthFmt.format(calendarMonth.time); textSize = 17f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)); layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f) })
        navRow.addView(TextView(this).apply { text = "‹"; textSize = 24f; setPadding(dp(12), dp(2), dp(12), dp(2)); setOnClickListener { calendarMonth.add(Calendar.MONTH, -1); renderActiveTab() } })
        navRow.addView(TextView(this).apply { text = "›"; textSize = 24f; setPadding(dp(12), dp(2), dp(12), dp(2)); setOnClickListener { calendarMonth.add(Calendar.MONTH, 1); renderActiveTab() } })
        calCard.addView(navRow)

        val wdRow = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        for (wd in listOf("SU", "MO", "TU", "WE", "TH", "FR", "SA")) {
            wdRow.addView(TextView(this).apply { text = wd; textSize = 11f; gravity = Gravity.CENTER; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary)); layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f); setPadding(0, dp(4), 0, dp(8)) })
        }
        calCard.addView(wdRow)

        val temp = calendarMonth.clone() as Calendar
        temp.set(Calendar.DAY_OF_MONTH, 1)
        val firstDow = temp.get(Calendar.DAY_OF_WEEK) - 1
        val maxDays = temp.getActualMaximum(Calendar.DAY_OF_MONTH)
        var dayNum = 1
        for (week in 0..5) {
            if (dayNum > maxDays) break
            val row = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
            for (col in 0..6) {
                val cell = TextView(this).apply { gravity = Gravity.CENTER; textSize = 14f; layoutParams = LinearLayout.LayoutParams(0, dp(42), 1f) }
                if ((week == 0 && col < firstDow) || dayNum > maxDays) {
                    cell.text = ""
                } else {
                    val d = dayNum
                    val iso = String.format(Locale.US, "%s-%02d", ymPrefix, d)
                    val st = states[iso]
                    cell.text = if (st != null) "$d\n•" else "$d"
                    if (iso == selectedDateIso) {
                        cell.setBackgroundResource(R.drawable.bg_button_primary); cell.setTextColor(Color.WHITE); cell.setTypeface(null, Typeface.BOLD)
                    } else {
                        cell.setTextColor(when (st) {
                            "all_recorded" -> ContextCompat.getColor(this, R.color.mk_green)
                            "missed" -> ContextCompat.getColor(this, R.color.mk_red)
                            else -> ContextCompat.getColor(this, R.color.mk_text)
                        })
                    }
                    cell.setOnClickListener { selectedDateIso = iso; renderActiveTab() }
                    dayNum++
                }
                row.addView(cell)
            }
            calCard.addView(row)
        }
        calCard.addView(TextView(this).apply { text = "● All recorded   ● In progress   ● Missed"; textSize = 12f; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary)); setPadding(0, dp(14), 0, 0) })
        parent.addView(calCard)

        val dayActs = db.getActivities(selectedPatientId, selectedDateIso, acctEmail())
        parent.addView(TextView(this).apply { text = "Doses on $selectedDateIso"; textSize = 17f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)); setPadding(0, 0, 0, dp(10)) })
        if (dayActs.isEmpty()) {
            val emptyDay = createCard().apply { gravity = Gravity.CENTER_HORIZONTAL; setPadding(dp(20), dp(26), dp(20), dp(26)) }
            emptyDay.addView(TextView(this).apply { text = "No doses"; textSize = 17f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)) })
            emptyDay.addView(TextView(this).apply { text = "Nothing is recorded on this day."; textSize = 13f; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary)); setPadding(0, dp(4), 0, 0) })
            parent.addView(emptyDay)
        } else {
            for (a in dayActs) {
                val c = createCard().apply { layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(8) } }
                c.addView(TextView(this).apply { text = "${a.medicationName} — ${a.status.uppercase()}"; textSize = 15f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)) })
                c.addView(TextView(this).apply { text = "${a.patientName} · ${a.actualAt} · by ${a.recordedBy}"; textSize = 12f; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary)) })
                parent.addView(c)
            }
        }
    }

    // ==================== TAB 4: HISTORY ====================
    private fun buildHistoryScreen(parent: LinearLayout) {
        parent.addView(TextView(this).apply { text = "History"; textSize = 26f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)); setPadding(0, 0, 0, dp(14)) })
        val acts = db.getActivities(selectedPatientId, null, acctEmail())
        if (acts.isEmpty()) {
            val empty = createCard()
            empty.addView(TextView(this).apply { text = "No medication history recorded yet."; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary)) })
            parent.addView(empty)
            return
        }
        for (a in acts) {
            val c = createCard().apply { layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(10) } }
            c.addView(TextView(this).apply { text = "${a.medicationName} · ${a.status.uppercase()}"; textSize = 15f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)) })
            c.addView(TextView(this).apply { text = "${a.patientName} · ${a.actualAt}\nRecorded by ${a.recordedBy} · ${if (a.synced) "Synced" else "Saved locally"}"; textSize = 13f; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary)); setPadding(0, dp(4), 0, 0) })
            parent.addView(c)
        }
    }

    // ==================== TAB 5: MORE, ALARM SETTINGS, ABOUT & SIGN OUT ====================
    private fun buildMoreScreen(parent: LinearLayout) {
        parent.addView(TextView(this).apply { text = "Settings & Account"; textSize = 26f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)); setPadding(0, 0, 0, dp(14)) })

        // Reminder & Alarm Settings Card (No API URL exposed!)
        val alarmCard = createCard().apply { layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(16) } }
        alarmCard.addView(TextView(this).apply { text = "Medication Reminder & Alarm Settings"; textSize = 16f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)); setPadding(0, 0, 0, dp(10)) })

        val notifStatus = if (NotificationManagerCompat.from(this).areNotificationsEnabled()) "Active ✓" else "Disabled (Tap to fix)"
        val exactStatus = if (notifier.canScheduleExactAlarms()) "Allowed ✓" else "Standard timing"
        alarmCard.addView(TextView(this).apply {
            text = "Notifications: $notifStatus  ·  Exact Alarms: $exactStatus"
            textSize = 12.5f
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            setPadding(0, 0, 0, dp(10))
            setOnClickListener { openAppNotificationSettings() }
        })

        // Per-User Custom Alarm Sound Picker Row
        val soundBox = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER_VERTICAL
            setBackgroundResource(R.drawable.bg_filter_btn)
            setPadding(dp(12), dp(10), dp(10), dp(10))
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(10) }
            setOnClickListener { openAlarmSoundPicker() }
        }
        val soundTextCol = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)
        }
        soundTextCol.addView(TextView(this).apply {
            text = "MY ALARM SOUND"
            textSize = 10.5f; setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
        })
        soundTextCol.addView(TextView(this).apply {
            text = api.alarmSoundTitle
            textSize = 14f; setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_text))
        })
        val chooseSoundBtn = TextView(this).apply {
            text = "Choose"
            textSize = 12.5f; setTypeface(null, Typeface.BOLD)
            setTextColor(Color.WHITE)
            setBackgroundResource(R.drawable.bg_pill_add)
            setPadding(dp(14), dp(7), dp(14), dp(7))
            setOnClickListener { openAlarmSoundPicker() }
        }
        soundBox.addView(soundTextCol)
        soundBox.addView(chooseSoundBtn)
        alarmCard.addView(soundBox)

        val snoozeOptions = listOf(5, 10, 15, 30)
        val snoozeSpinner = Spinner(this).apply {
            adapter = ArrayAdapter(context, android.R.layout.simple_spinner_dropdown_item, snoozeOptions.map { "Snooze duration: $it minutes" })
            setSelection(snoozeOptions.indexOf(api.snoozeMinutes).coerceAtLeast(0))
        }
        val vibCb = CheckBox(this).apply { text = "Vibrate during persistent alarms"; isChecked = api.alarmVibration; setTextColor(ContextCompat.getColor(context, R.color.mk_text)) }
        val privCb = CheckBox(this).apply { text = "Lock-screen privacy (hide drug name on notifications)"; isChecked = api.lockscreenPrivacy; setTextColor(ContextCompat.getColor(context, R.color.mk_text)) }

        alarmCard.addView(snoozeSpinner); alarmCard.addView(vibCb); alarmCard.addView(privCb)
        alarmCard.addView(View(this).apply { layoutParams = LinearLayout.LayoutParams(1, dp(8)) })
        alarmCard.addView(createPrimaryButton("Save Reminder Settings") {
            api.snoozeMinutes = snoozeOptions[snoozeSpinner.selectedItemPosition]
            api.alarmVibration = vibCb.isChecked
            api.lockscreenPrivacy = privCb.isChecked
            Toast.makeText(this, "Alarm settings saved.", Toast.LENGTH_SHORT).show()
        })
        alarmCard.addView(View(this).apply { layoutParams = LinearLayout.LayoutParams(1, dp(8)) })
        alarmCard.addView(Button(this).apply {
            text = "Preview Persistent Alarm (Test Sound & Stop)"
            isAllCaps = false; textSize = 13.5f; setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            setBackgroundResource(R.drawable.bg_card_selected)
            setOnClickListener {
                val svc = Intent(context, AlarmSoundService::class.java).apply {
                    action = AlarmSoundService.ACTION_START
                    putExtra(AndroidNotificationAdapter.EXTRA_MED_NAME, "Preview Alarm")
                    putExtra(AndroidNotificationAdapter.EXTRA_PATIENT_NAME, api.userName)
                    putExtra(AndroidNotificationAdapter.EXTRA_SCHEDULED_TIME, "Now")
                    putExtra(AndroidNotificationAdapter.EXTRA_NOTIF_ID, 7777)
                }
                ContextCompat.startForegroundService(context, svc)
            }
        })
        parent.addView(alarmCard)

        // About MediKin Hero (Matching Screenshot 4)
        val aboutHero = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; gravity = Gravity.CENTER_HORIZONTAL; setPadding(0, dp(6), 0, dp(16)) }
        aboutHero.addView(ImageView(this).apply { setImageResource(R.drawable.ic_medikin_logo); layoutParams = LinearLayout.LayoutParams(dp(64), dp(64)) })
        aboutHero.addView(TextView(this).apply { text = "MediKin"; textSize = 21f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)); setPadding(0, dp(8), 0, dp(2)) })
        aboutHero.addView(TextView(this).apply { text = "Version 1.0.0 · android · ${api.currentAccountEmail ?: ""}"; textSize = 12.5f; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary)) })
        parent.addView(aboutHero)

        val disclaimer = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL; setBackgroundResource(R.drawable.bg_callout); setPadding(dp(16), dp(14), dp(16), dp(14))
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(18) }
        }
        disclaimer.addView(TextView(this).apply { text = "Not medical advice"; textSize = 14f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)) })
        disclaimer.addView(TextView(this).apply { text = "MediKin helps you organize medications and reminders. Always follow the instructions of your doctor or pharmacist."; textSize = 13f; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary)); setPadding(0, dp(4), 0, 0) })
        parent.addView(disclaimer)

        // Prominent Sign Out Button with Confirmation Dialog (Works Online & Offline!)
        val signOutBtn = Button(this).apply {
            text = "Sign Out"
            isAllCaps = false
            textSize = 15f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_red))
            setBackgroundColor(Color.parseColor("#FEE2E2"))
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, dp(50))
            setOnClickListener { confirmSignOut() }
        }
        parent.addView(signOutBtn)
    }

    private fun confirmSignOut() {
        AlertDialog.Builder(this)
            .setTitle("Sign Out?")
            .setMessage("Are you sure you want to sign out of your MediKin account? Your unsynced offline records remain safely linked to your account.")
            .setNegativeButton("Cancel", null)
            .setPositiveButton("Sign Out") { _, _ ->
                stopService(Intent(this, AlarmSoundService::class.java))
                Thread {
                    api.logout()
                    runOnUiThread {
                        Toast.makeText(this, "Signed out securely.", Toast.LENGTH_SHORT).show()
                        val intent = Intent(this, LoginActivity::class.java)
                        intent.flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
                        startActivity(intent)
                        finish()
                    }
                }.start()
            }
            .show()
    }

    private fun createCard(): LinearLayout = LinearLayout(this).apply {
        orientation = LinearLayout.VERTICAL; setBackgroundResource(R.drawable.bg_card); setPadding(dp(18), dp(16), dp(18), dp(16))
    }

    private fun createPrimaryButton(label: String, onClick: () -> Unit): Button = Button(this).apply {
        text = label; isAllCaps = false; textSize = 14f; setTypeface(null, Typeface.BOLD); setTextColor(Color.WHITE)
        setBackgroundResource(R.drawable.bg_button_primary); setPadding(dp(18), dp(10), dp(18), dp(10))
        setOnClickListener { onClick() }
    }
}
