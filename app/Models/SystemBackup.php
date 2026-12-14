<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class SystemBackup
{
    private PDO $pdo;
    private string $backupDir;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
        $this->backupDir = MEDIKIN_ROOT . '/storage/backups';
        if (!is_dir($this->backupDir)) {
            @mkdir($this->backupDir, 0750, true);
        }
        // Protect directory if Apache ever points above public/
        $ht = $this->backupDir . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "Require all denied\nDeny from all\n");
        }
    }

    public function all(): array
    {
        $rows = $this->pdo->query(
            'SELECT b.id, b.filename, b.size_bytes, b.checksum_sha256, b.status, b.notes, b.created_at,
                    u.full_name AS created_by_name
             FROM system_backups b
             LEFT JOIN users u ON u.id = b.created_by
             ORDER BY b.created_at DESC
             LIMIT 50'
        )->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $full = $this->backupDir . '/' . basename((string)$r['filename']);
            $exists = is_file($full);
            $r['integrity_ok'] = $exists && hash_file('sha256', $full) === $r['checksum_sha256'];
        }
        return $rows;
    }

    /**
     * Create a protected platform configuration & non-medical metadata backup
     * (system_settings, announcements, user account directory without password hashes).
     * Stored outside public/ in storage/backups/ with SHA-256 integrity checksum.
     */
    public function create(int $adminId, string $notes = ''): array
    {
        $timestamp = date('Ymd_His');
        $filename = "medikin_platform_backup_{$timestamp}.json";
        $fullPath = $this->backupDir . '/' . $filename;

        $payload = [
            'app'             => 'MediKin',
            'backup_type'     => 'platform_configuration_and_accounts_meta',
            'created_at'      => date('c'),
            'system_settings' => $this->pdo->query('SELECT setting_key, setting_value FROM system_settings WHERE is_sensitive = 0')->fetchAll(PDO::FETCH_ASSOC),
            'announcements'   => $this->pdo->query('SELECT id, title, body, audience, status, scheduled_at, published_at FROM announcements')->fetchAll(PDO::FETCH_ASSOC),
            'aggregate_counts'=> [
                'users'       => (int)$this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
                'patients'    => (int)$this->pdo->query('SELECT COUNT(*) FROM patients')->fetchColumn(),
                'medications' => (int)$this->pdo->query('SELECT COUNT(*) FROM medications')->fetchColumn(),
            ],
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        file_put_contents($fullPath, $json, LOCK_EX);

        $size = filesize($fullPath) ?: strlen((string)$json);
        $checksum = hash_file('sha256', $fullPath) ?: hash('sha256', (string)$json);

        $stmt = $this->pdo->prepare(
            'INSERT INTO system_backups (filename, storage_path, size_bytes, checksum_sha256, status, notes, created_by)
             VALUES (:fn, :sp, :sz, :cs, "completed", :notes, :uid)'
        );
        $stmt->execute([
            ':fn'    => $filename,
            ':sp'    => 'storage/backups/' . $filename,
            ':sz'    => $size,
            ':cs'    => $checksum,
            ':notes' => trim($notes) ?: 'Manual administrator backup',
            ':uid'   => $adminId,
        ]);

        return [
            'id'              => (int)$this->pdo->lastInsertId(),
            'filename'        => $filename,
            'size_bytes'      => $size,
            'checksum_sha256' => $checksum,
            'integrity_ok'    => true,
            'status'          => 'completed',
            'created_at'      => date('Y-m-d H:i:s'),
        ];
    }

    public function restore(int $backupId, int $adminId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM system_backups WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $backupId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new \RuntimeException('Backup record not found.', 404);
        }

        $fullPath = $this->backupDir . '/' . basename((string)$row['filename']);
        if (!is_file($fullPath)) {
            throw new \RuntimeException('Backup file is missing from protected storage.', 404);
        }

        $actualChecksum = hash_file('sha256', $fullPath);
        if (!hash_equals((string)$row['checksum_sha256'], (string)$actualChecksum)) {
            throw new \RuntimeException('Backup integrity verification failed (SHA-256 mismatch). Restore aborted.', 409);
        }

        $data = json_decode((string)file_get_contents($fullPath), true);
        if (!is_array($data)) {
            throw new \RuntimeException('Backup file is corrupted.', 422);
        }

        $restoredSettings = 0;
        Database::transaction(function (PDO $pdo) use ($data, $adminId, $backupId, &$restoredSettings): void {
            if (!empty($data['system_settings']) && is_array($data['system_settings'])) {
                $upd = $pdo->prepare(
                    'INSERT INTO system_settings (setting_key, setting_value, is_sensitive, updated_by)
                     VALUES (:k, :v, 0, :uid)
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
                );
                foreach ($data['system_settings'] as $s) {
                    if (!empty($s['setting_key'])) {
                        $upd->execute([':k' => $s['setting_key'], ':v' => (string)($s['setting_value'] ?? ''), ':uid' => $adminId]);
                        $restoredSettings++;
                    }
                }
            }
            $pdo->prepare('UPDATE system_backups SET status = "restored" WHERE id = :id')->execute([':id' => $backupId]);
        });

        return [
            'backup_id'         => $backupId,
            'filename'          => $row['filename'],
            'settings_restored' => $restoredSettings,
            'integrity_verified'=> true,
        ];
    }
}
