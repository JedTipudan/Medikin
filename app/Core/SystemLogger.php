<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use Throwable;

/**
 * Centralized, Privacy-Safe Server-Side System Logger (Audit Trail).
 * Automatically records account, authentication, admin, security, and generic
 * non-sensitive operational events into system_logs.
 * NEVER records passwords, password hashes, tokens, session IDs, medication names,
 * dosages, or private healthcare notes.
 */
final class SystemLogger
{
    private const BLOCKED_META_KEYS = [
        'password', 'password_hash', 'token', 'api_token', 'csrf_token', 'session_id',
        'medication_name', 'generic_name', 'dosage', 'prescribed_dosage', 'instructions',
        'health_notes', 'notes', 'pin', 'app_lock_pin'
    ];

    public static function log(
        string $action,
        string $category,
        string $description,
        string $status = 'success',
        ?int $actorUserId = null,
        ?string $actorRole = null,
        ?string $targetType = null,
        ?int $targetId = null,
        array $metadata = []
    ): void {
        try {
            $pdo = Database::getConnection();

            // Prefer authenticated server-side identity when not explicitly passed
            if ($actorUserId === null && Session::isAuthenticated()) {
                $u = Session::user();
                $actorUserId = $u ? (int)$u['id'] : null;
                $actorRole = $actorRole ?? ($u ? (string)$u['role'] : 'user');
            }
            $role = $actorRole ?? 'guest';

            $validCategories = ['account', 'authentication', 'admin', 'security', 'medication', 'system'];
            $safeCategory = in_array($category, $validCategories, true) ? $category : 'system';

            $validStatuses = ['success', 'warning', 'failure'];
            $safeStatus = in_array($status, $validStatuses, true) ? $status : 'success';

            // Scrub any sensitive keys from metadata before storage
            $cleanMeta = [];
            foreach ($metadata as $k => $v) {
                $lk = strtolower((string)$k);
                if (in_array($lk, self::BLOCKED_META_KEYS, true)) {
                    continue;
                }
                if (is_scalar($v) || $v === null) {
                    $cleanMeta[$k] = $v;
                }
            }

            $ip = isset($_SERVER['REMOTE_ADDR']) ? substr((string)$_SERVER['REMOTE_ADDR'], 0, 45) : null;
            $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 255) : null;

            $stmt = $pdo->prepare(
                'INSERT INTO system_logs
                    (actor_user_id, actor_role, action, category, description, target_type, target_id, status, ip_address, user_agent, metadata)
                 VALUES
                    (:actor_id, :actor_role, :action, :category, :description, :target_type, :target_id, :status, :ip, :ua, :meta)'
            );
            $stmt->execute([
                ':actor_id'    => $actorUserId,
                ':actor_role'  => substr($role, 0, 32),
                ':action'      => substr($action, 0, 80),
                ':category'    => $safeCategory,
                ':description' => substr($description, 0, 255),
                ':target_type' => $targetType !== null ? substr($targetType, 0, 60) : null,
                ':target_id'   => $targetId,
                ':status'      => $safeStatus,
                ':ip'          => $ip,
                ':ua'          => $ua,
                ':meta'        => !empty($cleanMeta) ? json_encode($cleanMeta, JSON_UNESCAPED_UNICODE) : null,
            ]);
        } catch (Throwable $e) {
            // Never crash user/API requests if logging fails, but record in PHP error log
            error_log('[MediKin SystemLogger Error] ' . $e->getMessage());
        }
    }
}
