package com.medikin.app.ui

import android.app.TimePickerDialog
import android.content.Intent
import android.graphics.Color
import android.graphics.Typeface
import android.graphics.drawable.GradientDrawable
import android.os.Bundle
import android.text.Editable
import android.text.InputType
import android.text.TextWatcher
import android.view.Gravity
import android.widget.AdapterView
import android.widget.ArrayAdapter
import android.widget.Button
import android.widget.EditText
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.Spinner
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import com.medikin.app.R
import com.medikin.app.data.local.MediKinDatabaseHelper
import com.medikin.app.data.remote.ApiClient
import com.medikin.app.notifications.AlarmSoundService
import com.medikin.app.notifications.AndroidNotificationAdapter
import java.util.Locale

/**
 * MediKin Guided Full-Screen Add Medication Experience.
 * Structured into 4 clear sections: Medication Info, Schedule Builder with live summary,
 * Reminder Mode (Normal Reminder vs Persistent Alarm), and Live Preview Summary Card.
 */
class AddMedicationActivity : AppCompatActivity() {

    private fun dp(v: Int): Int = (v * resources.displayMetrics.density).toInt()

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        InsetsHelper.setupEdgeToEdge(this)

        val api = ApiClient(this)
        val db = MediKinDatabaseHelper(this)
        val notifier = AndroidNotificationAdapter(this)
        val acctEmail = api.currentAccountEmail ?: "local"
        val patients = db.getPatients(acctEmail)

        if (patients.isEmpty()) {
            db.addPatient(api.userName, "Self", "", acctEmail)
        }
        val activePatients = db.getPatients(acctEmail)

        var selectedReminderMode = "normal"

        val root = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setBackgroundColor(ContextCompat.getColor(context, R.color.mk_bg))
        }

        // Top Bar
        val topBar = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER_VERTICAL
            setBackgroundColor(ContextCompat.getColor(context, R.color.mk_surface))
            setPadding(dp(16), dp(12), dp(16), dp(12))
            elevation = dp(2).toFloat()
        }
        topBar.addView(TextView(this).apply {
            text = "‹ Back"
            textSize = 15f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            setPadding(dp(4), dp(6), dp(14), dp(6))
            setOnClickListener { finish() }
        })
        topBar.addView(TextView(this).apply {
            text = "Add Medication"
            textSize = 18f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_text))
        })
        root.addView(topBar)

        val scroll = ScrollView(this).apply {
            isFillViewport = true
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, 0, 1f)
        }
        val content = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(dp(18), dp(16), dp(18), dp(24))
        }

        fun sectionHeader(step: String, title: String) = TextView(this).apply {
            text = "$step · $title"
            textSize = 12f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            setPadding(dp(2), dp(12), 0, dp(8))
        }
        fun fieldLabel(t: String) = TextView(this).apply {
            text = t; textSize = 13f; setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_text))
            setPadding(0, dp(10), 0, dp(5))
        }
        fun styledInput(hintText: String, initial: String = "") = EditText(this).apply {
            hint = hintText
            if (initial.isNotEmpty()) setText(initial)
            setBackgroundResource(R.drawable.bg_input)
            setPadding(dp(14), dp(12), dp(14), dp(12))
            setTextColor(ContextCompat.getColor(context, R.color.mk_text))
            setHintTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
        }
        fun cardBox() = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setBackgroundResource(R.drawable.bg_card)
            setPadding(dp(16), dp(14), dp(16), dp(16))
        }

        // SECTION A: Medication Information
        content.addView(sectionHeader("SECTION 1", "MEDICATION INFORMATION"))
        val cardA = cardBox()
        val patSpinner = Spinner(this).apply {
            adapter = ArrayAdapter(context, android.R.layout.simple_spinner_dropdown_item, activePatients.map { "${it.fullName} (${it.relationship})" })
        }
        val nameEt = styledInput("e.g. Amlodipine")
        val strengthEt = styledInput("e.g. 5 mg")
        val dosageEt = styledInput("e.g. 1", "1").apply { inputType = InputType.TYPE_CLASS_NUMBER or InputType.TYPE_NUMBER_FLAG_DECIMAL }
        val unitEt = styledInput("e.g. tablet, capsule, mL", "tablet")

        cardA.addView(fieldLabel("Assigned Profile"))
        cardA.addView(patSpinner)
        cardA.addView(fieldLabel("Medication Name *"))
        cardA.addView(nameEt)
        cardA.addView(fieldLabel("Strength (optional)"))
        cardA.addView(strengthEt)
        cardA.addView(fieldLabel("Prescribed Dosage *"))
        cardA.addView(dosageEt)
        cardA.addView(fieldLabel("Dosage Unit *"))
        cardA.addView(unitEt)
        content.addView(cardA)

        // SECTION B: Medication Schedule (Digital Time Picker — No Typing Needed)
        content.addView(sectionHeader("SECTION 2", "MEDICATION SCHEDULE"))
        val cardB = cardBox()
        var selectedHour24 = 8
        var selectedMinute = 0

        fun formatted24h(): String = String.format(Locale.US, "%02d:%02d", selectedHour24, selectedMinute)
        fun formatted12h(): String {
            val h12 = when {
                selectedHour24 == 0 -> 12
                selectedHour24 > 12 -> selectedHour24 - 12
                else -> selectedHour24
            }
            val ampm = if (selectedHour24 < 12) "AM" else "PM"
            return String.format(Locale.US, "%d:%02d %s", h12, selectedMinute, ampm)
        }

        val liveSchedTv = TextView(this).apply {
            text = "Every day at 8:00 AM"
            textSize = 14f; setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            setBackgroundResource(R.drawable.bg_card_selected)
            setPadding(dp(12), dp(10), dp(12), dp(10))
        }

        val hourDigitTv = TextView(this).apply {
            text = "08"; textSize = 34f; setTypeface(Typeface.MONOSPACE, Typeface.BOLD)
            gravity = Gravity.CENTER; setTextColor(ContextCompat.getColor(context, R.color.mk_text))
            setBackgroundResource(R.drawable.bg_input)
            layoutParams = LinearLayout.LayoutParams(dp(74), dp(58))
        }
        val minDigitTv = TextView(this).apply {
            text = "00"; textSize = 34f; setTypeface(Typeface.MONOSPACE, Typeface.BOLD)
            gravity = Gravity.CENTER; setTextColor(ContextCompat.getColor(context, R.color.mk_text))
            setBackgroundResource(R.drawable.bg_input)
            layoutParams = LinearLayout.LayoutParams(dp(74), dp(58))
        }
        val amBtn = TextView(this).apply {
            text = "AM"; textSize = 13f; setTypeface(null, Typeface.BOLD); gravity = Gravity.CENTER
            layoutParams = LinearLayout.LayoutParams(dp(56), dp(34)).apply { bottomMargin = dp(6) }
        }
        val pmBtn = TextView(this).apply {
            text = "PM"; textSize = 13f; setTypeface(null, Typeface.BOLD); gravity = Gravity.CENTER
            layoutParams = LinearLayout.LayoutParams(dp(56), dp(34))
        }

        val previewSummaryTv = TextView(this).apply {
            textSize = 13.5f; setTextColor(ContextCompat.getColor(context, R.color.mk_text))
        }

        fun refreshPreview() {
            val h12 = when {
                selectedHour24 == 0 -> 12
                selectedHour24 > 12 -> selectedHour24 - 12
                else -> selectedHour24
            }
            val isAm = selectedHour24 < 12
            hourDigitTv.text = String.format(Locale.US, "%02d", h12)
            minDigitTv.text = String.format(Locale.US, "%02d", selectedMinute)
            amBtn.setBackgroundResource(if (isAm) R.drawable.bg_pill_add else R.drawable.bg_nav_pill)
            amBtn.setTextColor(if (isAm) Color.WHITE else ContextCompat.getColor(this, R.color.mk_teal))
            pmBtn.setBackgroundResource(if (!isAm) R.drawable.bg_pill_add else R.drawable.bg_nav_pill)
            pmBtn.setTextColor(if (!isAm) Color.WHITE else ContextCompat.getColor(this, R.color.mk_teal))

            val mName = nameEt.text.toString().trim().ifEmpty { "Not entered yet" }
            val str = strengthEt.text.toString().trim()
            val dos = dosageEt.text.toString().trim().ifEmpty { "1" }
            val unit = unitEt.text.toString().trim().ifEmpty { "tablet" }
            val tm12 = formatted12h()
            val pat = activePatients.getOrNull(patSpinner.selectedItemPosition)?.fullName ?: api.userName
            val remLbl = if (selectedReminderMode == "persistent_alarm") "Persistent Alarm" else "Normal Reminder"
            liveSchedTv.text = "Every day at $tm12"
            previewSummaryTv.text = "Medication: $mName ${str}\nDosage: $dos $unit\nSchedule: Every day at $tm12\nReminder: $remLbl\nProfile: $pat"
        }

        fun openNativeClockPicker() {
            TimePickerDialog(this, { _, hourOfDay, minute ->
                selectedHour24 = hourOfDay
                selectedMinute = minute
                refreshPreview()
            }, selectedHour24, selectedMinute, false).show()
        }

        fun stepBtn(symbol: String, onClick: () -> Unit) = TextView(this).apply {
            text = symbol; textSize = 15f; setTypeface(null, Typeface.BOLD); gravity = Gravity.CENTER
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            setBackgroundResource(R.drawable.bg_nav_pill)
            layoutParams = LinearLayout.LayoutParams(dp(74), dp(32)).apply { topMargin = dp(4); bottomMargin = dp(4) }
            setOnClickListener { onClick() }
        }

        hourDigitTv.setOnClickListener { openNativeClockPicker() }
        minDigitTv.setOnClickListener { openNativeClockPicker() }
        amBtn.setOnClickListener { if (selectedHour24 >= 12) { selectedHour24 -= 12; refreshPreview() } }
        pmBtn.setOnClickListener { if (selectedHour24 < 12) { selectedHour24 += 12; refreshPreview() } }

        val digitalClockRow = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER
            setBackgroundResource(R.drawable.bg_filter_btn)
            setPadding(dp(12), dp(12), dp(12), dp(12))
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(10) }
        }
        val hourCol = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL; gravity = Gravity.CENTER_HORIZONTAL
            addView(stepBtn("▲") {
                val base = if (selectedHour24 < 12) 0 else 12
                selectedHour24 = base + ((selectedHour24 - base + 1) % 12)
                refreshPreview()
            })
            addView(hourDigitTv)
            addView(stepBtn("▼") {
                val base = if (selectedHour24 < 12) 0 else 12
                selectedHour24 = base + ((selectedHour24 - base + 11) % 12)
                refreshPreview()
            })
        }
        val colonTv = TextView(this).apply {
            text = ":"; textSize = 30f; setTypeface(Typeface.MONOSPACE, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            setPadding(dp(10), 0, dp(10), 0)
        }
        val minCol = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL; gravity = Gravity.CENTER_HORIZONTAL
            addView(stepBtn("▲") {
                selectedMinute = (selectedMinute + 5) % 60
                refreshPreview()
            })
            addView(minDigitTv)
            addView(stepBtn("▼") {
                selectedMinute = (selectedMinute + 55) % 60
                refreshPreview()
            })
        }
        val ampmCol = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL; gravity = Gravity.CENTER
            setPadding(dp(14), 0, 0, 0)
            addView(amBtn)
            addView(pmBtn)
        }
        digitalClockRow.addView(hourCol)
        digitalClockRow.addView(colonTv)
        digitalClockRow.addView(minCol)
        digitalClockRow.addView(ampmCol)

        // Tap-to-pick clock dial shortcut
        val clockPickerHint = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL; gravity = Gravity.CENTER
            setPadding(0, 0, 0, dp(8))
            setOnClickListener { openNativeClockPicker() }
            addView(ImageView(context).apply {
                setImageResource(R.drawable.ic_clock)
                layoutParams = LinearLayout.LayoutParams(dp(15), dp(15)).apply { marginEnd = dp(6) }
            })
            addView(TextView(context).apply {
                text = "Tap digits for exact minute clock picker"
                textSize = 12f; setTypeface(null, Typeface.BOLD)
                setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            })
        }

        val presetRow = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL; setPadding(0, dp(4), 0, dp(10)) }
        for ((lbl, hm) in listOf("8:00 AM" to (8 to 0), "12:00 PM" to (12 to 0), "6:00 PM" to (18 to 0), "9:00 PM" to (21 to 0))) {
            presetRow.addView(TextView(this).apply {
                text = lbl; textSize = 11.5f; gravity = Gravity.CENTER; setTypeface(null, Typeface.BOLD)
                setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
                setBackgroundResource(R.drawable.bg_nav_pill)
                setPadding(dp(6), dp(7), dp(6), dp(7))
                layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f).apply { setMargins(dp(3), 0, dp(3), 0) }
                setOnClickListener { selectedHour24 = hm.first; selectedMinute = hm.second; refreshPreview() }
            })
        }
        cardB.addView(fieldLabel("Scheduled Time *"))
        cardB.addView(digitalClockRow)
        cardB.addView(clockPickerHint)
        cardB.addView(presetRow)
        cardB.addView(liveSchedTv)
        content.addView(cardB)

        // SECTION C: Reminder Settings (Normal Reminder vs Persistent Alarm)
        content.addView(sectionHeader("SECTION 3", "REMINDER SETTINGS"))
        val cardC = cardBox()
        val modeCards = mutableListOf<Pair<String, LinearLayout>>()

        fun refreshModeCards() {
            val teal = ContextCompat.getColor(this, R.color.mk_teal)
            val border = ContextCompat.getColor(this, R.color.mk_border)
            for ((mode, c) in modeCards) {
                val active = mode == selectedReminderMode
                c.setBackgroundResource(if (active) R.drawable.bg_card_selected else R.drawable.bg_card)
                val radio = c.findViewWithTag<TextView>("r")
                radio?.text = if (active) "✓" else ""
                radio?.background = GradientDrawable().apply {
                    shape = GradientDrawable.OVAL
                    if (active) setColor(teal) else { setColor(Color.TRANSPARENT); setStroke(dp(2), border) }
                }
            }
            refreshPreview()
        }

        for ((mode, title, desc) in listOf(
            Triple("normal", "Normal Reminder", "Receive a regular notification when it is time."),
            Triple("persistent_alarm", "Persistent Alarm", "Keep sounding until you stop or snooze the alarm.")
        )) {
            val mc = LinearLayout(this).apply {
                orientation = LinearLayout.HORIZONTAL; gravity = Gravity.CENTER_VERTICAL
                setPadding(dp(12), dp(12), dp(12), dp(12))
                layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT).apply { bottomMargin = dp(8) }
                setOnClickListener { selectedReminderMode = mode; refreshModeCards() }
            }
            val iconBox = LinearLayout(this).apply {
                gravity = Gravity.CENTER; setBackgroundResource(R.drawable.bg_icon_mint)
                layoutParams = LinearLayout.LayoutParams(dp(38), dp(38)).apply { marginEnd = dp(12) }
            }
            iconBox.addView(ImageView(this).apply { setImageResource(R.drawable.ic_bell); layoutParams = LinearLayout.LayoutParams(dp(19), dp(19)) })
            val col = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f) }
            col.addView(TextView(this).apply { text = title; textSize = 14.5f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)) })
            col.addView(TextView(this).apply { text = desc; textSize = 12.5f; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary)) })
            val radio = TextView(this).apply { tag = "r"; gravity = Gravity.CENTER; textSize = 12f; setTextColor(Color.WHITE); setTypeface(null, Typeface.BOLD); layoutParams = LinearLayout.LayoutParams(dp(22), dp(22)) }
            mc.addView(iconBox); mc.addView(col); mc.addView(radio)
            modeCards.add(mode to mc)
            cardC.addView(mc)
        }
        cardC.addView(TextView(this).apply {
            text = "Preview Alarm Sound"
            textSize = 13f; setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            setPadding(dp(4), dp(6), dp(4), dp(2))
            setOnClickListener {
                val svc = Intent(context, AlarmSoundService::class.java).apply {
                    action = AlarmSoundService.ACTION_START
                    putExtra(AndroidNotificationAdapter.EXTRA_MED_NAME, nameEt.text.toString().trim().ifEmpty { "Sample Medication" })
                    putExtra(AndroidNotificationAdapter.EXTRA_PATIENT_NAME, api.userName)
                    putExtra(AndroidNotificationAdapter.EXTRA_SCHEDULED_TIME, formatted24h())
                    putExtra(AndroidNotificationAdapter.EXTRA_NOTIF_ID, 7778)
                }
                ContextCompat.startForegroundService(context, svc)
            }
        })
        content.addView(cardC)

        // SECTION D: Stock & Live Summary Preview
        content.addView(sectionHeader("SECTION 4", "INVENTORY & SUMMARY PREVIEW"))
        val cardD = cardBox()
        val stockEt = styledInput("e.g. 30", "30").apply { inputType = InputType.TYPE_CLASS_NUMBER or InputType.TYPE_NUMBER_FLAG_DECIMAL }
        cardD.addView(fieldLabel("Initial Stock Quantity (optional)"))
        cardD.addView(stockEt)
        cardD.addView(fieldLabel("Medication Summary Preview"))
        cardD.addView(previewSummaryTv)
        content.addView(cardD)

        val watcher = object : TextWatcher {
            override fun beforeTextChanged(s: CharSequence?, start: Int, count: Int, after: Int) {}
            override fun onTextChanged(s: CharSequence?, start: Int, before: Int, count: Int) { refreshPreview() }
            override fun afterTextChanged(s: Editable?) {}
        }
        nameEt.addTextChangedListener(watcher); strengthEt.addTextChangedListener(watcher)
        dosageEt.addTextChangedListener(watcher); unitEt.addTextChangedListener(watcher)
        patSpinner.onItemSelectedListener = object : AdapterView.OnItemSelectedListener {
            override fun onItemSelected(p: AdapterView<*>?, v: android.view.View?, pos: Int, id: Long) { refreshPreview() }
            override fun onNothingSelected(p: AdapterView<*>?) {}
        }
        refreshModeCards()

        scroll.addView(content)
        root.addView(scroll)

        // Pinned Safe-Area Save Button
        val bottomBar = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setBackgroundColor(ContextCompat.getColor(context, R.color.mk_surface))
            setPadding(dp(18), dp(12), dp(18), dp(16))
            elevation = dp(6).toFloat()
        }
        val saveBtn = Button(this).apply {
            text = "Save Medication"
            isAllCaps = false; textSize = 16f; setTypeface(null, Typeface.BOLD); setTextColor(Color.WHITE)
            setBackgroundResource(R.drawable.bg_button_primary)
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, dp(52))
            setOnClickListener {
                val medName = nameEt.text.toString().trim()
                val dosage = dosageEt.text.toString().toDoubleOrNull()
                val timeStr = formatted24h()
                if (medName.isEmpty()) { nameEt.error = "Medication name is required"; nameEt.requestFocus(); return@setOnClickListener }
                if (dosage == null || dosage <= 0.0) { dosageEt.error = "Dosage must be greater than 0"; dosageEt.requestFocus(); return@setOnClickListener }

                isEnabled = false
                val patient = activePatients[patSpinner.selectedItemPosition]
                val medId = db.addMedication(
                    patientId = patient.id,
                    name = medName,
                    strength = strengthEt.text.toString().trim(),
                    dosage = dosage,
                    unit = unitEt.text.toString().trim().ifEmpty { "tablet" },
                    scheduleTime = timeStr,
                    initialStock = stockEt.text.toString().toDoubleOrNull() ?: 30.0,
                    reminderMode = selectedReminderMode,
                    accountEmail = acctEmail
                )
                notifier.scheduleDailyReminder(medId.toInt(), medName, patient.fullName, timeStr, selectedReminderMode)
                // Immediately push to server in background when online (stays queued if offline)
                Thread { api.syncPendingOperations(db) }.start()
                Toast.makeText(context, "Medication added successfully. Your reminder schedule is ready.", Toast.LENGTH_LONG).show()
                setResult(RESULT_OK)
                finish()
            }
        }
        bottomBar.addView(saveBtn)
        root.addView(bottomBar)

        setContentView(root)
        InsetsHelper.applySafePadding(rootView = root, topTarget = topBar, bottomTarget = bottomBar, includeIme = true)
    }
}
