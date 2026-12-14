<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class SystemSetting
{
    private const ALLOWED_KEYS = [
        'app_name',
        'app_version',
        'default_reminder_minutes_before',
        'default_grace_period_minutes',
        'session_timeout_seconds',
        'maintenance_mode',
        'maintenance_message',
        'backup_retention_days',
    ];

    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function all(): array
    {
        $rows = $this->pdo->query('SELECT setting_key, setting_value, is_sensitive, updated_at FROM system_settings ORDER BY setting_key ASC')->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $r) {
            $out[$r['setting_key']] = (int)$r['is_sensitive'] === 1 ? '********' : $r['setting_value'];
        }
        return $out;
    }

    public function updateMany(int $adminId, array $input): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO system_settings (setting_key, setting_value, is_sensitive, updated_by)
             VALUES (:k, :v, 0, :uid)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
        );
        $changed = [];
        foreach (self::ALLOWED_KEYS as $key) {
            if (!array_key_exists($key, $input)) {
                continue;
            }
            $val = is_bool($input[$key]) ? ($input[$key] ? '1' : '0') : trim((string)$input[$key]);
            $stmt->execute([':k' => $key, ':v' => $val, ':uid' => $adminId]);
            $changed[] = $key;
        }
        return ['settings' => $this->all(), 'changed_keys' => $changed];
    }
}
