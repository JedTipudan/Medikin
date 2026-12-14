<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class MedicationActivity
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function findByOperationId(int $userId, string $operationId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM medication_activities WHERE user_id = :uid AND operation_id = :op LIMIT 1'
        );
        $stmt->execute([':uid' => $userId, ':op' => $operationId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findByOccurrenceId(int $userId, int $occurrenceId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM medication_activities WHERE user_id = :uid AND occurrence_id = :oid LIMIT 1'
        );
        $stmt->execute([':uid' => $userId, ':oid' => $occurrenceId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findForUser(int $id, int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.*, m.name AS medication_name, m.strength, m.unit, p.full_name AS patient_name,
                    c.full_name AS caregiver_name
             FROM medication_activities a
             INNER JOIN medications m ON m.id = a.medication_id
             INNER JOIN patients p ON p.id = a.patient_id
             LEFT JOIN caregivers c ON c.id = a.caregiver_id
             WHERE a.id = :id AND a.user_id = :uid
             LIMIT 1'
        );
        $stmt->execute([':id' => $id, ':uid' => $userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function create(int $userId, array $data): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO medication_activities
                (user_id, patient_id, medication_id, occurrence_id, caregiver_id, operation_id,
                 scheduled_at, actual_at, status, dosage_quantity, recorded_by, notes)
             VALUES
                (:uid, :pid, :mid, :oid, :cid, :op_id, :sched, :actual, :status, :qty, :by, :notes)'
        );
        $stmt->execute([
            ':uid'    => $userId,
            ':pid'    => (int)$data['patient_id'],
            ':mid'    => (int)$data['medication_id'],
            ':oid'    => !empty($data['occurrence_id']) ? (int)$data['occurrence_id'] : null,
            ':cid'    => !empty($data['caregiver_id']) ? (int)$data['caregiver_id'] : null,
            ':op_id'  => !empty($data['operation_id']) ? (string)$data['operation_id'] : null,
            ':sched'  => !empty($data['scheduled_at']) ? (string)$data['scheduled_at'] : null,
            ':actual' => (string)($data['actual_at'] ?? date('Y-m-d H:i:s')),
            ':status' => (string)$data['status'],
            ':qty'    => (float)($data['dosage_quantity'] ?? 1.0),
            ':by'     => trim((string)$data['recorded_by']),
            ':notes'  => $data['notes'] ?? null,
        ]);
        $id = (int)$this->pdo->lastInsertId();
        return $this->findForUser($id, $userId) ?? [];
    }

    public function updateStatus(int $id, int $userId, string $status, ?string $notes = null, ?int $caregiverId = null): ?array
    {
        $stmt = $this->pdo->prepare(
            'UPDATE medication_activities
             SET status = :status, notes = COALESCE(:notes, notes), caregiver_id = COALESCE(:cid, caregiver_id)
             WHERE id = :id AND user_id = :uid'
        );
        $stmt->execute([
            ':status' => $status,
            ':notes'  => $notes,
            ':cid'    => $caregiverId,
            ':id'     => $id,
            ':uid'    => $userId,
        ]);
        return $this->findForUser($id, $userId);
    }

    public function listHistory(int $userId, array $filters = []): array
    {
        $sql = 'SELECT a.*, m.name AS medication_name, m.strength, m.unit, m.prescribed_dosage,
                       p.full_name AS patient_name, p.avatar_color AS patient_color,
                       c.full_name AS caregiver_name,
                       (SELECT COUNT(*) FROM medication_activity_corrections corr WHERE corr.activity_id = a.id) AS corrections_count
                FROM medication_activities a
                INNER JOIN medications m ON m.id = a.medication_id
                INNER JOIN patients p ON p.id = a.patient_id
                LEFT JOIN caregivers c ON c.id = a.caregiver_id
                WHERE a.user_id = :uid';
        $params = [':uid' => $userId];

        if (!empty($filters['patient_id'])) {
            $sql .= ' AND a.patient_id = :pid';
            $params[':pid'] = (int)$filters['patient_id'];
        }
        if (!empty($filters['medication_id'])) {
            $sql .= ' AND a.medication_id = :mid';
            $params[':mid'] = (int)$filters['medication_id'];
        }
        if (!empty($filters['status']) && in_array($filters['status'], ['taken', 'given', 'skipped', 'missed'], true)) {
            $sql .= ' AND a.status = :status';
            $params[':status'] = $filters['status'];
        }
        if (!empty($filters['from'])) {
            $sql .= ' AND DATE(a.actual_at) >= :from_d';
            $params[':from_d'] = $filters['from'];
        }
        if (!empty($filters['to'])) {
            $sql .= ' AND DATE(a.actual_at) <= :to_d';
            $params[':to_d'] = $filters['to'];
        }
        if (!empty($filters['search'])) {
            $sql .= ' AND (m.name LIKE :q OR p.full_name LIKE :q2 OR a.recorded_by LIKE :q3 OR a.notes LIKE :q4)';
            $like = '%' . trim((string)$filters['search']) . '%';
            $params[':q'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
        }

        $sortDir = (strtolower((string)($filters['sort'] ?? 'desc')) === 'asc') ? 'ASC' : 'DESC';
        $sql .= " ORDER BY a.actual_at {$sortDir} LIMIT 200";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getCorrections(int $activityId, int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM medication_activity_corrections WHERE activity_id = :aid AND user_id = :uid ORDER BY created_at DESC'
        );
        $stmt->execute([':aid' => $activityId, ':uid' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
