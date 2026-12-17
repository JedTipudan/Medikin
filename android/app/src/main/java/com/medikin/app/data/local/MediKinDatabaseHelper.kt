package com.medikin.app.data.local

import android.content.ContentValues
import android.content.Context
import android.database.sqlite.SQLiteDatabase
import android.database.sqlite.SQLiteOpenHelper
import com.medikin.app.model.Medication
import com.medikin.app.model.MedicationActivityRecord
import com.medikin.app.model.Patient
import com.medikin.app.model.PendingSyncOp
import org.json.JSONObject
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.TimeZone
import java.util.UUID

/**
 * MediKin Native SQLite Database Helper (v2).
 * Account-scoped (account_email) so signing out preserves unsynced offline records
 * for the original account while isolating them from any next account that signs in.
 * Supports per-medication reminder_mode ('normal' | 'persistent_alarm').
 */
class MediKinDatabaseHelper(context: Context) :
    SQLiteOpenHelper(context, DB_NAME, null, DB_VERSION) {

    companion object {
        private const val DB_NAME = "medikin_local.db"
        private const val DB_VERSION = 2
    }

    override fun onCreate(db: SQLiteDatabase) {
        db.execSQL("""
            CREATE TABLE patients (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                account_email TEXT NOT NULL DEFAULT 'local',
                full_name TEXT NOT NULL,
                relationship TEXT NOT NULL DEFAULT 'Self',
                notes TEXT DEFAULT '',
                created_at TEXT NOT NULL
            )
        """.trimIndent())

        db.execSQL("""
            CREATE TABLE medications (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                account_email TEXT NOT NULL DEFAULT 'local',
                patient_id INTEGER NOT NULL,
                name TEXT NOT NULL,
                strength TEXT DEFAULT '',
                dosage REAL NOT NULL DEFAULT 1.0,
                unit TEXT NOT NULL DEFAULT 'tablet',
                schedule_time TEXT NOT NULL DEFAULT '08:00',
                stock_quantity REAL NOT NULL DEFAULT 30.0,
                low_stock_threshold REAL NOT NULL DEFAULT 10.0,
                status TEXT NOT NULL DEFAULT 'active',
                reminder_mode TEXT NOT NULL DEFAULT 'normal',
                created_at TEXT NOT NULL,
                FOREIGN KEY(patient_id) REFERENCES patients(id) ON DELETE CASCADE
            )
        """.trimIndent())

        db.execSQL("""
            CREATE TABLE medication_activities (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                account_email TEXT NOT NULL DEFAULT 'local',
                operation_id TEXT UNIQUE NOT NULL,
                medication_id INTEGER NOT NULL,
                patient_id INTEGER NOT NULL,
                status TEXT NOT NULL,
                scheduled_date TEXT NOT NULL,
                scheduled_time TEXT NOT NULL,
                actual_at TEXT NOT NULL,
                recorded_by TEXT NOT NULL,
                notes TEXT DEFAULT '',
                synced INTEGER NOT NULL DEFAULT 0,
                FOREIGN KEY(medication_id) REFERENCES medications(id) ON DELETE CASCADE
            )
        """.trimIndent())

        db.execSQL("""
            CREATE TABLE pending_sync_ops (
                operation_id TEXT PRIMARY KEY,
                account_email TEXT NOT NULL DEFAULT 'local',
                entity TEXT NOT NULL,
                action TEXT NOT NULL,
                payload_json TEXT NOT NULL,
                retry_count INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL
            )
        """.trimIndent())
    }

    override fun onUpgrade(db: SQLiteDatabase, oldVersion: Int, newVersion: Int) {
        if (oldVersion < 2) {
            try { db.execSQL("ALTER TABLE patients ADD COLUMN account_email TEXT NOT NULL DEFAULT 'local'") } catch (_: Exception) {}
            try { db.execSQL("ALTER TABLE medications ADD COLUMN account_email TEXT NOT NULL DEFAULT 'local'") } catch (_: Exception) {}
            try { db.execSQL("ALTER TABLE medications ADD COLUMN reminder_mode TEXT NOT NULL DEFAULT 'normal'") } catch (_: Exception) {}
            try { db.execSQL("ALTER TABLE medication_activities ADD COLUMN account_email TEXT NOT NULL DEFAULT 'local'") } catch (_: Exception) {}
            try { db.execSQL("ALTER TABLE pending_sync_ops ADD COLUMN account_email TEXT NOT NULL DEFAULT 'local'") } catch (_: Exception) {}
            try { db.execSQL("ALTER TABLE pending_sync_ops ADD COLUMN retry_count INTEGER NOT NULL DEFAULT 0") } catch (_: Exception) {}
        }
    }

    private val phTz: TimeZone = TimeZone.getTimeZone("Asia/Manila")
    private fun nowIso(): String = SimpleDateFormat("yyyy-MM-dd HH:mm:ss", Locale.US).apply { timeZone = phTz }.format(Date())
    fun todayIso(): String = SimpleDateFormat("yyyy-MM-dd", Locale.US).apply { timeZone = phTz }.format(Date())

    fun addPatient(fullName: String, relationship: String, notes: String = "", accountEmail: String = "local"): Long {
        val db = writableDatabase
        val cv = ContentValues().apply {
            put("account_email", accountEmail.lowercase())
            put("full_name", fullName.trim())
            put("relationship", relationship.ifBlank { "Self" })
            put("notes", notes)
            put("created_at", nowIso())
        }
        val id = db.insert("patients", null, cv)

        val payload = JSONObject().apply {
            put("full_name", fullName.trim())
            put("relationship", relationship.ifBlank { "Self" })
            put("notes", notes)
        }
        enqueueSyncOp(db, accountEmail, "patient", "create", payload)
        return id
    }

    fun getPatients(accountEmail: String = "local"): List<Patient> {
        val list = mutableListOf<Patient>()
        readableDatabase.rawQuery(
            "SELECT id, full_name, relationship, notes FROM patients WHERE account_email = ? ORDER BY id ASC",
            arrayOf(accountEmail.lowercase())
        ).use { c ->
            while (c.moveToNext()) {
                list.add(Patient(c.getLong(0), c.getString(1), c.getString(2), c.getString(3) ?: ""))
            }
        }
        return list
    }

    fun addMedication(
        patientId: Long,
        name: String,
        strength: String,
        dosage: Double,
        unit: String,
        scheduleTime: String,
        initialStock: Double,
        reminderMode: String = "normal",
        accountEmail: String = "local",
        repeatPattern: String = "once_daily",
        selectedWeekdays: List<Int> = emptyList()
    ): Long {
        val db = writableDatabase
        val safeMode = if (reminderMode == "persistent_alarm") "persistent_alarm" else "normal"
        val cv = ContentValues().apply {
            put("account_email", accountEmail.lowercase())
            put("patient_id", patientId)
            put("name", name.trim())
            put("strength", strength.trim())
            put("dosage", dosage)
            put("unit", unit.ifBlank { "tablet" })
            put("schedule_time", scheduleTime.ifBlank { "08:00" })
            put("stock_quantity", initialStock)
            put("low_stock_threshold", 10.0)
            put("status", "active")
            put("reminder_mode", safeMode)
            put("created_at", nowIso())
        }
        val id = db.insert("medications", null, cv)

        val safeTime = scheduleTime.ifBlank { "08:00" }
        var patientName = ""
        db.rawQuery("SELECT full_name FROM patients WHERE id = ? LIMIT 1", arrayOf(patientId.toString())).use { c ->
            if (c.moveToFirst()) patientName = c.getString(0) ?: ""
        }
        val payload = JSONObject().apply {
            put("patient_id", patientId)
            put("patient_name", patientName)
            put("name", name.trim())
            put("strength", strength.trim())
            put("prescribed_dosage", dosage)
            put("unit", unit.ifBlank { "tablet" })
            put("schedule_time", safeTime)
            put("repeat_pattern", repeatPattern)
            if (repeatPattern == "weekdays" && selectedWeekdays.isNotEmpty()) {
                val arr = org.json.JSONArray()
                selectedWeekdays.forEach { arr.put(it) }
                put("selected_weekdays", arr)
            }
            put("initial_quantity", initialStock)
            put("reminder_mode", safeMode)
        }
        enqueueSyncOp(db, accountEmail, "medication", "create", payload)
        return id
    }

    fun upsertPatientFromServer(fullName: String, relationship: String, notes: String, accountEmail: String): Long {
        val email = accountEmail.lowercase()
        val db = writableDatabase
        db.rawQuery(
            "SELECT id FROM patients WHERE account_email = ? AND LOWER(full_name) = LOWER(?) LIMIT 1",
            arrayOf(email, fullName.trim())
        ).use { c ->
            if (c.moveToFirst()) return c.getLong(0)
        }
        val cv = ContentValues().apply {
            put("account_email", email)
            put("full_name", fullName.trim())
            put("relationship", relationship.ifBlank { "Self" })
            put("notes", notes)
            put("created_at", nowIso())
        }
        return db.insert("patients", null, cv)
    }

    fun upsertMedicationFromServer(
        patientId: Long,
        name: String,
        strength: String,
        dosage: Double,
        unit: String,
        scheduleTime: String,
        stockQty: Double,
        reminderMode: String,
        status: String,
        accountEmail: String
    ): Boolean {
        val email = accountEmail.lowercase()
        val db = writableDatabase
        val safeTime = scheduleTime.ifBlank { "08:00" }
        val safeMode = if (reminderMode == "persistent_alarm") "persistent_alarm" else "normal"
        db.rawQuery(
            "SELECT id FROM medications WHERE account_email = ? AND patient_id = ? AND LOWER(name) = LOWER(?) LIMIT 1",
            arrayOf(email, patientId.toString(), name.trim())
        ).use { c ->
            if (c.moveToFirst()) {
                val existingId = c.getLong(0)
                val upd = ContentValues().apply {
                    put("strength", strength.trim())
                    put("dosage", dosage)
                    put("unit", unit.ifBlank { "tablet" })
                    if (scheduleTime.isNotBlank()) put("schedule_time", safeTime)
                    put("reminder_mode", safeMode)
                    put("status", status.ifBlank { "active" })
                }
                db.update("medications", upd, "id = ?", arrayOf(existingId.toString()))
                return false
            }
        }
        val cv = ContentValues().apply {
            put("account_email", email)
            put("patient_id", patientId)
            put("name", name.trim())
            put("strength", strength.trim())
            put("dosage", dosage)
            put("unit", unit.ifBlank { "tablet" })
            put("schedule_time", safeTime)
            put("stock_quantity", stockQty)
            put("low_stock_threshold", 10.0)
            put("status", status.ifBlank { "active" })
            put("reminder_mode", safeMode)
            put("created_at", nowIso())
        }
        db.insert("medications", null, cv)
        return true
    }

    fun getMedications(patientIdFilter: Long? = null, accountEmail: String = "local"): List<Medication> {
        val list = mutableListOf<Medication>()
        val where = mutableListOf("m.account_email = ?")
        val args = mutableListOf(accountEmail.lowercase())
        if (patientIdFilter != null) {
            where.add("m.patient_id = ?")
            args.add(patientIdFilter.toString())
        }
        val sql = """
            SELECT m.id, m.patient_id, p.full_name, m.name, m.strength, m.dosage, m.unit,
                   m.schedule_time, m.stock_quantity, m.low_stock_threshold, m.status, m.reminder_mode
            FROM medications m
            INNER JOIN patients p ON p.id = m.patient_id
            WHERE ${where.joinToString(" AND ")}
            ORDER BY m.schedule_time ASC, m.name ASC
        """.trimIndent()
        readableDatabase.rawQuery(sql, args.toTypedArray()).use { c ->
            while (c.moveToNext()) {
                list.add(
                    Medication(
                        id = c.getLong(0),
                        patientId = c.getLong(1),
                        patientName = c.getString(2),
                        name = c.getString(3),
                        strength = c.getString(4) ?: "",
                        dosage = c.getDouble(5),
                        unit = c.getString(6),
                        scheduleTime = c.getString(7),
                        stockQuantity = c.getDouble(8),
                        lowStockThreshold = c.getDouble(9),
                        status = c.getString(10),
                        reminderMode = c.getString(11) ?: "normal"
                    )
                )
            }
        }
        return list
    }

    fun deleteMedication(medId: Long, accountEmail: String = "local") {
        val email = accountEmail.lowercase()
        val db = writableDatabase
        var medName = ""
        var patName = ""
        db.rawQuery(
            "SELECT m.name, p.full_name FROM medications m LEFT JOIN patients p ON p.id = m.patient_id WHERE m.id = ? AND m.account_email = ? LIMIT 1",
            arrayOf(medId.toString(), email)
        ).use { c ->
            if (c.moveToFirst()) {
                medName = c.getString(0) ?: ""
                patName = c.getString(1) ?: ""
            }
        }
        db.delete("medications", "id = ? AND account_email = ?", arrayOf(medId.toString(), email))
        if (medName.isNotBlank()) {
            // If this medication was created offline and never synced yet, cancel its pending create op too
            val targetLower = medName.trim().lowercase()
            val opsToRemove = mutableListOf<String>()
            db.rawQuery(
                "SELECT operation_id, payload_json FROM pending_sync_ops WHERE account_email = ? AND entity = 'medication' AND action = 'create'",
                arrayOf(email)
            ).use { c ->
                while (c.moveToNext()) {
                    val opId = c.getString(0)
                    val pJson = c.getString(1) ?: "{}"
                    val pName = try { JSONObject(pJson).optString("name", "").trim().lowercase() } catch (_: Exception) { "" }
                    if (pName == targetLower) opsToRemove.add(opId)
                }
            }
            for (opId in opsToRemove) {
                db.delete("pending_sync_ops", "operation_id = ?", arrayOf(opId))
            }

            val payload = JSONObject().apply {
                put("medication_id", medId)
                put("medication_name", medName.trim())
                put("patient_name", patName.trim())
            }
            enqueueSyncOp(db, email, "medication", "delete", payload)
        }
    }

    /**
     * Returns lowercase trimmed names of medications currently queued for offline deletion,
     * so pullServerData() never resurrects a medication the user already deleted offline.
     */
    fun getPendingDeletedMedicationNames(accountEmail: String = "local"): Set<String> {
        val email = accountEmail.lowercase()
        val names = mutableSetOf<String>()
        readableDatabase.rawQuery(
            "SELECT payload_json FROM pending_sync_ops WHERE account_email = ? AND entity = 'medication' AND action = 'delete'",
            arrayOf(email)
        ).use { c ->
            while (c.moveToNext()) {
                val pJson = c.getString(0) ?: "{}"
                try {
                    val obj = JSONObject(pJson)
                    val n = obj.optString("medication_name", obj.optString("name", "")).trim().lowercase()
                    if (n.isNotEmpty()) names.add(n)
                } catch (_: Exception) {}
            }
        }
        return names
    }

    /**
     * Removes local SQLite medications that were deleted on Web so Mobile mirrors Web accurately.
     * Skips pruning if there are still unsynced local medication creations waiting to upload.
     */
    fun pruneDeletedMedicationsFromServer(serverMedNamesLower: Set<String>, accountEmail: String): List<Long> {
        val email = accountEmail.lowercase()
        val db = writableDatabase
        var hasPendingLocalCreates = false
        db.rawQuery(
            "SELECT COUNT(*) FROM pending_sync_ops WHERE account_email = ? AND entity = 'medication' AND action = 'create'",
            arrayOf(email)
        ).use { c ->
            if (c.moveToFirst() && c.getInt(0) > 0) hasPendingLocalCreates = true
        }
        if (hasPendingLocalCreates) return emptyList()

        val removedIds = mutableListOf<Long>()
        db.rawQuery(
            "SELECT id, LOWER(TRIM(name)) FROM medications WHERE account_email = ?",
            arrayOf(email)
        ).use { c ->
            while (c.moveToNext()) {
                val id = c.getLong(0)
                val nameLower = c.getString(1) ?: ""
                if (!serverMedNamesLower.contains(nameLower)) {
                    removedIds.add(id)
                }
            }
        }
        for (id in removedIds) {
            db.delete("medications", "id = ? AND account_email = ?", arrayOf(id.toString(), email))
        }
        return removedIds
    }

    fun recordActivity(
        med: Medication,
        status: String,
        scheduledDate: String,
        recordedBy: String,
        notes: String = "",
        accountEmail: String = "local"
    ): Long {
        val db = writableDatabase
        val opId = UUID.randomUUID().toString()
        val actualAt = nowIso()

        db.beginTransaction()
        var insertedId = -1L
        try {
            val cv = ContentValues().apply {
                put("account_email", accountEmail.lowercase())
                put("operation_id", opId)
                put("medication_id", med.id)
                put("patient_id", med.patientId)
                put("status", status)
                put("scheduled_date", scheduledDate)
                put("scheduled_time", med.scheduleTime)
                put("actual_at", actualAt)
                put("recorded_by", recordedBy)
                put("notes", notes)
                put("synced", 0)
            }
            insertedId = db.insert("medication_activities", null, cv)

            if (status == "taken" || status == "given") {
                val newQty = maxOf(0.0, med.stockQuantity - med.dosage)
                val upd = ContentValues().apply { put("stock_quantity", newQty) }
                db.update("medications", upd, "id = ?", arrayOf(med.id.toString()))
            }

            val payload = JSONObject().apply {
                put("medication_id", med.id)
                put("medication_name", med.name)
                put("patient_id", med.patientId)
                put("patient_name", med.patientName)
                put("status", status)
                put("dosage_quantity", if (status == "taken" || status == "given") med.dosage else 0.0)
                put("actual_at", actualAt)
                put("recorded_by", recordedBy)
                put("notes", notes)
            }
            enqueueSyncOp(db, accountEmail, "activity", "create", payload, opId)
            db.setTransactionSuccessful()
        } finally {
            db.endTransaction()
        }
        return insertedId
    }

    fun getActivities(patientIdFilter: Long? = null, dateFilter: String? = null, accountEmail: String = "local"): List<MedicationActivityRecord> {
        val list = mutableListOf<MedicationActivityRecord>()
        val where = mutableListOf("a.account_email = ?")
        val args = mutableListOf(accountEmail.lowercase())
        if (patientIdFilter != null) {
            where.add("a.patient_id = ?")
            args.add(patientIdFilter.toString())
        }
        if (dateFilter != null) {
            where.add("a.scheduled_date = ?")
            args.add(dateFilter)
        }
        val sql = """
            SELECT a.id, a.medication_id, m.name, a.patient_id, p.full_name, a.status,
                   a.scheduled_date, a.scheduled_time, a.actual_at, a.recorded_by, a.notes, a.synced
            FROM medication_activities a
            INNER JOIN medications m ON m.id = a.medication_id
            INNER JOIN patients p ON p.id = a.patient_id
            WHERE ${where.joinToString(" AND ")}
            ORDER BY a.actual_at DESC
            LIMIT 150
        """.trimIndent()
        readableDatabase.rawQuery(sql, args.toTypedArray()).use { c ->
            while (c.moveToNext()) {
                list.add(
                    MedicationActivityRecord(
                        id = c.getLong(0),
                        medicationId = c.getLong(1),
                        medicationName = c.getString(2),
                        patientId = c.getLong(3),
                        patientName = c.getString(4),
                        status = c.getString(5),
                        scheduledDate = c.getString(6),
                        scheduledTime = c.getString(7),
                        actualAt = c.getString(8),
                        recordedBy = c.getString(9),
                        notes = c.getString(10) ?: "",
                        synced = c.getInt(11) == 1
                    )
                )
            }
        }
        return list
    }

    fun getDayActivityStatesForMonth(yearMonthPrefix: String, patientIdFilter: Long?, accountEmail: String = "local"): Map<String, String> {
        val map = mutableMapOf<String, String>()
        val where = mutableListOf("account_email = ?", "scheduled_date LIKE ?")
        val args = mutableListOf(accountEmail.lowercase(), "$yearMonthPrefix%")
        if (patientIdFilter != null) {
            where.add("patient_id = ?")
            args.add(patientIdFilter.toString())
        }
        val sql = "SELECT scheduled_date, status FROM medication_activities WHERE ${where.joinToString(" AND ")}"
        readableDatabase.rawQuery(sql, args.toTypedArray()).use { c ->
            while (c.moveToNext()) {
                val d = c.getString(0)
                val st = c.getString(1)
                val cur = map[d]
                map[d] = when {
                    st == "missed" || cur == "missed" -> "missed"
                    else -> "all_recorded"
                }
            }
        }
        return map
    }

    private fun enqueueSyncOp(
        db: SQLiteDatabase,
        accountEmail: String,
        entity: String,
        action: String,
        payload: JSONObject,
        opId: String = UUID.randomUUID().toString()
    ) {
        val cv = ContentValues().apply {
            put("operation_id", opId)
            put("account_email", accountEmail.lowercase())
            put("entity", entity)
            put("action", action)
            put("payload_json", payload.toString())
            put("retry_count", 0)
            put("created_at", nowIso())
        }
        db.insertWithOnConflict("pending_sync_ops", null, cv, SQLiteDatabase.CONFLICT_IGNORE)
    }

    fun getPendingSyncOps(accountEmail: String = "local"): List<PendingSyncOp> {
        val list = mutableListOf<PendingSyncOp>()
        readableDatabase.rawQuery(
            "SELECT operation_id, account_email, entity, action, payload_json, retry_count FROM pending_sync_ops WHERE account_email = ? ORDER BY created_at ASC",
            arrayOf(accountEmail.lowercase())
        ).use { c ->
            while (c.moveToNext()) {
                list.add(PendingSyncOp(c.getString(0), c.getString(1), c.getString(2), c.getString(3), c.getString(4), c.getInt(5)))
            }
        }
        return list
    }

    fun markOperationSynced(operationId: String) {
        val db = writableDatabase
        db.delete("pending_sync_ops", "operation_id = ?", arrayOf(operationId))
        val cv = ContentValues().apply { put("synced", 1) }
        db.update("medication_activities", cv, "operation_id = ?", arrayOf(operationId))
    }
}
