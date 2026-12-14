-- ============================================================================
-- MediKin Database Schema (MySQL 8.0+ / MariaDB 10.6+)
-- Offline-First Medication Management and Caregiving Platform
-- ============================================================================

CREATE DATABASE IF NOT EXISTS medikinapp_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE medikinapp_db;

SET FOREIGN_KEY_CHECKS = 0;

-- 1. users
CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('user', 'caregiver', 'admin') NOT NULL DEFAULT 'user',
    tracking_mode ENUM('myself', 'someone', 'both') NOT NULL DEFAULT 'both',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mobile revocable API tokens (hashed with SHA-256, never stored plain)
CREATE TABLE IF NOT EXISTS api_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    device_name VARCHAR(120) NOT NULL DEFAULT 'Android Device',
    platform ENUM('android', 'web', 'other') NOT NULL DEFAULT 'android',
    last_used_at DATETIME NULL,
    expires_at DATETIME NOT NULL,
    revoked_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_api_tokens_hash (token_hash),
    INDEX idx_api_tokens_user (user_id),
    CONSTRAINT fk_api_tokens_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. patients
CREATE TABLE IF NOT EXISTS patients (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    client_uuid CHAR(36) NULL,
    full_name VARCHAR(120) NOT NULL,
    avatar_color VARCHAR(20) NOT NULL DEFAULT '#0F766E',
    avatar_url VARCHAR(255) NULL,
    date_of_birth DATE NULL,
    gender ENUM('female', 'male', 'non_binary', 'prefer_not_to_say', '') NOT NULL DEFAULT '',
    relationship VARCHAR(60) NOT NULL DEFAULT 'Self',
    emergency_contact VARCHAR(160) NULL,
    notes TEXT NULL,
    is_archived TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_patients_user_uuid (user_id, client_uuid),
    INDEX idx_patients_user_archived (user_id, is_archived),
    CONSTRAINT fk_patients_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. medications
CREATE TABLE IF NOT EXISTS medications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    patient_id BIGINT UNSIGNED NOT NULL,
    client_uuid CHAR(36) NULL,
    name VARCHAR(150) NOT NULL,
    generic_name VARCHAR(150) NULL,
    category VARCHAR(80) NULL,
    form VARCHAR(60) NOT NULL DEFAULT 'Tablet',
    strength VARCHAR(60) NULL,
    prescribed_dosage DECIMAL(10,2) NOT NULL DEFAULT 1.00,
    unit VARCHAR(40) NOT NULL DEFAULT 'tablet',
    route VARCHAR(60) NOT NULL DEFAULT 'Oral',
    instructions TEXT NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    prescribing_doctor VARCHAR(120) NULL,
    notes TEXT NULL,
    status ENUM('active', 'completed', 'paused', 'archived') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_medications_user_uuid (user_id, client_uuid),
    INDEX idx_medications_user_patient (user_id, patient_id),
    INDEX idx_medications_status (status),
    CONSTRAINT fk_medications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_medications_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. medication_schedules
CREATE TABLE IF NOT EXISTS medication_schedules (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    patient_id BIGINT UNSIGNED NOT NULL,
    medication_id BIGINT UNSIGNED NOT NULL,
    client_uuid CHAR(36) NULL,
    repeat_pattern ENUM('once_daily', 'multiple_daily', 'weekdays', 'custom_times', 'interval_hours', 'specific_dates', 'prn') NOT NULL DEFAULT 'once_daily',
    scheduled_times JSON NOT NULL COMMENT 'Array of HH:MM strings, e.g. ["08:00","20:00"]',
    selected_weekdays JSON NULL COMMENT 'Array of weekday numbers 0=Sun..6=Sat',
    interval_hours TINYINT UNSIGNED NULL,
    specific_dates JSON NULL COMMENT 'Array of YYYY-MM-DD strings',
    start_date DATE NOT NULL,
    end_date DATE NULL,
    instructions VARCHAR(255) NULL,
    reminder_enabled TINYINT(1) NOT NULL DEFAULT 1,
    reminder_minutes_before SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    grace_period_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_schedules_user_uuid (user_id, client_uuid),
    INDEX idx_schedules_user_patient (user_id, patient_id),
    INDEX idx_schedules_medication (medication_id),
    CONSTRAINT fk_schedules_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_schedules_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
    CONSTRAINT fk_schedules_medication FOREIGN KEY (medication_id) REFERENCES medications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. medication_occurrences
CREATE TABLE IF NOT EXISTS medication_occurrences (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    schedule_id BIGINT UNSIGNED NOT NULL,
    patient_id BIGINT UNSIGNED NOT NULL,
    medication_id BIGINT UNSIGNED NOT NULL,
    scheduled_date DATE NOT NULL,
    scheduled_time TIME NOT NULL,
    scheduled_at DATETIME NOT NULL,
    status ENUM('scheduled', 'taken', 'given', 'skipped', 'missed') NOT NULL DEFAULT 'scheduled',
    is_prn TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_occurrence_schedule_dt (schedule_id, scheduled_at),
    INDEX idx_occurrences_user_date (user_id, scheduled_date),
    INDEX idx_occurrences_patient_date (patient_id, scheduled_date),
    INDEX idx_occurrences_status (status),
    CONSTRAINT fk_occurrences_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_occurrences_schedule FOREIGN KEY (schedule_id) REFERENCES medication_schedules(id) ON DELETE CASCADE,
    CONSTRAINT fk_occurrences_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
    CONSTRAINT fk_occurrences_medication FOREIGN KEY (medication_id) REFERENCES medications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. caregivers (created before activities so FK can reference caregivers)
CREATE TABLE IF NOT EXISTS caregivers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    client_uuid CHAR(36) NULL,
    full_name VARCHAR(120) NOT NULL,
    relationship VARCHAR(80) NOT NULL DEFAULT 'Family',
    contact_info VARCHAR(160) NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_caregivers_user_uuid (user_id, client_uuid),
    INDEX idx_caregivers_user (user_id),
    CONSTRAINT fk_caregivers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. patient_caregivers
CREATE TABLE IF NOT EXISTS patient_caregivers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id BIGINT UNSIGNED NOT NULL,
    caregiver_id BIGINT UNSIGNED NOT NULL,
    role_label VARCHAR(80) NOT NULL DEFAULT 'Caregiver',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_patient_caregiver (patient_id, caregiver_id),
    CONSTRAINT fk_pc_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
    CONSTRAINT fk_pc_caregiver FOREIGN KEY (caregiver_id) REFERENCES caregivers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. medication_activities
CREATE TABLE IF NOT EXISTS medication_activities (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    patient_id BIGINT UNSIGNED NOT NULL,
    medication_id BIGINT UNSIGNED NOT NULL,
    occurrence_id BIGINT UNSIGNED NULL,
    caregiver_id BIGINT UNSIGNED NULL,
    operation_id CHAR(36) NULL COMMENT 'Idempotency key to prevent duplicate offline sync entries',
    scheduled_at DATETIME NULL,
    actual_at DATETIME NOT NULL,
    status ENUM('taken', 'given', 'skipped', 'missed') NOT NULL,
    dosage_quantity DECIMAL(10,2) NOT NULL DEFAULT 1.00,
    recorded_by VARCHAR(120) NOT NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_activity_operation (user_id, operation_id),
    UNIQUE KEY uq_activity_occurrence (occurrence_id),
    INDEX idx_activities_user_actual (user_id, actual_at),
    INDEX idx_activities_patient_status (patient_id, status),
    CONSTRAINT fk_activities_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_activities_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
    CONSTRAINT fk_activities_medication FOREIGN KEY (medication_id) REFERENCES medications(id) ON DELETE CASCADE,
    CONSTRAINT fk_activities_occurrence FOREIGN KEY (occurrence_id) REFERENCES medication_occurrences(id) ON DELETE SET NULL,
    CONSTRAINT fk_activities_caregiver FOREIGN KEY (caregiver_id) REFERENCES caregivers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. medication_activity_corrections
CREATE TABLE IF NOT EXISTS medication_activity_corrections (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    activity_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    previous_status ENUM('taken', 'given', 'skipped', 'missed') NOT NULL,
    new_status ENUM('taken', 'given', 'skipped', 'missed') NOT NULL,
    reason VARCHAR(255) NOT NULL,
    corrected_by VARCHAR(120) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_corrections_activity (activity_id),
    CONSTRAINT fk_corrections_activity FOREIGN KEY (activity_id) REFERENCES medication_activities(id) ON DELETE CASCADE,
    CONSTRAINT fk_corrections_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. medication_inventory
CREATE TABLE IF NOT EXISTS medication_inventory (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    medication_id BIGINT UNSIGNED NOT NULL,
    available_quantity DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    unit VARCHAR(40) NOT NULL DEFAULT 'tablet',
    low_stock_threshold DECIMAL(10,2) NOT NULL DEFAULT 10.00,
    refill_source VARCHAR(150) NULL,
    last_refill_at DATETIME NULL,
    next_refill_date DATE NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_inventory_medication (medication_id),
    INDEX idx_inventory_user (user_id),
    CONSTRAINT fk_inventory_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_inventory_medication FOREIGN KEY (medication_id) REFERENCES medications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. inventory_transactions
CREATE TABLE IF NOT EXISTS inventory_transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    inventory_id BIGINT UNSIGNED NOT NULL,
    medication_id BIGINT UNSIGNED NOT NULL,
    activity_id BIGINT UNSIGNED NULL,
    transaction_type ENUM('initial', 'refill', 'dose_deduction', 'correction_adjustment', 'manual_adjustment') NOT NULL,
    quantity_delta DECIMAL(10,2) NOT NULL,
    balance_after DECIMAL(10,2) NOT NULL,
    notes VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_inv_tx_inventory (inventory_id),
    INDEX idx_inv_tx_user (user_id),
    CONSTRAINT fk_inv_tx_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_inv_tx_inventory FOREIGN KEY (inventory_id) REFERENCES medication_inventory(id) ON DELETE CASCADE,
    CONSTRAINT fk_inv_tx_medication FOREIGN KEY (medication_id) REFERENCES medications(id) ON DELETE CASCADE,
    CONSTRAINT fk_inv_tx_activity FOREIGN KEY (activity_id) REFERENCES medication_activities(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. notifications
CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    patient_id BIGINT UNSIGNED NULL,
    medication_id BIGINT UNSIGNED NULL,
    occurrence_id BIGINT UNSIGNED NULL,
    platform ENUM('web', 'android') NOT NULL DEFAULT 'web',
    notification_type ENUM('reminder', 'low_stock', 'missed_alert', 'system') NOT NULL DEFAULT 'reminder',
    title VARCHAR(180) NOT NULL,
    body TEXT NOT NULL,
    payload JSON NULL,
    scheduled_for DATETIME NOT NULL,
    sent_at DATETIME NULL,
    status ENUM('scheduled', 'sent', 'cancelled', 'failed') NOT NULL DEFAULT 'scheduled',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_notifications_user_status (user_id, status),
    INDEX idx_notifications_scheduled (scheduled_for),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_notifications_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE SET NULL,
    CONSTRAINT fk_notifications_medication FOREIGN KEY (medication_id) REFERENCES medications(id) ON DELETE SET NULL,
    CONSTRAINT fk_notifications_occurrence FOREIGN KEY (occurrence_id) REFERENCES medication_occurrences(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. user_settings
CREATE TABLE IF NOT EXISTS user_settings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    theme ENUM('light', 'dark', 'system') NOT NULL DEFAULT 'light',
    language VARCHAR(10) NOT NULL DEFAULT 'en',
    date_format VARCHAR(20) NOT NULL DEFAULT 'M d, Y',
    time_format ENUM('12h', '24h') NOT NULL DEFAULT '12h',
    notifications_enabled TINYINT(1) NOT NULL DEFAULT 1,
    notification_sound TINYINT(1) NOT NULL DEFAULT 1,
    large_text TINYINT(1) NOT NULL DEFAULT 0,
    high_contrast TINYINT(1) NOT NULL DEFAULT 0,
    app_lock_enabled TINYINT(1) NOT NULL DEFAULT 0,
    app_lock_pin_hash VARCHAR(255) NULL,
    dashboard_cache JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_settings_user (user_id),
    CONSTRAINT fk_user_settings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. synchronization_logs (also records audit trail events from AuditObserver)
CREATE TABLE IF NOT EXISTS synchronization_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    operation_id CHAR(36) NULL,
    platform ENUM('web', 'android') NOT NULL DEFAULT 'web',
    entity_type VARCHAR(60) NOT NULL,
    entity_id BIGINT UNSIGNED NULL,
    action VARCHAR(60) NOT NULL,
    status ENUM('synced', 'conflict_resolved', 'duplicate_skipped', 'failed', 'audit') NOT NULL DEFAULT 'synced',
    details JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sync_logs_user (user_id, created_at),
    INDEX idx_sync_logs_operation (operation_id),
    CONSTRAINT fk_sync_logs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rate limiting table for sensitive endpoints
CREATE TABLE IF NOT EXISTS rate_limits (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    rate_key VARCHAR(128) NOT NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 1,
    window_start DATETIME NOT NULL,
    UNIQUE KEY uq_rate_key (rate_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
