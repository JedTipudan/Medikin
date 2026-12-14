package com.medikin.app.model

data class Patient(
    val id: Long,
    val fullName: String,
    val relationship: String,
    val notes: String = ""
)

data class Medication(
    val id: Long,
    val patientId: Long,
    val patientName: String,
    val name: String,
    val strength: String,
    val dosage: Double,
    val unit: String,
    val scheduleTime: String,
    val stockQuantity: Double,
    val lowStockThreshold: Double,
    val status: String = "active",
    val reminderMode: String = "normal" // normal | persistent_alarm
)

data class MedicationActivityRecord(
    val id: Long,
    val medicationId: Long,
    val medicationName: String,
    val patientId: Long,
    val patientName: String,
    val status: String, // taken, given, skipped, missed
    val scheduledDate: String,
    val scheduledTime: String,
    val actualAt: String,
    val recordedBy: String,
    val notes: String,
    val synced: Boolean
)

data class PendingSyncOp(
    val operationId: String,
    val accountEmail: String,
    val entity: String,
    val action: String,
    val payloadJson: String,
    val retryCount: Int = 0
)
