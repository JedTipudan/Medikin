<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Response;
use App\Core\SystemLogger;
use App\Core\Validator;
use App\Models\Announcement;
use App\Models\SystemBackup;
use App\Models\SystemLog;
use App\Models\SystemSetting;
use PDO;

/**
 * MediKin Privacy-Focused Administrator Controller.
 * Strictly enforces platform-level administration ONLY:
 * - Exposes aggregate counts and basic account metadata (NEVER passwords, hashes,
 *   medication names, dosages, schedules, private notes, or personal medication history).
 * - Automatically logs every administrative action via SystemLogger.
 */
final class AdminController
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function dashboard(array $req): void
    {
        $usersAgg = $this->pdo->query(
            'SELECT COUNT(*) AS total,
                    SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active_count,
                    SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS disabled_count
             FROM users'
        )->fetch(PDO::FETCH_ASSOC) ?: [];

        $totalProfiles = (int)$this->pdo->query('SELECT COUNT(*) FROM patients')->fetchColumn();
        $totalMedsAgg  = (int)$this->pdo->query('SELECT COUNT(*) FROM medications')->fetchColumn();

        $recentUsers = $this->pdo->query(
            'SELECT id, full_name, email, role, is_active, created_at
             FROM users ORDER BY created_at DESC LIMIT 6'
        )->fetchAll(PDO::FETCH_ASSOC);

        $logModel = new SystemLog();
        $logStats = $logModel->statistics();
        $recentAdminLogs = $logModel->paginate(['category' => 'admin'], 1, 8)['items'];
        $recentSecurity  = $logModel->paginate(['category' => 'security'], 1, 8)['items'];

        $lastBackup = $this->pdo->query(
            'SELECT id, filename, size_bytes, status, created_at FROM system_backups ORDER BY created_at DESC LIMIT 1'
        )->fetch(PDO::FETCH_ASSOC) ?: null;

        Response::success([
            'metrics' => [
                'total_users'               => (int)($usersAgg['total'] ?? 0),
                'active_users'              => (int)($usersAgg['active_count'] ?? 0),
                'disabled_users'            => (int)($usersAgg['disabled_count'] ?? 0),
                'total_profiles'            => $totalProfiles,
                'aggregate_medications'     => $totalMedsAgg,
                'security_warnings'         => $logStats['security_warnings'],
                'total_logs'                => $logStats['total'],
            ],
            'system_health' => [
                'database'    => 'connected',
                'php_version' => PHP_VERSION,
                'server_time' => date('c'),
                'last_backup' => $lastBackup,
            ],
            'recent_registrations' => $recentUsers,
            'recent_admin_actions' => $recentAdminLogs,
            'recent_security'      => $recentSecurity,
            'log_stats'            => $logStats,
        ]);
    }

    public function usersIndex(array $req): void
    {
        $page    = max(1, (int)($req['query']['page'] ?? 1));
        $perPage = min(50, max(5, (int)($req['query']['per_page'] ?? 15)));
        $offset  = ($page - 1) * $perPage;

        $clauses = [];
        $params = [];

        if (!empty($req['query']['search'])) {
            $clauses[] = '(u.full_name LIKE :q OR u.email LIKE :q2)';
            $like = '%' . trim((string)$req['query']['search']) . '%';
            $params[':q'] = $like;
            $params[':q2'] = $like;
        }
        if (isset($req['query']['status']) && $req['query']['status'] !== '') {
            if ($req['query']['status'] === 'active') {
                $clauses[] = 'u.is_active = 1';
            } elseif ($req['query']['status'] === 'disabled') {
                $clauses[] = 'u.is_active = 0';
            }
        }
        if (!empty($req['query']['role']) && in_array($req['query']['role'], ['user', 'caregiver', 'admin'], true)) {
            $clauses[] = 'u.role = :role';
            $params[':role'] = $req['query']['role'];
        }

        $where = empty($clauses) ? '' : 'WHERE ' . implode(' AND ', $clauses);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM users u {$where}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        // Privacy-safe select: NEVER selects password_hash or private medical records
        $sql = "SELECT u.id, u.full_name, u.email, u.role, u.tracking_mode, u.is_active, u.last_login_at, u.created_at,
                       (SELECT COUNT(*) FROM patients p WHERE p.user_id = u.id) AS profile_count
                FROM users u
                {$where}
                ORDER BY u.created_at DESC
                LIMIT :lim OFFSET :off";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        Response::success([
            'items' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'pagination' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => (int)ceil($total / $perPage),
            ],
        ]);
    }

    public function userShow(array $req): void
    {
        $id = (int)($req['params']['id'] ?? 0);
        // Basic account details + aggregate counts only (zero medical details)
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.role, u.tracking_mode, u.is_active, u.last_login_at, u.created_at,
                    (SELECT COUNT(*) FROM patients p WHERE p.user_id = u.id) AS profile_count,
                    (SELECT COUNT(*) FROM medications m WHERE m.user_id = u.id) AS medication_count
             FROM users u WHERE u.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            Response::error('User account not found.', 404);
        }
        Response::success($user);
    }

    public function userUpdateStatus(array $req): void
    {
        $adminId = (int)$req['user']['id'];
        $targetId = (int)($req['params']['id'] ?? 0);
        if ($targetId === $adminId) {
            Response::error('Administrators cannot deactivate their own active account.', 422);
        }
        if (!array_key_exists('is_active', $req['body'])) {
            Response::error('is_active boolean is required.', 422);
        }

        $isActive = (bool)$req['body']['is_active'];
        $stmt = $this->pdo->prepare('UPDATE users SET is_active = :act WHERE id = :id');
        $stmt->execute([':act' => $isActive ? 1 : 0, ':id' => $targetId]);
        if ($stmt->rowCount() === 0) {
            $exists = $this->pdo->prepare('SELECT id FROM users WHERE id = :id');
            $exists->execute([':id' => $targetId]);
            if (!$exists->fetchColumn()) {
                Response::error('User account not found.', 404);
            }
        }

        // Revoke active mobile tokens if deactivating
        if (!$isActive) {
            $this->pdo->prepare('UPDATE api_tokens SET revoked_at = NOW() WHERE user_id = :uid AND revoked_at IS NULL')
                ->execute([':uid' => $targetId]);
        }

        $action = $isActive ? 'account_activated' : 'account_deactivated';
        $desc   = $isActive ? "Admin activated user account #{$targetId}" : "Admin deactivated user account #{$targetId}";
        SystemLogger::log($action, 'admin', $desc, 'success', $adminId, 'admin', 'user', $targetId);

        Response::success(['id' => $targetId, 'is_active' => $isActive ? 1 : 0], $isActive ? 'Account activated.' : 'Account deactivated.');
    }

    public function userUpdateRole(array $req): void
    {
        $adminId  = (int)$req['user']['id'];
        $targetId = (int)($req['params']['id'] ?? 0);
        $newRole  = (string)($req['body']['role'] ?? '');

        if (!in_array($newRole, ['user', 'caregiver', 'admin'], true)) {
            Response::error('Role must be user, caregiver, or admin.', 422);
        }
        if ($targetId === $adminId && $newRole !== 'admin') {
            Response::error('Administrators cannot demote their own role.', 422);
        }

        $check = $this->pdo->prepare('SELECT role FROM users WHERE id = :id LIMIT 1');
        $check->execute([':id' => $targetId]);
        $oldRole = $check->fetchColumn();
        if ($oldRole === false) {
            Response::error('User account not found.', 404);
        }

        $upd = $this->pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
        $upd->execute([':role' => $newRole, ':id' => $targetId]);

        SystemLogger::log(
            'user_role_changed',
            'admin',
            "Admin changed role for user #{$targetId} from {$oldRole} to {$newRole}",
            'success',
            $adminId,
            'admin',
            'user',
            $targetId,
            ['previous_role' => (string)$oldRole, 'new_role' => $newRole]
        );

        Response::success(['id' => $targetId, 'role' => $newRole], 'User role updated.');
    }

    public function userInitiateRecovery(array $req): void
    {
        $adminId  = (int)$req['user']['id'];
        $targetId = (int)($req['params']['id'] ?? 0);

        $check = $this->pdo->prepare('SELECT id, email FROM users WHERE id = :id LIMIT 1');
        $check->execute([':id' => $targetId]);
        $u = $check->fetch(PDO::FETCH_ASSOC);
        if (!$u) {
            Response::error('User account not found.', 404);
        }

        // Revoke existing API tokens as a security precaution during recovery
        $this->pdo->prepare('UPDATE api_tokens SET revoked_at = NOW() WHERE user_id = :uid AND revoked_at IS NULL')
            ->execute([':uid' => $targetId]);

        SystemLogger::log(
            'password_reset_initiated',
            'account',
            "Admin initiated secure account recovery and revoked active tokens for user #{$targetId}",
            'success',
            $adminId,
            'admin',
            'user',
            $targetId
        );

        Response::success(
            ['user_id' => $targetId, 'tokens_revoked' => true],
            'Secure account recovery initiated and active mobile tokens revoked.'
        );
    }

    public function userDestroy(array $req): void
    {
        $adminId  = (int)$req['user']['id'];
        $targetId = (int)($req['params']['id'] ?? 0);

        if ($targetId <= 0) {
            Response::error('Invalid user ID.', 422);
        }
        if ($targetId === $adminId) {
            Response::error('Administrators cannot delete their own active account.', 422);
        }

        $check = $this->pdo->prepare('SELECT id, role FROM users WHERE id = :id LIMIT 1');
        $check->execute([':id' => $targetId]);
        $target = $check->fetch(PDO::FETCH_ASSOC);
        if (!$target) {
            Response::error('User account not found.', 404);
        }

        $del = $this->pdo->prepare('DELETE FROM users WHERE id = :id LIMIT 1');
        $del->execute([':id' => $targetId]);

        SystemLogger::log(
            'user_deleted',
            'admin',
            "Admin deleted user account #{$targetId}",
            'warning',
            $adminId,
            'admin',
            'user',
            $targetId,
            ['deleted_role' => (string)($target['role'] ?? 'user')]
        );

        Response::success(['deleted_user_id' => $targetId], 'User account deleted successfully.');
    }

    public function logsIndex(array $req): void
    {
        $page    = max(1, (int)($req['query']['page'] ?? 1));
        $perPage = min(100, max(5, (int)($req['query']['per_page'] ?? 25)));
        $data = (new SystemLog())->paginate($req['query'], $page, $perPage);
        Response::success($data);
    }

    public function logShow(array $req): void
    {
        $id = (int)($req['params']['id'] ?? 0);
        $log = (new SystemLog())->findById($id);
        if (!$log) {
            Response::error('Log entry not found.', 404);
        }
        Response::success($log);
    }

    public function logsStatistics(array $req): void
    {
        Response::success((new SystemLog())->statistics());
    }

    public function logsExport(array $req): void
    {
        $adminId = (int)$req['user']['id'];
        $rows = (new SystemLog())->exportFiltered($req['query']);

        SystemLogger::log('system_logs_exported', 'admin', 'Admin exported filtered system logs CSV', 'success', $adminId, 'admin', 'system_logs', null, ['row_count' => count($rows)]);

        $csvRows = [];
        foreach ($rows as $r) {
            $csvRows[] = [
                $r['id'], $r['created_at'], $r['actor_name'], $r['actor_role'],
                $r['category'], $r['action'], $r['status'], $r['description'],
                $r['target_type'], $r['target_id'], $r['ip_address']
            ];
        }
        Response::csv(
            'medikin-system-logs-' . date('Y-m-d') . '.csv',
            ['ID', 'Timestamp', 'Actor', 'Role', 'Category', 'Action', 'Status', 'Description', 'Target Type', 'Target ID', 'IP Address'],
            $csvRows
        );
    }

    public function systemStatus(array $req): void
    {
        $dbOk = true;
        try {
            $this->pdo->query('SELECT 1');
        } catch (\Throwable) {
            $dbOk = false;
        }
        $logStats = (new SystemLog())->statistics();
        $backups = (new SystemBackup())->all();

        Response::success([
            'database_connected' => $dbOk,
            'php_version'        => PHP_VERSION,
            'server_software'    => $_SERVER['SERVER_SOFTWARE'] ?? PHP_SAPI,
            'memory_usage_mb'    => round(memory_get_usage(true) / 1048576, 2),
            'log_statistics'     => $logStats,
            'backup_count'       => count($backups),
            'latest_backup'      => $backups[0] ?? null,
        ]);
    }

    public function settingsShow(array $req): void
    {
        Response::success((new SystemSetting())->all());
    }

    public function settingsUpdate(array $req): void
    {
        $adminId = (int)$req['user']['id'];
        $res = (new SystemSetting())->updateMany($adminId, $req['body']);

        SystemLogger::log(
            'system_settings_updated',
            'admin',
            'Admin updated system settings (' . implode(', ', $res['changed_keys']) . ')',
            'success',
            $adminId,
            'admin',
            'system_settings',
            null,
            ['changed_count' => count($res['changed_keys'])]
        );

        Response::success($res['settings'], 'System settings saved.');
    }

    public function announcementsIndex(array $req): void
    {
        $status = !empty($req['query']['status']) ? (string)$req['query']['status'] : null;
        Response::success((new Announcement())->all($status));
    }

    public function announcementsStore(array $req): void
    {
        $adminId = (int)$req['user']['id'];
        $errors = Validator::requireFields($req['body'], ['title', 'body']);
        if (!empty($errors)) {
            Response::error('Title and message body are required.', 422, $errors);
        }
        $created = (new Announcement())->create($adminId, $req['body']);
        SystemLogger::log('announcement_created', 'admin', 'Admin created platform announcement #' . ($created['id'] ?? 0), 'success', $adminId, 'admin', 'announcement', (int)($created['id'] ?? 0));
        Response::success($created, 'Announcement created.', 201);
    }

    public function announcementsUpdate(array $req): void
    {
        $adminId = (int)$req['user']['id'];
        $id = (int)($req['params']['id'] ?? 0);
        $updated = (new Announcement())->update($id, $req['body']);
        if (!$updated) {
            Response::error('Announcement not found.', 404);
        }
        SystemLogger::log('announcement_updated', 'admin', "Admin updated platform announcement #{$id}", 'success', $adminId, 'admin', 'announcement', $id);
        Response::success($updated, 'Announcement updated.');
    }

    public function announcementsDestroy(array $req): void
    {
        $adminId = (int)$req['user']['id'];
        $id = (int)($req['params']['id'] ?? 0);
        $ok = (new Announcement())->delete($id);
        if (!$ok) {
            Response::error('Announcement not found.', 404);
        }
        SystemLogger::log('announcement_deleted', 'admin', "Admin deleted platform announcement #{$id}", 'success', $adminId, 'admin', 'announcement', $id);
        Response::success(null, 'Announcement deleted.');
    }

    public function backupsIndex(array $req): void
    {
        Response::success((new SystemBackup())->all());
    }

    public function backupsStore(array $req): void
    {
        $adminId = (int)$req['user']['id'];
        $notes = (string)($req['body']['notes'] ?? '');
        $created = (new SystemBackup())->create($adminId, $notes);

        SystemLogger::log(
            'backup_created',
            'admin',
            'Admin created protected platform backup #' . $created['id'],
            'success',
            $adminId,
            'admin',
            'system_backup',
            (int)$created['id'],
            ['size_bytes' => $created['size_bytes']]
        );
        Response::success($created, 'Protected backup created.', 201);
    }

    public function backupsRestore(array $req): void
    {
        $adminId = (int)$req['user']['id'];
        $id = (int)($req['params']['id'] ?? 0);
        $result = (new SystemBackup())->restore($id, $adminId);

        SystemLogger::log(
            'backup_restored',
            'admin',
            "Admin restored verified platform backup #{$id}",
            'success',
            $adminId,
            'admin',
            'system_backup',
            $id,
            ['settings_restored' => $result['settings_restored']]
        );
        Response::success($result, 'Backup verified and restored.');
    }
}
