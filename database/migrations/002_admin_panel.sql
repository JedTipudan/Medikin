-- ============================================================================
-- MediKin Safe Migration 002: Administrator Panel, System Logs, Announcements,
-- System Settings, and Protected Backups
-- Non-destructive: uses CREATE TABLE IF NOT EXISTS only. Preserves all data.
-- ============================================================================

-- Select your target database first (e.g. medikinapp_db on AlwaysData or medikin_db on local XAMPP)

-- 1. Centralized System Logs / Audit Trail
CREATE TABLE IF NOT EXISTS system_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_user_id BIGINT UNSIGNED NULL,
    actor_role VARCHAR(32) NOT NULL DEFAULT 'guest',
    action VARCHAR(80) NOT NULL,
    category ENUM('account', 'authentication', 'admin', 'security', 'medication', 'system') NOT NULL DEFAULT 'system',
    description VARCHAR(255) NOT NULL,
    target_type VARCHAR(60) NULL,
    target_id BIGINT UNSIGNED NULL,
    status ENUM('success', 'warning', 'failure') NOT NULL DEFAULT 'success',
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    metadata JSON NULL COMMENT 'Non-sensitive operational metadata only (never passwords, tokens, or drug details)',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_syslogs_created (created_at),
    INDEX idx_syslogs_category_status (category, status),
    INDEX idx_syslogs_actor (actor_user_id),
    INDEX idx_syslogs_action (action),
    CONSTRAINT fk_syslogs_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Platform Announcements (Informational only — no medical advice)
CREATE TABLE IF NOT EXISTS announcements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(180) NOT NULL,
    body TEXT NOT NULL,
    audience ENUM('all', 'users', 'caregivers') NOT NULL DEFAULT 'all',
    status ENUM('draft', 'published', 'archived') NOT NULL DEFAULT 'draft',
    scheduled_at DATETIME NULL,
    published_at DATETIME NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_announcements_status (status, scheduled_at),
    CONSTRAINT fk_announcements_author FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Platform System Settings
CREATE TABLE IF NOT EXISTS system_settings (
    setting_key VARCHAR(80) PRIMARY KEY,
    setting_value TEXT NOT NULL,
    is_sensitive TINYINT(1) NOT NULL DEFAULT 0,
    updated_by BIGINT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_syssettings_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO system_settings (setting_key, setting_value, is_sensitive) VALUES
    ('app_name', 'MediKin', 0),
    ('app_version', '1.0.0', 0),
    ('default_reminder_minutes_before', '0', 0),
    ('default_grace_period_minutes', '60', 0),
    ('session_timeout_seconds', '7200', 0),
    ('maintenance_mode', '0', 0),
    ('maintenance_message', 'MediKin is undergoing brief scheduled maintenance. Local offline data remains accessible.', 0),
    ('backup_retention_days', '30', 0);

-- 4. Administrator Backup History (Files stored outside public/ in storage/backups/)
CREATE TABLE IF NOT EXISTS system_backups (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    filename VARCHAR(180) NOT NULL,
    storage_path VARCHAR(255) NOT NULL,
    size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
    checksum_sha256 CHAR(64) NOT NULL,
    status ENUM('completed', 'restored', 'failed') NOT NULL DEFAULT 'completed',
    notes VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sysbackups_created (created_at),
    CONSTRAINT fk_sysbackups_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
