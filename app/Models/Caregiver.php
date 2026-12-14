<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class Caregiver
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function allForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.*,
                    GROUP_CONCAT(DISTINCT p.id ORDER BY p.id SEPARATOR ",") AS assigned_patient_ids,
                    GROUP_CONCAT(DISTINCT p.full_name ORDER BY p.full_name SEPARATOR ", ") AS assigned_patient_names
             FROM caregivers c
             LEFT JOIN patient_caregivers pc ON pc.caregiver_id = c.id
             LEFT JOIN patients p ON p.id = pc.patient_id
             WHERE c.user_id = :uid
             GROUP BY c.id
             ORDER BY c.status ASC, c.full_name ASC'
        );
        $stmt->execute([':uid' => $userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['assigned_patient_ids'] = !empty($r['assigned_patient_ids'])
                ? array_map('intval', explode(',', (string)$r['assigned_patient_ids']))
                : [];
        }
        return $rows;
    }

    public function findForUser(int $id, int $userId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM caregivers WHERE id = :id AND user_id = :uid LIMIT 1');
        $stmt->execute([':id' => $id, ':uid' => $userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function create(int $userId, array $data): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO caregivers (user_id, client_uuid, full_name, relationship, contact_info, status, notes)
             VALUES (:uid, :uuid, :name, :rel, :contact, :status, :notes)'
        );
        $stmt->execute([
            ':uid'     => $userId,
            ':uuid'    => $data['client_uuid'] ?? null,
            ':name'    => trim((string)$data['full_name']),
            ':rel'     => trim((string)($data['relationship'] ?? 'Family')) ?: 'Family',
            ':contact' => $data['contact_info'] ?? null,
            ':status'  => in_array((string)($data['status'] ?? 'active'), ['active', 'inactive'], true) ? (string)($data['status'] ?? 'active') : 'active',
            ':notes'   => $data['notes'] ?? null,
        ]);
        $id = (int)$this->pdo->lastInsertId();

        if (!empty($data['assigned_patient_ids']) && is_array($data['assigned_patient_ids'])) {
            $this->syncPatients($id, $userId, $data['assigned_patient_ids']);
        }
        return $this->findForUser($id, $userId) ?? [];
    }

    public function update(int $id, int $userId, array $data): ?array
    {
        $existing = $this->findForUser($id, $userId);
        if (!$existing) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'UPDATE caregivers SET full_name = :name, relationship = :rel, contact_info = :contact, status = :status, notes = :notes
             WHERE id = :id AND user_id = :uid'
        );
        $stmt->execute([
            ':name'    => trim((string)($data['full_name'] ?? $existing['full_name'])),
            ':rel'     => trim((string)($data['relationship'] ?? $existing['relationship'])),
            ':contact' => array_key_exists('contact_info', $data) ? $data['contact_info'] : $existing['contact_info'],
            ':status'  => isset($data['status']) && in_array($data['status'], ['active', 'inactive'], true) ? $data['status'] : $existing['status'],
            ':notes'   => array_key_exists('notes', $data) ? $data['notes'] : $existing['notes'],
            ':id'      => $id,
            ':uid'     => $userId,
        ]);

        if (isset($data['assigned_patient_ids']) && is_array($data['assigned_patient_ids'])) {
            $this->syncPatients($id, $userId, $data['assigned_patient_ids']);
        }
        return $this->findForUser($id, $userId);
    }

    public function delete(int $id, int $userId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM caregivers WHERE id = :id AND user_id = :uid');
        $stmt->execute([':id' => $id, ':uid' => $userId]);
        return $stmt->rowCount() > 0;
    }

    private function syncPatients(int $caregiverId, int $userId, array $patientIds): void
    {
        $del = $this->pdo->prepare('DELETE FROM patient_caregivers WHERE caregiver_id = :cid');
        $del->execute([':cid' => $caregiverId]);

        $check = $this->pdo->prepare('SELECT id FROM patients WHERE id = :pid AND user_id = :uid LIMIT 1');
        $ins = $this->pdo->prepare('INSERT IGNORE INTO patient_caregivers (patient_id, caregiver_id) VALUES (:pid, :cid)');

        foreach ($patientIds as $pid) {
            $pidInt = (int)$pid;
            $check->execute([':pid' => $pidInt, ':uid' => $userId]);
            if ($check->fetchColumn()) {
                $ins->execute([':pid' => $pidInt, ':cid' => $caregiverId]);
            }
        }
    }
}
