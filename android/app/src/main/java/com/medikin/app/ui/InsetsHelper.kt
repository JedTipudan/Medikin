package com.medikin.app.ui

import android.app.Activity
import android.view.View
import androidx.core.view.ViewCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.view.WindowInsetsControllerCompat

/**
 * Universal Android Safe-Area & Edge-to-Edge WindowInsets Helper.
 * Guarantees that top headers, scrollable content, bottom navigation bars,
 * and pinned Continue/Submit buttons NEVER overlap Android's status bar,
 * display cutout/notch, 3-button navigation bar, gesture navigation bar, or soft keyboard (IME).
 */
object InsetsHelper {

    fun setupEdgeToEdge(activity: Activity) {
        WindowCompat.setDecorFitsSystemWindows(activity.window, false)
        val controller = WindowInsetsControllerCompat(activity.window, activity.window.decorView)
        controller.isAppearanceLightStatusBars = true
        controller.isAppearanceLightNavigationBars = true
    }

    /**
     * Applies top (status bar + cutout) and bottom (navigation bar + IME keyboard) insets
     * on top of each target view's original padding.
     */
    fun applySafePadding(
        rootView: View,
        topTarget: View = rootView,
        bottomTarget: View = rootView,
        includeIme: Boolean = true
    ) {
        val origTop = topTarget.paddingTop
        val origBottom = bottomTarget.paddingBottom
        val origLeft = rootView.paddingLeft
        val origRight = rootView.paddingRight

        ViewCompat.setOnApplyWindowInsetsListener(rootView) { _, insets ->
            val types = WindowInsetsCompat.Type.systemBars() or WindowInsetsCompat.Type.displayCutout()
            val sysBars = insets.getInsets(types)
            val imeInsets = if (includeIme) insets.getInsets(WindowInsetsCompat.Type.ime()) else sysBars
            val bottomInset = maxOf(sysBars.bottom, imeInsets.bottom)

            if (topTarget === bottomTarget && topTarget === rootView) {
                rootView.setPadding(
                    origLeft + sysBars.left,
                    origTop + sysBars.top,
                    origRight + sysBars.right,
                    origBottom + bottomInset
                )
            } else {
                rootView.setPadding(
                    origLeft + sysBars.left,
                    rootView.paddingTop,
                    origRight + sysBars.right,
                    rootView.paddingBottom
                )
                topTarget.setPadding(
                    topTarget.paddingLeft,
                    origTop + sysBars.top,
                    topTarget.paddingRight,
                    topTarget.paddingBottom
                )
                bottomTarget.setPadding(
                    bottomTarget.paddingLeft,
                    bottomTarget.paddingTop,
                    bottomTarget.paddingRight,
                    origBottom + bottomInset
                )
            }
            insets
        }
        ViewCompat.requestApplyInsets(rootView)
    }
}
