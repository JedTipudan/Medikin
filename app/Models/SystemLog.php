<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class SystemLog
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function paginate(array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $page = max(1, $page);
        $perPage = min(100, max(5, $perPage));
        $offset = ($page - 1) * $perPage;

        [$whereSql, $params] = $this->buildWhere($filters);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM system_logs l LEFT JOIN users u ON u.id = l.actor_user_id {$whereSql}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = "SELECT l.id, l.actor_user_id, COALESCE(u.full_name, IF(l.actor_role='guest','Unauthenticated', CONCAT(UPPER(LEFT(l.actor_role,1)), SUBSTRING(l.actor_role,2)))) AS actor_name,
                       u.email AS actor_email, l.actor_role, l.action, l.category, l.description,
                       l.target_type, l.target_id, l.status, l.ip_address, l.user_agent, l.metadata, l.created_at
                FROM system_logs l
                LEFT JOIN users u ON u.id = l.actor_user_id
                {$whereSql}
                ORDER BY l.created_at DESC, l.id DESC
                LIMIT :lim OFFSET :off";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($items as &$item) {
            $item['metadata'] = !empty($item['metadata']) ? json_decode((string)$item['metadata'], true) : null;
        }

        return [
            'items' => $items,
            'pagination' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => (int)ceil($total / $perPage),
            ],
        ];
    }

    public function exportFiltered(array $filters = []): array
    {
        [$whereSql, $params] = $this->buildWhere($filters);
        $sql = "SELECT l.id, l.created_at, COALESCE(u.full_name, l.actor_role) AS actor_name,
                       l.actor_role, l.category, l.action, l.status, l.description,
                       l.target_type, l.target_id, l.ip_address
                FROM system_logs l
                LEFT JOIN users u ON u.id = l.actor_user_id
                {$whereSql}
                ORDER BY l.created_at DESC
                LIMIT 2000";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT l.*, COALESCE(u.full_name, l.actor_role) AS actor_name, u.email AS actor_email
             FROM system_logs l
             LEFT JOIN users u ON u.id = l.actor_user_id
             WHERE l.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $row['metadata'] = !empty($row['metadata']) ? json_decode((string)$row['metadata'], true) : null;
        return $row;
    }

    public function statistics(): array
    {
        $row = $this->pdo->query(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) AS success_count,
                SUM(CASE WHEN status = 'warning' THEN 1 ELSE 0 END) AS warning_count,
                SUM(CASE WHEN status = 'failure' THEN 1 ELSE 0 END) AS failure_count,
                SUM(CASE WHEN category = 'security' OR (category = 'authentication' AND status IN ('warning','failure')) THEN 1 ELSE 0 END) AS security_warnings
             FROM system_logs"
        )->fetch(PDO::FETCH_ASSOC) ?: [];

        $byCategory = $this->pdo->query(
            'SELECT category, COUNT(*) AS count FROM system_logs GROUP BY category ORDER BY count DESC'
        )->fetchAll(PDO::FETCH_ASSOC);

        return [
            'total'             => (int)($row['total'] ?? 0),
            'success'           => (int)($row['success_count'] ?? 0),
            'warning'           => (int)($row['warning_count'] ?? 0),
            'failure'           => (int)($row['failure_count'] ?? 0),
            'security_warnings' => (int)($row['security_warnings'] ?? 0),
            'by_category'       => $byCategory,
        ];
    }

    private function buildWhere(array $filters): array
    {
        $clauses = [];
        $params = [];

        if (!empty($filters['category']) && in_array($filters['category'], ['account', 'authentication', 'admin', 'security', 'medication', 'system'], true)) {
            $clauses[] = 'l.category = :cat';
            $params[':cat'] = $filters['category'];
        }
        if (!empty($filters['status']) && in_array($filters['status'], ['success', 'warning', 'failure'], true)) {
            $clauses[] = 'l.status = :st';
            $params[':st'] = $filters['status'];
        }
        if (!empty($filters['from'])) {
            $clauses[] = 'DATE(l.created_at) >= :from_d';
            $params[':from_d'] = $filters['from'];
        }
        if (!empty($filters['to'])) {
            $clauses[] = 'DATE(l.created_at) <= :to_d';
            $params[':to_d'] = $filters['to'];
        }
        if (!empty($filters['search'])) {
            $clauses[] = '(l.action LIKE :q OR l.description LIKE :q2 OR l.actor_role LIKE :q3 OR u.full_name LIKE :q4 OR u.email LIKE :q5)';
            $like = '%' . trim((string)$filters['search']) . '%';
            $params[':q'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
        }

        $whereSql = empty($clauses) ? '' : 'WHERE ' . implode(' AND ', $clauses);
        return [$whereSql, $params];
    }
}
