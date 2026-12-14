package com.medikin.app.ui

import android.content.Intent
import android.graphics.Color
import android.graphics.Typeface
import android.os.Bundle
import android.view.Gravity
import android.view.View
import android.widget.Button
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import com.medikin.app.R
import com.medikin.app.data.local.MediKinDatabaseHelper
import com.medikin.app.data.remote.ApiClient

/**
 * MediKin First-Launch Welcome / Introductory Screen.
 * Introduces MediKin's purpose and benefits before starting onboarding or signing in.
 * Returning users bypass this screen automatically and go straight to MainActivity.
 */
class WelcomeActivity : AppCompatActivity() {

    private fun dp(v: Int): Int = (v * resources.displayMetrics.density).toInt()

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        InsetsHelper.setupEdgeToEdge(this)

        val api = ApiClient(this)
        val db = MediKinDatabaseHelper(this)

        // Returning authenticated users go directly to Dashboard — never repeat welcome/onboarding
        if (api.isSignedIn() && api.onboardingDone) {
            startActivity(Intent(this, MainActivity::class.java))
            finish()
            return
        }

        val root = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setBackgroundColor(ContextCompat.getColor(context, R.color.mk_bg))
        }

        val scroll = ScrollView(this).apply {
            isFillViewport = true
            layoutParams = LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT, 0, 1f
            )
        }

        val content = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            gravity = Gravity.CENTER_HORIZONTAL
            setPadding(dp(24), dp(22), dp(24), dp(16))
        }

        // Brand Logo + Name + Tagline
        content.addView(ImageView(this).apply {
            setImageResource(R.drawable.ic_medikin_logo)
            layoutParams = LinearLayout.LayoutParams(dp(58), dp(58))
        })
        content.addView(TextView(this).apply {
            text = "MediKin"
            textSize = 24f
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_text))
            setPadding(0, dp(8), 0, dp(2))
        })
        content.addView(TextView(this).apply {
            text = "Your medications, organized. Your loved ones, cared for."
            textSize = 13f
            gravity = Gravity.CENTER
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            setTypeface(null, Typeface.BOLD)
            setPadding(0, 0, 0, dp(18))
        })

        // Healthcare Vector Illustration
        content.addView(ImageView(this).apply {
            setImageResource(R.drawable.ic_welcome_hero)
            adjustViewBounds = true
            val lp = LinearLayout.LayoutParams(dp(220), dp(148))
            lp.bottomMargin = dp(18)
            layoutParams = lp
        })

        // Main Heading & Description
        content.addView(TextView(this).apply {
            text = "Care made simpler, every day."
            textSize = 24f
            gravity = Gravity.CENTER
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_text))
            setPadding(0, 0, 0, dp(8))
        })
        content.addView(TextView(this).apply {
            text = "MediKin helps you organize medications, manage schedules, receive reminders, and care for the people who matter—all in one easy-to-use application."
            textSize = 14f
            gravity = Gravity.CENTER
            setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
            setPadding(0, 0, 0, dp(20))
        })

        // 3 Benefit Highlights Card
        val benefitsCard = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setBackgroundResource(R.drawable.bg_card)
            setPadding(dp(16), dp(14), dp(16), dp(14))
            layoutParams = LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT,
                LinearLayout.LayoutParams.WRAP_CONTENT
            )
        }
        val highlights = listOf(
            Triple(R.drawable.ic_pill, "Stay Organized", "Keep medications and schedules in one place."),
            Triple(R.drawable.ic_bell, "Never Miss a Reminder", "Stay updated with helpful medication reminders."),
            Triple(R.drawable.ic_care_heart, "Care for Loved Ones", "Manage your own medications or help someone you care about.")
        )
        highlights.forEachIndexed { idx, (iconRes, title, desc) ->
            val row = LinearLayout(this).apply {
                orientation = LinearLayout.HORIZONTAL
                gravity = Gravity.CENTER_VERTICAL
                setPadding(0, dp(6), 0, if (idx < highlights.lastIndex) dp(10) else dp(4))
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
                setColorFilter(ContextCompat.getColor(context, R.color.mk_teal))
                layoutParams = LinearLayout.LayoutParams(dp(20), dp(20))
            })
            val col = LinearLayout(this).apply {
                orientation = LinearLayout.VERTICAL
                layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)
            }
            col.addView(TextView(this).apply {
                text = title
                textSize = 14.5f
                setTypeface(null, Typeface.BOLD)
                setTextColor(ContextCompat.getColor(context, R.color.mk_text))
            })
            col.addView(TextView(this).apply {
                text = desc
                textSize = 12.5f
                setTextColor(ContextCompat.getColor(context, R.color.mk_text_secondary))
            })
            row.addView(iconBox)
            row.addView(col)
            benefitsCard.addView(row)
        }
        content.addView(benefitsCard)
        scroll.addView(content)
        root.addView(scroll)

        // Pinned Safe-Area Bottom Action Bar (Always above Android system navigation!)
        val bottomBar = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            gravity = Gravity.CENTER_HORIZONTAL
            setBackgroundColor(ContextCompat.getColor(context, R.color.mk_bg))
            setPadding(dp(24), dp(12), dp(24), dp(16))
        }
        val getStartedBtn = Button(this).apply {
            text = "Get Started"
            isAllCaps = false
            textSize = 16f
            setTypeface(null, Typeface.BOLD)
            setTextColor(Color.WHITE)
            setBackgroundResource(R.drawable.bg_button_primary)
            layoutParams = LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, dp(52))
            setOnClickListener {
                startActivity(Intent(context, OnboardingActivity::class.java))
            }
        }
        val signInLink = TextView(this).apply {
            text = "Already have an account? Sign In"
            textSize = 14f
            gravity = Gravity.CENTER
            setTypeface(null, Typeface.BOLD)
            setTextColor(ContextCompat.getColor(context, R.color.mk_teal))
            setPadding(dp(12), dp(14), dp(12), dp(6))
            setOnClickListener {
                startActivity(Intent(context, LoginActivity::class.java))
            }
        }
        bottomBar.addView(getStartedBtn)
        bottomBar.addView(signInLink)
        root.addView(bottomBar)

        setContentView(root)
        InsetsHelper.applySafePadding(rootView = root, topTarget = content, bottomTarget = bottomBar)
    }
}
