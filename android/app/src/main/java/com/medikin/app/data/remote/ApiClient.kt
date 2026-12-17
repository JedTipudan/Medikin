package com.medikin.app.data.remote

import android.content.Context
import com.medikin.app.BuildConfig
import com.medikin.app.data.local.MediKinDatabaseHelper
import org.json.JSONArray
import org.json.JSONObject
import java.io.BufferedReader
import java.io.InputStreamReader
import java.io.OutputStreamWriter
import java.net.HttpURLConnection
import java.net.URL

/**
 * Native Android PHP REST API Client.
 * Connects automatically to BuildConfig.DEFAULT_API_BASE_URL (hidden from normal user UI).
 * Supports real registration, login, online/offline reachability checks, automatic sync,
 * and secure online/offline logout with deferred token revocation.
 */
class ApiClient(context: Context) {

    private val prefs = context.getSharedPreferences("medikin_prefs", Context.MODE_PRIVATE)

    // Fixed build-time backend endpoint (never exposed as an editable field to normal users)
    val baseUrl: String
        get() = BuildConfig.DEFAULT_API_BASE_URL.trimEnd('/')

    var authToken: String?
        get() = prefs.getString("api_bearer_token", null)
        set(value) = prefs.edit().putString("api_bearer_token", value).apply()

    var currentAccountEmail: String?
        get() = prefs.getString("account_email", null)
        set(value) = prefs.edit().putString("account_email", value?.lowercase()).apply()

    var userName: String
        get() = prefs.getString("user_name", "MediKin User") ?: "MediKin User"
        set(value) = prefs.edit().putString("user_name", value).apply()

    var onboardingDone: Boolean
        get() = prefs.getBoolean("onboarding_done", false)
        set(value) = prefs.edit().putBoolean("onboarding_done", value).apply()

    var trackingMode: String
        get() = prefs.getString("tracking_mode", "both") ?: "both"
        set(value) = prefs.edit().putString("tracking_mode", value).apply()

    var remindersEnabled: Boolean
        get() = prefs.getBoolean("reminders_enabled", true)
        set(value) = prefs.edit().putBoolean("reminders_enabled", value).apply()

    var snoozeMinutes: Int
        get() = prefs.getInt("snooze_minutes", 5)
        set(value) = prefs.edit().putInt("snooze_minutes", value).apply()

    var alarmVibration: Boolean
        get() = prefs.getBoolean("alarm_vibration", true)
        set(value) = prefs.edit().putBoolean("alarm_vibration", value).apply()

    var lockscreenPrivacy: Boolean
        get() = prefs.getBoolean("lockscreen_privacy", false)
        set(value) = prefs.edit().putBoolean("lockscreen_privacy", value).apply()

    // Permanent custom alarm sound (saved to both account-scoped & device-global keys synchronously
    // so going offline/online, syncing, or restarting never resets the user's chosen sound)
    private fun userKey(base: String): String = "${base}_${(currentAccountEmail ?: "local").lowercase()}"

    var alarmSoundUri: String?
        get() = prefs.getString(userKey("alarm_sound_uri"), null)
            ?: prefs.getString("alarm_sound_uri_global", null)
        set(value) {
            prefs.edit()
                .putString(userKey("alarm_sound_uri"), value)
                .putString("alarm_sound_uri_global", value)
                .commit()
        }

    var alarmSoundOriginalUri: String?
        get() = prefs.getString(userKey("alarm_sound_original_uri"), null)
            ?: prefs.getString("alarm_sound_original_uri_global", null)
        set(value) {
            prefs.edit()
                .putString(userKey("alarm_sound_original_uri"), value)
                .putString("alarm_sound_original_uri_global", value)
                .commit()
        }

    var alarmSoundTitle: String
        get() = prefs.getString(userKey("alarm_sound_title"), null)
            ?: prefs.getString("alarm_sound_title_global", null)
            ?: "Default Alarm Sound"
        set(value) {
            prefs.edit()
                .putString(userKey("alarm_sound_title"), value)
                .putString("alarm_sound_title_global", value)
                .commit()
        }

    var notifPermissionAsked: Boolean
        get() = prefs.getBoolean("notif_permission_asked", false)
        set(value) = prefs.edit().putBoolean("notif_permission_asked", value).apply()

    private var pendingRevokeToken: String?
        get() = prefs.getString("pending_revoke_token", null)
        set(value) = prefs.edit().putString("pending_revoke_token", value).apply()

    fun isSignedIn(): Boolean = !authToken.isNullOrBlank() && !currentAccountEmail.isNullOrBlank()

    fun isServerReachable(): Boolean {
        return try {
            val conn = (URL("$baseUrl/health").openConnection() as HttpURLConnection).apply {
                requestMethod = "GET"
                connectTimeout = 4000
                readTimeout = 4000
            }
            val ok = conn.responseCode in 200..299
            conn.disconnect()
            if (ok) flushPendingTokenRevocation()
            ok
        } catch (_: Exception) {
            false
        }
    }

    fun register(
        fullName: String,
        username: String,
        email: String,
        password: String,
        passwordConfirm: String,
        trackingMode: String,
        dob: String,
        emergencyContact: String,
        careRecipientName: String = "",
        careRecipientRel: String = ""
    ): Result<String> {
        return try {
            val payload = JSONObject().apply {
                put("full_name", fullName)
                put("username", username)
                put("email", email)
                put("password", password)
                put("password_confirmation", passwordConfirm)
                put("tracking_mode", trackingMode)
                if (dob.isNotBlank()) put("date_of_birth", dob)
                if (emergencyContact.isNotBlank()) put("emergency_contact", emergencyContact)
                if (careRecipientName.isNotBlank()) put("care_recipient_name", careRecipientName)
                if (careRecipientRel.isNotBlank()) put("care_recipient_relationship", careRecipientRel)
                put("platform", "android")
                put("issue_token", true)
                put("device_name", android.os.Build.MODEL ?: "Android Device")
            }
            val resp = postJson("/auth/register", payload, includeAuth = false)
            if (!resp.optBoolean("success", false)) {
                return Result.failure(Exception(resp.optString("message", "Registration failed.")))
            }
            val data = resp.getJSONObject("data")
            val user = data.getJSONObject("user")
            authToken = data.getString("token")
            currentAccountEmail = user.optString("email", email).lowercase()
            userName = user.optString("full_name", fullName)
            this.trackingMode = user.optString("tracking_mode", trackingMode)
            Result.success("Account created successfully.")
        } catch (e: Exception) {
            Result.failure(e)
        }
    }

    fun login(identifier: String, password: String): Result<String> {
        return try {
            val payload = JSONObject().apply {
                put("email", identifier)
                put("username", identifier)
                put("password", password)
                put("platform", "android")
                put("issue_token", true)
                put("device_name", android.os.Build.MODEL ?: "Android Device")
            }
            val resp = postJson("/auth/login", payload, includeAuth = false)
            if (!resp.optBoolean("success", false)) {
                return Result.failure(Exception(resp.optString("message", "Sign in failed.")))
            }
            val data = resp.getJSONObject("data")
            val user = data.getJSONObject("user")
            authToken = data.getString("token")
            currentAccountEmail = user.optString("email", identifier).lowercase()
            userName = user.optString("full_name", userName)
            trackingMode = user.optString("tracking_mode", "both")
            flushPendingTokenRevocation()
            Result.success("Signed in as $userName")
        } catch (e: Exception) {
            Result.failure(e)
        }
    }

    /**
     * Secure online & offline Sign Out.
     * Clears local authenticated session immediately without deleting unsynced user-scoped SQLite records.
     * If offline, queues the Bearer token for revocation as soon as the server is reachable.
     */
    fun logout() {
        val tokenToRevoke = authToken
        authToken = null
        currentAccountEmail = null
        onboardingDone = false

        if (!tokenToRevoke.isNullOrBlank()) {
            try {
                postJson("/auth/logout", JSONObject(), includeAuth = false, explicitToken = tokenToRevoke)
            } catch (_: Exception) {
                pendingRevokeToken = tokenToRevoke
            }
        }
    }

    private fun flushPendingTokenRevocation() {
        val stale = pendingRevokeToken ?: return
        try {
            postJson("/auth/logout", JSONObject(), includeAuth = false, explicitToken = stale)
            pendingRevokeToken = null
        } catch (_: Exception) {
        }
    }

    fun syncPendingOperations(db: MediKinDatabaseHelper): Result<Int> {
        val token = authToken
        val email = currentAccountEmail
        if (token.isNullOrBlank() || email.isNullOrBlank()) {
            return Result.failure(Exception("Not signed in"))
        }
        val ops = db.getPendingSyncOps(email)
        if (ops.isEmpty()) return Result.success(0)

        return try {
            val arr = JSONArray()
            for (op in ops) {
                arr.put(JSONObject().apply {
                    put("operation_id", op.operationId)
                    put("entity", op.entity)
                    put("action", op.action)
                    put("payload", JSONObject(op.payloadJson))
                })
            }
            val resp = postJson("/sync", JSONObject().put("operations", arr), includeAuth = true)
            if (!resp.optBoolean("success", false)) {
                return Result.failure(Exception(resp.optString("message", "Sync failed")))
            }
            val results = resp.getJSONObject("data").optJSONArray("results") ?: JSONArray()
            var count = 0
            for (i in 0 until results.length()) {
                val r = results.getJSONObject(i)
                val st = r.optString("status")
                if (st == "synced" || st == "duplicate_skipped") {
                    db.markOperationSynced(r.getString("operation_id"))
                    count++
                }
            }
            Result.success(count)
        } catch (e: Exception) {
            Result.failure(e)
        }
    }

    /**
     * Pulls server patients, medications, and schedules created on Web into local SQLite
     * so Mobile and Web stay accurate and identical for the same account.
     */
    fun pullServerData(db: MediKinDatabaseHelper): Int {
        val token = authToken
        val email = currentAccountEmail
        if (token.isNullOrBlank() || email.isNullOrBlank()) return 0
        return try {
            var addedCount = 0
            val patResp = getJson("/patients")
            val serverPatientIdToLocal = mutableMapOf<Int, Long>()
            if (patResp.optBoolean("success", false)) {
                val arr = patResp.optJSONArray("data") ?: JSONArray()
                for (i in 0 until arr.length()) {
                    val p = arr.getJSONObject(i)
                    val localPid = db.upsertPatientFromServer(
                        fullName = p.optString("full_name", userName),
                        relationship = p.optString("relationship", "Self"),
                        notes = p.optString("notes", ""),
                        accountEmail = email
                    )
                    serverPatientIdToLocal[p.optInt("id")] = localPid
                }
            }

            // Map server medication_id -> first scheduled time
            val schedTimeByMedId = mutableMapOf<Int, String>()
            val schedResp = getJson("/schedules")
            if (schedResp.optBoolean("success", false)) {
                val arr = schedResp.optJSONArray("data") ?: JSONArray()
                for (i in 0 until arr.length()) {
                    val s = arr.getJSONObject(i)
                    val mid = s.optInt("medication_id")
                    val times = s.optJSONArray("scheduled_times")
                    if (times != null && times.length() > 0 && !schedTimeByMedId.containsKey(mid)) {
                        val list = mutableListOf<String>()
                        for (ti in 0 until times.length()) {
                            val t = times.optString(ti, "").take(5).trim()
                            if (t.contains(":")) list.add(t)
                        }
                        if (list.isNotEmpty()) schedTimeByMedId[mid] = list.joinToString(",")
                    }
                }
            }

            val medResp = getJson("/medications")
            if (medResp.optBoolean("success", false)) {
                val arr = medResp.optJSONArray("data") ?: JSONArray()
                val pendingDeletes = db.getPendingDeletedMedicationNames(email)
                val serverActiveNames = mutableSetOf<String>()
                for (i in 0 until arr.length()) {
                    val m = arr.getJSONObject(i)
                    val st = m.optString("status", "active")
                    if (st == "archived") continue
                    val medName = m.optString("name", "").trim()
                    if (medName.isEmpty()) continue
                    if (pendingDeletes.contains(medName.lowercase())) continue
                    serverActiveNames.add(medName.lowercase())
                    val sPid = m.optInt("patient_id")
                    val localPid = serverPatientIdToLocal[sPid]
                        ?: db.upsertPatientFromServer(m.optString("patient_name", userName), "Self", "", email)
                    val sMid = m.optInt("id")
                    val inserted = db.upsertMedicationFromServer(
                        patientId = localPid,
                        name = medName,
                        strength = m.optString("strength", ""),
                        dosage = m.optDouble("prescribed_dosage", 1.0),
                        unit = m.optString("unit", "tablet"),
                        scheduleTime = schedTimeByMedId[sMid] ?: "",
                        stockQty = 30.0,
                        reminderMode = m.optString("reminder_mode", "normal"),
                        status = st,
                        accountEmail = email
                    )
                    if (inserted) addedCount++
                }
                val pruned = db.pruneDeletedMedicationsFromServer(serverActiveNames, email)
                addedCount += pruned.size
            }
            addedCount
        } catch (_: Exception) {
            0
        }
    }

    data class ActiveAnnouncement(
        val id: Int,
        val title: String,
        val body: String,
        val publishedAt: String
    )

    data class AnnouncementsPayload(
        val maintenanceMode: Boolean,
        val maintenanceMessage: String,
        val announcements: List<ActiveAnnouncement>
    )

    fun isAnnouncementDismissed(id: Int): Boolean {
        val raw = prefs.getStringSet("dismissed_announcements", emptySet()) ?: emptySet()
        return raw.contains(id.toString())
    }

    fun dismissAnnouncement(id: Int) {
        val current = (prefs.getStringSet("dismissed_announcements", emptySet()) ?: emptySet()).toMutableSet()
        current.add(id.toString())
        prefs.edit().putStringSet("dismissed_announcements", current).apply()
    }

    fun getCachedAnnouncements(): AnnouncementsPayload {
        val raw = prefs.getString("cached_announcements_json", null)
            ?: return AnnouncementsPayload(false, "", emptyList())
        return parseAnnouncementsPayload(raw)
    }

    fun fetchActiveAnnouncements(): AnnouncementsPayload {
        return try {
            val resp = getJson("/announcements/active")
            if (resp.optBoolean("success", false)) {
                val dataStr = resp.getJSONObject("data").toString()
                prefs.edit().putString("cached_announcements_json", dataStr).apply()
                parseAnnouncementsPayload(dataStr)
            } else {
                getCachedAnnouncements()
            }
        } catch (_: Exception) {
            getCachedAnnouncements()
        }
    }

    private fun parseAnnouncementsPayload(jsonStr: String): AnnouncementsPayload {
        return try {
            val d = JSONObject(jsonStr)
            val maint = d.optBoolean("maintenance_mode", false)
            val maintMsg = d.optString("maintenance_message", "")
            val arr = d.optJSONArray("announcements") ?: JSONArray()
            val list = mutableListOf<ActiveAnnouncement>()
            for (i in 0 until arr.length()) {
                val o = arr.getJSONObject(i)
                list.add(
                    ActiveAnnouncement(
                        id = o.optInt("id"),
                        title = o.optString("title", "Announcement"),
                        body = o.optString("body", ""),
                        publishedAt = o.optString("published_at", o.optString("created_at", ""))
                    )
                )
            }
            AnnouncementsPayload(maint, maintMsg, list)
        } catch (_: Exception) {
            AnnouncementsPayload(false, "", emptyList())
        }
    }

    private fun getJson(endpoint: String): JSONObject {
        val url = URL(baseUrl + endpoint)
        val conn = (url.openConnection() as HttpURLConnection).apply {
            requestMethod = "GET"
            connectTimeout = 6000
            readTimeout = 6000
            setRequestProperty("Accept", "application/json")
            setRequestProperty("X-MediKin-Platform", "android")
            val tok = authToken
            if (!tok.isNullOrBlank()) {
                setRequestProperty("Authorization", "Bearer $tok")
            }
        }
        val stream = if (conn.responseCode in 200..299) conn.inputStream else conn.errorStream
        val text = BufferedReader(InputStreamReader(stream ?: conn.inputStream)).use { it.readText() }
        conn.disconnect()
        return JSONObject(text)
    }

    private fun postJson(
        endpoint: String,
        body: JSONObject,
        includeAuth: Boolean,
        explicitToken: String? = null
    ): JSONObject {
        val url = URL(baseUrl + endpoint)
        val conn = (url.openConnection() as HttpURLConnection).apply {
            requestMethod = "POST"
            connectTimeout = 8000
            readTimeout = 8000
            doOutput = true
            setRequestProperty("Content-Type", "application/json; charset=utf-8")
            setRequestProperty("Accept", "application/json")
            setRequestProperty("X-MediKin-Platform", "android")
            val tok = explicitToken ?: if (includeAuth) authToken else null
            if (!tok.isNullOrBlank()) {
                setRequestProperty("Authorization", "Bearer $tok")
            }
        }
        OutputStreamWriter(conn.outputStream, Charsets.UTF_8).use { it.write(body.toString()) }
        val stream = if (conn.responseCode in 200..299) conn.inputStream else conn.errorStream
        val text = BufferedReader(InputStreamReader(stream ?: conn.inputStream)).use { it.readText() }
        conn.disconnect()
        return JSONObject(text)
    }
}
