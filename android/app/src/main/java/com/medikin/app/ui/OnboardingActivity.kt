package com.medikin.app.ui

import android.Manifest
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Color
import android.graphics.Typeface
import android.graphics.drawable.GradientDrawable
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.provider.Settings
import android.text.InputType
import android.view.Gravity
import android.view.View
import android.widget.Button
import android.widget.EditText
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.core.app.ActivityCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import com.medikin.app.R
import com.medikin.app.data.local.MediKinDatabaseHelper
import com.medikin.app.data.remote.ApiClient
import com.medikin.app.notifications.AndroidNotificationAdapter
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

/**
 * MediKin Validated 5-Step Onboarding & Registration Flow.
 * - Step 1: Care Mode + Account Credentials (Username, Email, Password, Confirm Password with Show/Hide)
 * - Step 2: Personal Information (Full Name, Date of Birth, Emergency Phone — strictly validated!)
 * - Step 3: Care Profile Setup (Someone / Both only; skipped for Myself)
 * - Step 4: MANDATORY Android Notification & Exact Alarm Permission Setup (blocks continue if denied!)
 * - Step 5: Completion & Server Registration (atomic, case-insensitive unique username check!)
 */
class OnboardingActivity : AppCompatActivity() {

    private lateinit var api: ApiClient
    private lateinit var db: MediKinDatabaseHelper
    private lateinit var adapter: AndroidNotificationAdapter

    private lateinit var backBtn: TextView
    private lateinit var dotsContainer: LinearLayout
    private lateinit var stepContainer: FrameLayout
    private lateinit var primaryBtn: Button

    private var currentStep = 1
    private var selectedMode = "myself"
    private var username = ""
    private var email = ""
    private var password = ""
    private var passwordConfirm = ""
    private var fullName = ""
    private var dob = ""
    private var emergencyPhone = ""
    private var careRecipientName = ""
    private var careRecipientRelation = "Mother"
    private var isSubmitting = false

    private fun dp(v: Int): Int = (v * resources.displayMetrics.density).toInt()

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        InsetsHelper.setupEdgeToEdge(this)

        api = ApiClient(this)
        db = MediKinDatabaseHelper(this)
        adapter = AndroidNotificationAdapter(this)

        val root = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setBackgroundColor(ContextCompat.getColor(context, R.color.mk_bg))
        }

        val topBar = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER_VERTICAL
            setPadding(dp(18), dp(12), dp(18), dp(10))
        }
        backBtn = TextView(this).apply {
            text = "‹ Back"
            textSize = 15f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            setPadding(dp(4), dp(8), dp(12), dp(8))
            setOnClickListener { handleBack() }
        }
        dotsContainer = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER
            layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)
        }
        val rightSpacer = View(this).apply { layoutParams = LinearLayout.LayoutParams(dp(56), dp(1)) }
        topBar.addView(backBtn)
        topBar.addView(dotsContainer)
        topBar.addView(rightSpacer)
        root.addView(topBar)

        val scroll = ScrollView(this).apply {
            isFillViewport = true
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, 0, 1f)
        }
        stepContainer = FrameLayout(this).apply { setPadding(dp(22), dp(10), dp(22), dp(20)) }
        scroll.addView(stepContainer)
        root.addView(scroll)

        val bottomBar = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setBackgroundColor(ContextCompat.getColor(context, R.color.mk_bg))
            setPadding(dp(22), dp(10), dp(22), dp(16))
        }
        primaryBtn = Button(this).apply {
            text = "Continue"
            isAllCaps = false
            textSize = 16f
            setTypeface(null, Typeface.BOLD)
            setTextColor(Color.WHITE)
            setBackgroundResource(R.drawable.bg_button_primary)
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, dp(52))
            setOnClickListener { handleNext() }
        }
        bottomBar.addView(primaryBtn)
        root.addView(bottomBar)

        setContentView(root)
        InsetsHelper.applySafePadding(rootView = root, topTarget = topBar, bottomTarget = bottomBar, includeIme = true)
        renderStep()
    }

    override fun onResume() {
        super.onResume()
        // Automatically recheck permissions when user returns from Android Settings!
        if (currentStep == 4) {
            renderStep()
        }
    }

    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<out String>, grantResults: IntArray) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        if (requestCode == 202 && currentStep == 4) {
            renderStep()
        }
    }

    private fun hasNotificationPermission(): Boolean {
        val enabled = NotificationManagerCompat.from(this).areNotificationsEnabled()
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            return enabled && ContextCompat.checkSelfPermission(this, Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED
        }
        return enabled
    }

    private fun visibleSteps(): List<Int> =
        if (selectedMode == "myself") listOf(1, 2, 4, 5) else listOf(1, 2, 3, 4, 5)

    private fun updateProgressDots() {
        dotsContainer.removeAllViews()
        val teal = ContextCompat.getColor(this, R.color.mk_teal)
        val border = ContextCompat.getColor(this, R.color.mk_border)
        for (st in visibleSteps()) {
            val active = st == currentStep
            val dot = View(this).apply {
                val lp = LinearLayout.LayoutParams(if (active) dp(24) else dp(7), dp(7))
                lp.setMargins(dp(4), 0, dp(4), 0)
                layoutParams = lp
                background = GradientDrawable().apply {
                    shape = GradientDrawable.RECTANGLE
                    cornerRadius = dp(99).toFloat()
                    setColor(if (active) teal else border)
                }
            }
            dotsContainer.addView(dot)
        }
    }

    private fun renderStep() {
        updateProgressDots()
        stepContainer.removeAllViews()
        backBtn.visibility = if (currentStep == 5) View.INVISIBLE else View.VISIBLE
        primaryBtn.isEnabled = !isSubmitting
        primaryBtn.text = when (currentStep) {
            4 -> if (hasNotificationPermission()) "Continue" else "Enable Notifications"
            5 -> "Go to My Dashboard"
            else -> "Continue"
        }

        val body = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL }
        when (currentStep) {
            1 -> buildStep1Account(body)
            2 -> buildStep2PersonalInfo(body)
            3 -> buildStep3CareProfile(body)
            4 -> buildStep4MandatoryNotifications(body)
            5 -> buildStep5Complete(body)
        }
        stepContainer.addView(body)
    }

    // ==================== STEP 1: CARE MODE + ACCOUNT CREDENTIALS ====================
    private var s1UserEt: EditText? = null
    private var s1EmailEt: EditText? = null
    private var s1PassEt: EditText? = null
    private var s1PassConfirmEt: EditText? = null

    private fun buildStep1Account(body: LinearLayout) {
        body.addView(TextView(this).apply {
            text = "Who will you track\nmedications for?"
            textSize = 25f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_text))
            setPadding(0, dp(6), 0, dp(16))
        })

        val options = listOf(
            Triple("myself", R.drawable.ic_person, "Myself" to "Track my own medications"),
            Triple("someone", R.drawable.ic_care_heart, "Someone I care for" to "A family member or patient"),
            Triple("both", R.drawable.ic_group, "Both" to "Myself and others")
        )
        val cardViews = mutableListOf<Pair<String, LinearLayout>>()

        fun refreshCards() {
            val teal = ContextCompat.getColor(this, R.color.mk_teal)
            val border = ContextCompat.getColor(this, R.color.mk_border)
            for ((mode, card) in cardViews) {
                val isSel = mode == selectedMode
                card.setBackgroundResource(if (isSel) R.drawable.bg_card_selected else R.drawable.bg_card)
                val radio = card.findViewWithTag<TextView>("radio")
                radio?.text = if (isSel) "✓" else ""
                radio?.background = GradientDrawable().apply {
                    shape = GradientDrawable.OVAL
                    if (isSel) setColor(teal) else { setColor(Color.TRANSPARENT); setStroke(dp(2), border) }
                }
            }
        }

        for ((mode, iconRes, texts) in options) {
            val (title, subtitle) = texts
            val card = LinearLayout(this).apply {
                orientation = LinearLayout.HORIZONTAL
                gravity = Gravity.CENTER_VERTICAL
                setPadding(dp(12), dp(12), dp(14), dp(12))
                val lp = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT)
                lp.bottomMargin = dp(10)
                layoutParams = lp
                setOnClickListener {
                    selectedMode = mode
                    refreshCards()
                    updateProgressDots()
                }
            }
            val iconBox = LinearLayout(this).apply {
                gravity = Gravity.CENTER
                setBackgroundResource(R.drawable.bg_icon_mint)
                val lp = LinearLayout.LayoutParams(dp(40), dp(40))
                lp.marginEnd = dp(12)
                layoutParams = lp
            }
            iconBox.addView(ImageView(this).apply {
                setImageResource(iconRes)
                layoutParams = LinearLayout.LayoutParams(dp(20), dp(20))
            })
            val textCol = LinearLayout(this).apply {
                orientation = LinearLayout.VERTICAL
                layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)
            }
            textCol.addView(TextView(this).apply { text = title; textSize = 15f; setTypeface(null, Typeface.BOLD); setTextColor(ContextCompat.getColor(context, R.color.mk_text)) })
            textCol.addView(TextView(this).apply { text = subtitle; textSize = 12.5f; setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary)) })
            val radio = TextView(this).apply {
                tag = "radio"; gravity = Gravity.CENTER; textSize = 12f; setTypeface(null, Typeface.BOLD); setTextColor(Color.WHITE)
                layoutParams = LinearLayout.LayoutParams(dp(22), dp(22))
            }
            card.addView(iconBox); card.addView(textCol); card.addView(radio)
            cardViews.add(mode to card)
            body.addView(card)
        }
        refreshCards()

        body.addView(fieldLabel("Username *"))
        s1UserEt = styledInput("e.g. alexrivera").apply { setText(username) }
        body.addView(s1UserEt)

        body.addView(fieldLabel("Email address *"))
        s1EmailEt = styledInput("alex@example.com").apply {
            inputType = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS
            setText(email)
        }
        body.addView(s1EmailEt)

        body.addView(fieldLabel("Password * (8+ chars, letter & number)"))
        s1PassEt = styledInput("Create a strong password").apply {
            inputType = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_PASSWORD
            setText(password)
        }
        body.addView(s1PassEt)

        body.addView(fieldLabel("Confirm Password *"))
        s1PassConfirmEt = styledInput("Re-enter password").apply {
            inputType = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_PASSWORD
            setText(passwordConfirm)
        }
        body.addView(s1PassConfirmEt)

        var showPw = false
        body.addView(TextView(this).apply {
            text = "Show passwords"
            textSize = 12.5f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            setPadding(0, dp(8), 0, dp(6))
            setOnClickListener {
                showPw = !showPw
                val type = if (showPw) InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_VISIBLE_PASSWORD else InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_PASSWORD
                s1PassEt?.inputType = type
                s1PassConfirmEt?.inputType = type
                text = if (showPw) "Hide passwords" else "Show passwords"
            }
        })
    }

    // ==================== STEP 2: PERSONAL INFORMATION (STRICTLY VALIDATED) ====================
    private var s2NameEt: EditText? = null
    private var s2DobEt: EditText? = null
    private var s2PhoneEt: EditText? = null

    private fun buildStep2PersonalInfo(body: LinearLayout) {
        body.addView(TextView(this).apply {
            text = "Personal Information"
            textSize = 25f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_text))
            setPadding(0, dp(6), 0, dp(6))
        })
        body.addView(TextView(this).apply {
            text = "Complete your profile details below. All fields are validated before continuing."
            textSize = 14f
            setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
            setPadding(0, 0, 0, dp(16))
        })

        body.addView(fieldLabel("Full Name *"))
        s2NameEt = styledInput("e.g. Alex Rivera").apply { setText(fullName) }
        body.addView(s2NameEt)

        body.addView(fieldLabel("Date of Birth * (YYYY-MM-DD)"))
        s2DobEt = styledInput("e.g. 1995-05-14").apply { setText(dob) }
        body.addView(s2DobEt)

        body.addView(fieldLabel("Emergency Phone *"))
        s2PhoneEt = styledInput("e.g. +63 917 555 0101").apply {
            inputType = InputType.TYPE_CLASS_PHONE
            setText(emergencyPhone)
        }
        body.addView(s2PhoneEt)
    }

    // ==================== STEP 3: CARE PROFILE SETUP ====================
    private var s3NameEt: EditText? = null
    private var s3RelEt: EditText? = null

    private fun buildStep3CareProfile(body: LinearLayout) {
        body.addView(TextView(this).apply {
            text = "Care Profile Setup"
            textSize = 25f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_text))
            setPadding(0, dp(6), 0, dp(6))
        })
        body.addView(TextView(this).apply {
            text = "Add the person you are caring for so their medications stay organized separately."
            textSize = 14f
            setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
            setPadding(0, 0, 0, dp(16))
        })

        body.addView(fieldLabel("Loved one's full name *"))
        s3NameEt = styledInput("e.g. Elena Rivera").apply { setText(careRecipientName) }
        body.addView(s3NameEt)

        body.addView(fieldLabel("Relationship *"))
        s3RelEt = styledInput("e.g. Mother, Father, Spouse").apply { setText(careRecipientRelation) }
        body.addView(s3RelEt)
    }

    // ==================== STEP 4: MANDATORY NOTIFICATION & ALARM PERMISSION ====================
    private fun buildStep4MandatoryNotifications(body: LinearLayout) {
        val notifOk = hasNotificationPermission()
        val exactOk = adapter.canScheduleExactAlarms()

        body.addView(TextView(this).apply {
            text = "Never miss an important\nmedication reminder."
            textSize = 24f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_text))
            setPadding(0, dp(6), 0, dp(8))
        })
        body.addView(TextView(this).apply {
            text = "MediKin helps you remember your medication schedule through timely notifications and audible alarms. Enable notifications so you can receive reminders when it is time to take your medication."
            textSize = 14f
            setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
            setPadding(0, 0, 0, dp(16))
        })

        val card = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setBackgroundResource(R.drawable.bg_card)
            setPadding(dp(16), dp(16), dp(16), dp(16))
        }
        val benefits = listOf(
            "✓  Audible medication alarms",
            "✓  Timely medication notifications",
            "✓  Repeated reminders until acknowledged",
            "✓  Offline medication reminders"
        )
        for (b in benefits) {
            card.addView(TextView(this).apply {
                text = b
                textSize = 14f
                setTypeface(null, Typeface.BOLD)
                setTextColor(ContextCompat.getColor(context, R.color.mk_text))
                setPadding(0, dp(4), 0, dp(4))
            })
        }

        // Live permission status readout
        card.addView(TextView(this).apply {
            text = if (notifOk) "Notification Permission: GRANTED ✓" else "Notification Permission: REQUIRED (Not Granted)"
            textSize = 13f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, if (notifOk) R.color.mk_green else R.color.mk_red))
            setPadding(0, dp(12), 0, dp(4))
        })
        card.addView(TextView(this).apply {
            text = if (exactOk) "Exact Alarm Access: GRANTED ✓" else "Exact Alarm Access: Recommended for exact alarm clock timing"
            textSize = 12.5f
            setTextColor(ContextCompat.getColor(context, if (exactOk) R.color.mk_green else R.color.mk_amber))
            setPadding(0, 0, 0, dp(10))
        })

        if (!notifOk && api.notifPermissionAsked) {
            card.addView(TextView(this).apply {
                text = "Without notification permission, MediKin cannot alert you when doses are due. Open Android Settings, enable Notifications for MediKin, then return here."
                textSize = 13f
                setTextColor(ContextCompat.getColor(context, R.color.mk_red))
                setPadding(0, dp(4), 0, dp(10))
            })
            card.addView(Button(this).apply {
                text = "Open Android Notification Settings"
                isAllCaps = false
                setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
                setBackgroundResource(R.drawable.bg_card_selected)
                setOnClickListener { openAppNotificationSettings() }
            })
        }

        if (notifOk && !exactOk && Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
            card.addView(Button(this).apply {
                text = "Allow Exact Alarms in Settings (Recommended)"
                isAllCaps = false
                setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
                setBackgroundResource(R.drawable.bg_card_selected)
                setOnClickListener {
                    try {
                        startActivity(Intent(Settings.ACTION_REQUEST_SCHEDULE_EXACT_ALARM, Uri.parse("package:$packageName")))
                    } catch (_: Exception) {
                        openAppNotificationSettings()
                    }
                }
            })
        }

        body.addView(card)

        body.addView(TextView(this).apply {
            text = "Notifications and alarm permissions are required for MediKin's reminder functionality."
            textSize = 12.5f
            setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
            setPadding(0, dp(12), 0, dp(8))
        })

        if (!notifOk) {
            body.addView(TextView(this).apply {
                text = "Exit setup for now"
                textSize = 13f
                gravity = Gravity.CENTER
                setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
                setPadding(dp(8), dp(8), dp(8), dp(8))
                setOnClickListener { finish() }
            })
        }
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

    // ==================== STEP 5: COMPLETION ====================
    private fun buildStep5Complete(body: LinearLayout) {
        body.gravity = Gravity.CENTER_HORIZONTAL
        body.addView(ImageView(this).apply {
            setImageResource(R.drawable.ic_medikin_logo)
            val lp = LinearLayout.LayoutParams(dp(76), dp(76))
            lp.topMargin = dp(28); lp.bottomMargin = dp(18)
            layoutParams = lp
        })
        body.addView(TextView(this).apply {
            text = "You're ready to care\nwith confidence."
            textSize = 26f
            gravity = Gravity.CENTER
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_text))
            setPadding(0, 0, 0, dp(10))
        })
        body.addView(TextView(this).apply {
            text = "Your MediKin experience is ready. Start organizing medications and keeping track of important routines."
            textSize = 15f
            gravity = Gravity.CENTER
            setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
            setPadding(dp(8), 0, dp(8), dp(20))
        })
    }

    private fun handleBack() {
        val steps = visibleSteps()
        val idx = steps.indexOf(currentStep)
        if (idx <= 0) finish() else { currentStep = steps[idx - 1]; renderStep() }
    }

    private fun handleNext() {
        if (isSubmitting) return

        when (currentStep) {
            1 -> {
                val u = s1UserEt?.text?.toString()?.trim().orEmpty()
                val e = s1EmailEt?.text?.toString()?.trim().orEmpty()
                val p = s1PassEt?.text?.toString().orEmpty()
                val pc = s1PassConfirmEt?.text?.toString().orEmpty()

                if (!Regex("^[A-Za-z0-9._-]{3,40}$").matches(u)) {
                    s1UserEt?.error = "Username must be 3-40 chars (letters, numbers, . _ -)"
                    s1UserEt?.requestFocus()
                    return
                }
                if (!android.util.Patterns.EMAIL_ADDRESS.matcher(e).matches()) {
                    s1EmailEt?.error = "Enter a valid email address"
                    s1EmailEt?.requestFocus()
                    return
                }
                if (p.length < 8 || !p.any { it.isLetter() } || !p.any { it.isDigit() }) {
                    s1PassEt?.error = "Password must be 8+ characters with a letter and a number"
                    s1PassEt?.requestFocus()
                    return
                }
                if (p != pc) {
                    s1PassConfirmEt?.error = "Passwords do not match"
                    s1PassConfirmEt?.requestFocus()
                    return
                }
                username = u; email = e; password = p; passwordConfirm = pc
            }
            2 -> {
                val fn = s2NameEt?.text?.toString()?.trim().orEmpty()
                val d = s2DobEt?.text?.toString()?.trim().orEmpty()
                val ph = s2PhoneEt?.text?.toString()?.trim().orEmpty()

                if (fn.length < 2) {
                    s2NameEt?.error = "Full name is required (at least 2 characters)"
                    s2NameEt?.requestFocus()
                    return
                }
                val parsedDob = parseStrictPastDate(d)
                if (parsedDob == null) {
                    s2DobEt?.error = "Enter a valid past date (YYYY-MM-DD)"
                    s2DobEt?.requestFocus()
                    return
                }
                val digits = ph.filter { it.isDigit() }
                if (digits.length < 7 || digits.length > 15) {
                    s2PhoneEt?.error = "Enter a valid emergency phone (7-15 digits)"
                    s2PhoneEt?.requestFocus()
                    return
                }
                fullName = fn; dob = d; emergencyPhone = ph
            }
            3 -> {
                val cn = s3NameEt?.text?.toString()?.trim().orEmpty()
                val cr = s3RelEt?.text?.toString()?.trim().orEmpty()
                if (cn.length < 2) {
                    s3NameEt?.error = "Please enter your loved one's name"
                    s3NameEt?.requestFocus()
                    return
                }
                if (cr.isEmpty()) {
                    s3RelEt?.error = "Please enter their relationship"
                    s3RelEt?.requestFocus()
                    return
                }
                careRecipientName = cn; careRecipientRelation = cr
            }
            4 -> {
                // MANDATORY NOTIFICATION PERMISSION CHECK — cannot bypass!
                if (!hasNotificationPermission()) {
                    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU && !api.notifPermissionAsked) {
                        api.notifPermissionAsked = true
                        ActivityCompat.requestPermissions(this, arrayOf(Manifest.permission.POST_NOTIFICATIONS), 202)
                    } else {
                        openAppNotificationSettings()
                    }
                    return
                }
                api.remindersEnabled = true
            }
            5 -> {
                submitRegistrationToServer()
                return
            }
        }

        val steps = visibleSteps()
        val idx = steps.indexOf(currentStep)
        if (idx in 0 until steps.lastIndex) {
            currentStep = steps[idx + 1]
            renderStep()
        }
    }

    private fun parseStrictPastDate(s: String): Date? {
        if (!Regex("^\\d{4}-\\d{2}-\\d{2}$").matches(s)) return null
        return try {
            val fmt = SimpleDateFormat("yyyy-MM-dd", Locale.US).apply { isLenient = false }
            val dt = fmt.parse(s) ?: return null
            if (dt.after(Date())) return null
            dt
        } catch (_: Exception) {
            null
        }
    }

    private fun submitRegistrationToServer() {
        isSubmitting = true
        primaryBtn.isEnabled = false
        primaryBtn.text = "Creating your MediKin account..."

        Thread {
            val res = api.register(
                fullName = fullName,
                username = username,
                email = email,
                password = password,
                passwordConfirm = passwordConfirm,
                trackingMode = selectedMode,
                dob = dob,
                emergencyContact = emergencyPhone,
                careRecipientName = careRecipientName,
                careRecipientRel = careRecipientRelation
            )
            runOnUiThread {
                isSubmitting = false
                if (res.isSuccess) {
                    val acctEmail = api.currentAccountEmail ?: email.lowercase()
                    api.onboardingDone = true
                    if (db.getPatients(acctEmail).isEmpty()) {
                        val notes = "DOB: $dob · Emergency: $emergencyPhone"
                        when (selectedMode) {
                            "myself" -> db.addPatient(fullName, "Self", notes, acctEmail)
                            "someone" -> db.addPatient(careRecipientName, careRecipientRelation, "", acctEmail)
                            else -> {
                                db.addPatient(fullName, "Self", notes, acctEmail)
                                if (careRecipientName.isNotEmpty()) {
                                    db.addPatient(careRecipientName, careRecipientRelation, "", acctEmail)
                                }
                            }
                        }
                    }
                    val intent = Intent(this, MainActivity::class.java)
                    intent.flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
                    startActivity(intent)
                } else {
                    primaryBtn.isEnabled = true
                    primaryBtn.text = "Go to My Dashboard"
                    val errMsg = res.exceptionOrNull()?.message ?: "Registration failed."
                    Toast.makeText(this, errMsg, Toast.LENGTH_LONG).show()
                    // If duplicate username/email, return to Step 1 so user can fix it immediately
                    if (errMsg.contains("username", true) || errMsg.contains("email", true)) {
                        currentStep = 1
                        renderStep()
                    }
                }
            }
        }.start()
    }

    private fun fieldLabel(text: String): TextView = TextView(this).apply {
        this.text = text; textSize = 13f; setTypeface(null, Typeface.BOLD)
        setTextColor(ContextCompat.getColor(context, R.color.mk_text))
        setPadding(0, dp(10), 0, dp(5))
    }

    private fun styledInput(hintText: String): EditText = EditText(this).apply {
        hint = hintText
        setBackgroundResource(R.drawable.bg_input)
        setPadding(dp(14), dp(13), dp(14), dp(13))
        setTextColor(ContextCompat.getColor(context, R.color.mk_text))
        setHintTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
    }
}
