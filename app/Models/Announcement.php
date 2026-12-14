<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class Announcement
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function all(?string $status = null): array
    {
        $sql = 'SELECT a.*, u.full_name AS author_name
                FROM announcements a
                LEFT JOIN users u ON u.id = a.created_by';
        $params = [];
        if ($status !== null && in_array($status, ['draft', 'published', 'archived'], true)) {
            $sql .= ' WHERE a.status = :st';
            $params[':st'] = $status;
        }
        $sql .= ' ORDER BY FIELD(a.status, "published", "draft", "archived"), a.created_at DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM announcements WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function create(int $adminId, array $data): array
    {
        $status = in_array((string)($data['status'] ?? 'draft'), ['draft', 'published', 'archived'], true)
            ? (string)($data['status'] ?? 'draft') : 'draft';
        $audience = in_array((string)($data['audience'] ?? 'all'), ['all', 'users', 'caregivers'], true)
            ? (string)($data['audience'] ?? 'all') : 'all';

        $stmt = $this->pdo->prepare(
            'INSERT INTO announcements (title, body, audience, status, scheduled_at, published_at, created_by)
             VALUES (:title, :body, :aud, :st, :sched, :pub, :uid)'
        );
        $stmt->execute([
            ':title' => trim((string)$data['title']),
            ':body'  => trim((string)$data['body']),
            ':aud'   => $audience,
            ':st'    => $status,
            ':sched' => !empty($data['scheduled_at']) ? (string)$data['scheduled_at'] : null,
            ':pub'   => $status === 'published' ? date('Y-m-d H:i:s') : null,
            ':uid'   => $adminId,
        ]);
        return $this->find((int)$this->pdo->lastInsertId()) ?? [];
    }

    public function update(int $id, array $data): ?array
    {
        $existing = $this->find($id);
        if (!$existing) {
            return null;
        }
        $status = isset($data['status']) && in_array($data['status'], ['draft', 'published', 'archived'], true)
            ? $data['status'] : $existing['status'];
        $audience = isset($data['audience']) && in_array($data['audience'], ['all', 'users', 'caregivers'], true)
            ? $data['audience'] : $existing['audience'];
        $pubAt = $existing['published_at'];
        if ($status === 'published' && empty($pubAt)) {
            $pubAt = date('Y-m-d H:i:s');
        }

        $stmt = $this->pdo->prepare(
            'UPDATE announcements SET title = :title, body = :body, audience = :aud, status = :st, scheduled_at = :sched, published_at = :pub
             WHERE id = :id'
        );
        $stmt->execute([
            ':title' => trim((string)($data['title'] ?? $existing['title'])),
            ':body'  => trim((string)($data['body'] ?? $existing['body'])),
            ':aud'   => $audience,
            ':st'    => $status,
            ':sched' => array_key_exists('scheduled_at', $data) ? ($data['scheduled_at'] ?: null) : $existing['scheduled_at'],
            ':pub'   => $pubAt,
            ':id'    => $id,
        ]);
        return $this->find($id);
    }

    public function activeForAudience(?string $role = null): array
    {
        $audiences = ['all'];
        if ($role === 'caregiver') {
            $audiences[] = 'caregivers';
        } else {
            $audiences[] = 'users';
        }
        $placeholders = implode(',', array_fill(0, count($audiences), '?'));
        $sql = "SELECT id, title, body, audience, published_at, created_at
                FROM announcements
                WHERE status = 'published'
                  AND audience IN ($placeholders)
                  AND (scheduled_at IS NULL OR scheduled_at <= NOW())
                ORDER BY COALESCE(published_at, created_at) DESC
                LIMIT 10";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($audiences);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM announcements WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }
}
