<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class Patient
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function allForUser(int $userId, bool $includeArchived = false): array
    {
        $sql = 'SELECT p.*,
                    (SELECT COUNT(*) FROM medications m WHERE m.patient_id = p.id AND m.status = "active") AS active_medications_count
                FROM patients p
                WHERE p.user_id = :uid';
        if (!$includeArchived) {
            $sql .= ' AND p.is_archived = 0';
        }
        $sql .= ' ORDER BY p.is_archived ASC, p.created_at ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findForUser(int $id, int $userId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM patients WHERE id = :id AND user_id = :uid LIMIT 1');
        $stmt->execute([':id' => $id, ':uid' => $userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function create(int $userId, array $data): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO patients
                (user_id, client_uuid, full_name, avatar_color, avatar_url, date_of_birth, gender, relationship, emergency_contact, notes)
             VALUES
                (:uid, :uuid, :name, :color, :avatar, :dob, :gender, :rel, :ec, :notes)'
        );
        $stmt->execute([
            ':uid'    => $userId,
            ':uuid'   => $data['client_uuid'] ?? null,
            ':name'   => trim((string)$data['full_name']),
            ':color'  => (string)($data['avatar_color'] ?? '#0F766E'),
            ':avatar' => $data['avatar_url'] ?? null,
            ':dob'    => !empty($data['date_of_birth']) ? $data['date_of_birth'] : null,
            ':gender' => in_array((string)($data['gender'] ?? ''), ['female', 'male', 'non_binary', 'prefer_not_to_say', ''], true) ? (string)($data['gender'] ?? '') : '',
            ':rel'    => trim((string)($data['relationship'] ?? 'Self')) ?: 'Self',
            ':ec'     => $data['emergency_contact'] ?? null,
            ':notes'  => $data['notes'] ?? null,
        ]);
        $id = (int)$this->pdo->lastInsertId();
        return $this->findForUser($id, $userId) ?? [];
    }

    public function update(int $id, int $userId, array $data): ?array
    {
        $existing = $this->findForUser($id, $userId);
        if (!$existing) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE patients SET
                full_name = :name,
                avatar_color = :color,
                avatar_url = :avatar,
                date_of_birth = :dob,
                gender = :gender,
                relationship = :rel,
                emergency_contact = :ec,
                notes = :notes,
                is_archived = :archived
             WHERE id = :id AND user_id = :uid'
        );
        $stmt->execute([
            ':name'     => trim((string)($data['full_name'] ?? $existing['full_name'])),
            ':color'    => (string)($data['avatar_color'] ?? $existing['avatar_color']),
            ':avatar'   => array_key_exists('avatar_url', $data) ? $data['avatar_url'] : $existing['avatar_url'],
            ':dob'      => array_key_exists('date_of_birth', $data) ? ($data['date_of_birth'] ?: null) : $existing['date_of_birth'],
            ':gender'   => array_key_exists('gender', $data) ? (string)$data['gender'] : $existing['gender'],
            ':rel'      => trim((string)($data['relationship'] ?? $existing['relationship'])),
            ':ec'       => array_key_exists('emergency_contact', $data) ? $data['emergency_contact'] : $existing['emergency_contact'],
            ':notes'    => array_key_exists('notes', $data) ? $data['notes'] : $existing['notes'],
            ':archived' => isset($data['is_archived']) ? (int)(bool)$data['is_archived'] : (int)$existing['is_archived'],
            ':id'       => $id,
            ':uid'      => $userId,
        ]);
        return $this->findForUser($id, $userId);
    }

    public function setArchived(int $id, int $userId, bool $archived): bool
    {
        $stmt = $this->pdo->prepare('UPDATE patients SET is_archived = :arch WHERE id = :id AND user_id = :uid');
        $stmt->execute([':arch' => $archived ? 1 : 0, ':id' => $id, ':uid' => $userId]);
        return $stmt->rowCount() > 0;
    }

    public function delete(int $id, int $userId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM patients WHERE id = :id AND user_id = :uid');
        $stmt->execute([':id' => $id, ':uid' => $userId]);
        return $stmt->rowCount() > 0;
    }
}
