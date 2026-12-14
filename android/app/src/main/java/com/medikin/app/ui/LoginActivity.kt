package com.medikin.app.ui

import android.content.Intent
import android.graphics.Color
import android.graphics.Typeface
import android.os.Bundle
import android.text.InputType
import android.view.Gravity
import android.widget.Button
import android.widget.EditText
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import com.medikin.app.R
import com.medikin.app.data.local.MediKinDatabaseHelper
import com.medikin.app.data.remote.ApiClient

/**
 * MediKin Native Android Sign In Screen.
 * Connects automatically to the configured production MediKin backend (no API URL exposed to users).
 */
class LoginActivity : AppCompatActivity() {

    private fun dp(v: Int): Int = (v * resources.displayMetrics.density).toInt()

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        InsetsHelper.setupEdgeToEdge(this)

        val api = ApiClient(this)
        val db = MediKinDatabaseHelper(this)

        val root = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setBackgroundColor(ContextCompat.getColor(context, R.color.mk_bg))
        }

        val topBar = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER_VERTICAL
            setPadding(dp(18), dp(12), dp(18), dp(8))
        }
        topBar.addView(TextView(this).apply {
            text = "‹ Back"
            textSize = 15f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            setPadding(dp(4), dp(8), dp(12), dp(8))
            setOnClickListener {
                startActivity(Intent(context, WelcomeActivity::class.java))
                finish()
            }
        })
        root.addView(topBar)

        val scroll = ScrollView(this).apply {
            isFillViewport = true
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, 0, 1f)
        }
        val content = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(dp(24), dp(12), dp(24), dp(20))
        }

        content.addView(ImageView(this).apply {
            setImageResource(R.drawable.ic_medikin_logo)
            val lp = LinearLayout.LayoutParams(dp(58), dp(58))
            lp.bottomMargin = dp(14)
            layoutParams = lp
        })
        content.addView(TextView(this).apply {
            text = "Sign in to MediKin"
            textSize = 25f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_text))
        })
        content.addView(TextView(this).apply {
            text = "Sign in with your username or email to access your medications and automatic cloud sync."
            textSize = 14f
            setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
            setPadding(0, dp(4), 0, dp(22))
        })

        fun fieldLabel(t: String) = TextView(this).apply {
            text = t
            textSize = 13f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_text))
            setPadding(0, dp(10), 0, dp(6))
        }
        fun styledInput(hintText: String, isPassword: Boolean = false) = EditText(this).apply {
            hint = hintText
            setBackgroundResource(R.drawable.bg_input)
            setPadding(dp(14), dp(14), dp(14), dp(14))
            setTextColor(ContextCompat.getColor(context, R.color.mk_text))
            setHintTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
            inputType = if (isPassword) {
                InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_PASSWORD
            } else {
                InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS
            }
        }

        val idEt = styledInput("Username or email")
        val passEt = styledInput("Enter your password", isPassword = true)
        var showPw = false
        val togglePw = TextView(this).apply {
            text = "Show password"
            textSize = 12.5f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            setPadding(0, dp(8), 0, dp(4))
            setOnClickListener {
                showPw = !showPw
                passEt.inputType = if (showPw) {
                    InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_VISIBLE_PASSWORD
                } else {
                    InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_PASSWORD
                }
                passEt.setSelection(passEt.text.length)
                text = if (showPw) "Hide password" else "Show password"
            }
        }

        content.addView(fieldLabel("Username or Email"))
        content.addView(idEt)
        content.addView(fieldLabel("Password"))
        content.addView(passEt)
        content.addView(togglePw)

        scroll.addView(content)
        root.addView(scroll)

        val bottomBar = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setBackgroundColor(ContextCompat.getColor(context, R.color.mk_bg))
            setPadding(dp(24), dp(10), dp(24), dp(16))
        }
        val signInBtn = Button(this).apply {
            text = "Sign In"
            isAllCaps = false
            textSize = 16f
            setTypeface(null, Typeface.BOLD)
            setTextColor(Color.WHITE)
            setBackgroundResource(R.drawable.bg_button_primary)
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, dp(52))
            setOnClickListener {
                val ident = idEt.text.toString().trim()
                val pass = passEt.text.toString()
                if (ident.isEmpty() || pass.isEmpty()) {
                    Toast.makeText(context, "Please enter your username/email and password.", Toast.LENGTH_SHORT).show()
                    return@setOnClickListener
                }
                isEnabled = false
                text = "Signing in..."
                Thread {
                    val res = api.login(ident, pass)
                    runOnUiThread {
                        if (res.isSuccess) {
                            api.onboardingDone = true
                            val acctEmail = api.currentAccountEmail ?: "local"
                            if (db.getPatients(acctEmail).isEmpty()) {
                                db.addPatient(api.userName, "Self", "", acctEmail)
                            }
                            Toast.makeText(context, res.getOrNull() ?: "Signed in!", Toast.LENGTH_SHORT).show()
                            val intent = Intent(context, MainActivity::class.java)
                            intent.flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
                            startActivity(intent)
                        } else {
                            isEnabled = true
                            text = "Sign In"
                            Toast.makeText(
                                context,
                                res.exceptionOrNull()?.message ?: "Sign in failed.",
                                Toast.LENGTH_LONG
                            ).show()
                        }
                    }
                }.start()
            }
        }
        bottomBar.addView(signInBtn)
        root.addView(bottomBar)

        setContentView(root)
        InsetsHelper.applySafePadding(rootView = root, topTarget = topBar, bottomTarget = bottomBar)
    }
}
