<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class UserSettings
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function getForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM user_settings WHERE user_id = :uid LIMIT 1');
        $stmt->execute([':uid' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $ins = $this->pdo->prepare('INSERT IGNORE INTO user_settings (user_id) VALUES (:uid)');
            $ins->execute([':uid' => $userId]);
            $stmt->execute([':uid' => $userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        }
        unset($row['app_lock_pin_hash']);
        if (!empty($row['dashboard_cache']) && is_string($row['dashboard_cache'])) {
            $row['dashboard_cache'] = json_decode($row['dashboard_cache'], true);
        }
        return $row;
    }

    public function updateForUser(int $userId, array $data): array
    {
        $existing = $this->getForUser($userId);

        $pinHashSql = '';
        $params = [
            ':uid'      => $userId,
            ':theme'    => in_array((string)($data['theme'] ?? $existing['theme'] ?? 'light'), ['light', 'dark', 'system'], true)
                ? (string)($data['theme'] ?? $existing['theme'] ?? 'light') : 'light',
            ':lang'     => in_array((string)($data['language'] ?? $existing['language'] ?? 'en'), ['en', 'fil', 'es'], true)
                ? (string)($data['language'] ?? $existing['language'] ?? 'en') : 'en',
            ':dfmt'     => (string)($data['date_format'] ?? $existing['date_format'] ?? 'M d, Y'),
            ':tfmt'     => in_array((string)($data['time_format'] ?? $existing['time_format'] ?? '12h'), ['12h', '24h'], true)
                ? (string)($data['time_format'] ?? $existing['time_format'] ?? '12h') : '12h',
            ':notif_en' => isset($data['notifications_enabled']) ? (int)(bool)$data['notifications_enabled'] : (int)($existing['notifications_enabled'] ?? 1),
            ':notif_sd' => isset($data['notification_sound']) ? (int)(bool)$data['notification_sound'] : (int)($existing['notification_sound'] ?? 1),
            ':def_mode' => in_array((string)($data['default_reminder_mode'] ?? $existing['default_reminder_mode'] ?? 'normal'), ['normal', 'persistent_alarm'], true)
                ? (string)($data['default_reminder_mode'] ?? $existing['default_reminder_mode'] ?? 'normal') : 'normal',
            ':snooze'   => in_array((int)($data['snooze_minutes'] ?? $existing['snooze_minutes'] ?? 5), [5, 10, 15, 30], true)
                ? (int)($data['snooze_minutes'] ?? $existing['snooze_minutes'] ?? 5) : 5,
            ':vib'      => isset($data['alarm_vibration']) ? (int)(bool)$data['alarm_vibration'] : (int)($existing['alarm_vibration'] ?? 1),
            ':lockpriv' => isset($data['lockscreen_privacy']) ? (int)(bool)$data['lockscreen_privacy'] : (int)($existing['lockscreen_privacy'] ?? 0),
            ':ltext'    => isset($data['large_text']) ? (int)(bool)$data['large_text'] : (int)($existing['large_text'] ?? 0),
            ':hcont'    => isset($data['high_contrast']) ? (int)(bool)$data['high_contrast'] : (int)($existing['high_contrast'] ?? 0),
            ':lock_en'  => isset($data['app_lock_enabled']) ? (int)(bool)$data['app_lock_enabled'] : (int)($existing['app_lock_enabled'] ?? 0),
        ];

        if (!empty($data['app_lock_pin']) && preg_match('/^\d{4,6}$/', (string)$data['app_lock_pin'])) {
            $pinHashSql = ', app_lock_pin_hash = :pin_hash';
            $params[':pin_hash'] = password_hash((string)$data['app_lock_pin'], PASSWORD_DEFAULT);
        }

        $sql = "UPDATE user_settings SET
                    theme = :theme,
                    language = :lang,
                    date_format = :dfmt,
                    time_format = :tfmt,
                    notifications_enabled = :notif_en,
                    notification_sound = :notif_sd,
                    default_reminder_mode = :def_mode,
                    snooze_minutes = :snooze,
                    alarm_vibration = :vib,
                    lockscreen_privacy = :lockpriv,
                    large_text = :ltext,
                    high_contrast = :hcont,
                    app_lock_enabled = :lock_en
                    {$pinHashSql}
                WHERE user_id = :uid";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $this->getForUser($userId);
    }
}
