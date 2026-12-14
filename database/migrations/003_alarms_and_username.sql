-- ============================================================================
-- MediKin Safe Migration 003: Case-Insensitive Unique Usernames &
-- Per-Medication Reminder Modes (Normal Reminder vs Persistent Alarm)
-- Non-destructive: preserves all existing users, profiles, and medications.
-- ============================================================================

-- Select your target database first (e.g. medikinapp_db on AlwaysData or medikin_db on local XAMPP)

-- 1. Add username and normalized lowercase username to users (idempotent)
SET @col_exists := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'username');
SET @sql := IF(@col_exists = 0, 'ALTER TABLE users ADD COLUMN username VARCHAR(60) NULL AFTER full_name, ADD COLUMN username_normalized VARCHAR(60) NULL AFTER username', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Backfill existing users with a guaranteed unique username if NULL
UPDATE users
SET username = CONCAT(LOWER(REGEXP_REPLACE(SUBSTRING_INDEX(email, '@', 1), '[^a-zA-Z0-9._-]', '')), '_', id),
    username_normalized = LOWER(CONCAT(REGEXP_REPLACE(SUBSTRING_INDEX(email, '@', 1), '[^a-zA-Z0-9._-]', ''), '_', id))
WHERE username_normalized IS NULL OR username_normalized = '';

-- Add unique index on username_normalized if missing
SET @idx_exists := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'uq_users_username_norm');
SET @sql := IF(@idx_exists = 0, 'ALTER TABLE users ADD UNIQUE KEY uq_users_username_norm (username_normalized)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. Add reminder_mode to medications
SET @col_med := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medications' AND COLUMN_NAME = 'reminder_mode');
SET @sql := IF(@col_med = 0, "ALTER TABLE medications ADD COLUMN reminder_mode ENUM('normal', 'persistent_alarm') NOT NULL DEFAULT 'normal' AFTER status", 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. Add reminder_mode & snooze_minutes to medication_schedules
SET @col_sch := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medication_schedules' AND COLUMN_NAME = 'reminder_mode');
SET @sql := IF(@col_sch = 0, "ALTER TABLE medication_schedules ADD COLUMN reminder_mode ENUM('normal', 'persistent_alarm') NOT NULL DEFAULT 'normal' AFTER reminder_enabled, ADD COLUMN snooze_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 5 AFTER reminder_mode", 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. Add reminder & alarm preferences to user_settings
SET @col_set := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_settings' AND COLUMN_NAME = 'default_reminder_mode');
SET @sql := IF(@col_set = 0, "ALTER TABLE user_settings ADD COLUMN default_reminder_mode ENUM('normal', 'persistent_alarm') NOT NULL DEFAULT 'normal' AFTER notification_sound, ADD COLUMN snooze_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 5 AFTER default_reminder_mode, ADD COLUMN alarm_vibration TINYINT(1) NOT NULL DEFAULT 1 AFTER snooze_minutes, ADD COLUMN lockscreen_privacy TINYINT(1) NOT NULL DEFAULT 0 AFTER alarm_vibration", 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
