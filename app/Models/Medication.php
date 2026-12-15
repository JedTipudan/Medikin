<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class Medication
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function allForUser(int $userId, array $filters = []): array
    {
        $sql = 'SELECT m.*, p.full_name AS patient_name, p.avatar_color AS patient_color,
                       inv.available_quantity, inv.low_stock_threshold, inv.unit AS inventory_unit
                FROM medications m
                INNER JOIN patients p ON p.id = m.patient_id AND p.user_id = m.user_id
                LEFT JOIN medication_inventory inv ON inv.medication_id = m.id
                WHERE m.user_id = :uid';
        $params = [':uid' => $userId];

        if (!empty($filters['patient_id'])) {
            $sql .= ' AND m.patient_id = :pid';
            $params[':pid'] = (int)$filters['patient_id'];
        }
        if (!empty($filters['status']) && in_array($filters['status'], ['active', 'completed', 'paused', 'archived'], true)) {
            $sql .= ' AND m.status = :status';
            $params[':status'] = $filters['status'];
        }
        if (!empty($filters['reminder_mode']) && in_array($filters['reminder_mode'], ['normal', 'persistent_alarm'], true)) {
            $sql .= ' AND m.reminder_mode = :rem_mode';
            $params[':rem_mode'] = $filters['reminder_mode'];
        }
        if (!empty($filters['search'])) {
            $sql .= ' AND (m.name LIKE :q OR m.generic_name LIKE :q2 OR m.category LIKE :q3)';
            $like = '%' . trim((string)$filters['search']) . '%';
            $params[':q'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }

        $sql .= ' ORDER BY FIELD(m.status, "active", "paused", "completed", "archived"), m.name ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findForUser(int $id, int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.*, p.full_name AS patient_name
             FROM medications m
             INNER JOIN patients p ON p.id = m.patient_id AND p.user_id = m.user_id
             WHERE m.id = :id AND m.user_id = :uid
             LIMIT 1'
        );
        $stmt->execute([':id' => $id, ':uid' => $userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function create(int $userId, array $data): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO medications
                (user_id, patient_id, client_uuid, name, generic_name, category, form, strength,
                 prescribed_dosage, unit, route, instructions, start_date, end_date, prescribing_doctor, notes, status, reminder_mode)
             VALUES
                (:uid, :pid, :uuid, :name, :generic, :cat, :form, :strength,
                 :dosage, :unit, :route, :instr, :start_d, :end_d, :doc, :notes, :status, :rem_mode)'
        );
        $stmt->execute([
            ':uid'      => $userId,
            ':pid'      => (int)$data['patient_id'],
            ':uuid'     => $data['client_uuid'] ?? null,
            ':name'     => trim((string)$data['name']),
            ':generic'  => $data['generic_name'] ?? null,
            ':cat'      => $data['category'] ?? null,
            ':form'     => trim((string)($data['form'] ?? 'Tablet')) ?: 'Tablet',
            ':strength' => $data['strength'] ?? null,
            ':dosage'   => (float)($data['prescribed_dosage'] ?? 1.0),
            ':unit'     => trim((string)($data['unit'] ?? 'tablet')) ?: 'tablet',
            ':route'    => trim((string)($data['route'] ?? 'Oral')) ?: 'Oral',
            ':instr'    => $data['instructions'] ?? null,
            ':start_d'  => !empty($data['start_date']) ? $data['start_date'] : date('Y-m-d'),
            ':end_d'    => !empty($data['end_date']) ? $data['end_date'] : null,
            ':doc'      => $data['prescribing_doctor'] ?? null,
            ':notes'    => $data['notes'] ?? null,
            ':status'   => in_array((string)($data['status'] ?? 'active'), ['active', 'completed', 'paused', 'archived'], true)
                ? (string)($data['status'] ?? 'active') : 'active',
            ':rem_mode' => in_array((string)($data['reminder_mode'] ?? 'normal'), ['normal', 'persistent_alarm'], true)
                ? (string)($data['reminder_mode'] ?? 'normal') : 'normal',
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
            'UPDATE medications SET
                patient_id = :pid,
                name = :name,
                generic_name = :generic,
                category = :cat,
                form = :form,
                strength = :strength,
                prescribed_dosage = :dosage,
                unit = :unit,
                route = :route,
                instructions = :instr,
                start_date = :start_d,
                end_date = :end_d,
                prescribing_doctor = :doc,
                notes = :notes,
                status = :status,
                reminder_mode = :rem_mode
             WHERE id = :id AND user_id = :uid'
        );
        $stmt->execute([
            ':pid'      => (int)($data['patient_id'] ?? $existing['patient_id']),
            ':name'     => trim((string)($data['name'] ?? $existing['name'])),
            ':generic'  => array_key_exists('generic_name', $data) ? $data['generic_name'] : $existing['generic_name'],
            ':cat'      => array_key_exists('category', $data) ? $data['category'] : $existing['category'],
            ':form'     => trim((string)($data['form'] ?? $existing['form'])),
            ':strength' => array_key_exists('strength', $data) ? $data['strength'] : $existing['strength'],
            ':dosage'   => isset($data['prescribed_dosage']) ? (float)$data['prescribed_dosage'] : (float)$existing['prescribed_dosage'],
            ':unit'     => trim((string)($data['unit'] ?? $existing['unit'])),
            ':route'    => trim((string)($data['route'] ?? $existing['route'])),
            ':instr'    => array_key_exists('instructions', $data) ? $data['instructions'] : $existing['instructions'],
            ':start_d'  => array_key_exists('start_date', $data) ? ($data['start_date'] ?: null) : $existing['start_date'],
            ':end_d'    => array_key_exists('end_date', $data) ? ($data['end_date'] ?: null) : $existing['end_date'],
            ':doc'      => array_key_exists('prescribing_doctor', $data) ? $data['prescribing_doctor'] : $existing['prescribing_doctor'],
            ':notes'    => array_key_exists('notes', $data) ? $data['notes'] : $existing['notes'],
            ':status'   => isset($data['status']) && in_array($data['status'], ['active', 'completed', 'paused', 'archived'], true)
                ? $data['status'] : $existing['status'],
            ':rem_mode' => isset($data['reminder_mode']) && in_array($data['reminder_mode'], ['normal', 'persistent_alarm'], true)
                ? $data['reminder_mode'] : ($existing['reminder_mode'] ?? 'normal'),
            ':id'       => $id,
            ':uid'      => $userId,
        ]);
        return $this->findForUser($id, $userId);
    }

    public function delete(int $id, int $userId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM medications WHERE id = :id AND user_id = :uid');
        $stmt->execute([':id' => $id, ':uid' => $userId]);
        return $stmt->rowCount() > 0;
    }
}
