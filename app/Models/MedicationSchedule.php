<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class MedicationSchedule
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function allForUser(int $userId, ?int $patientId = null): array
    {
        $sql = 'SELECT s.*, m.name AS medication_name, m.strength, m.prescribed_dosage, m.unit, p.full_name AS patient_name
                FROM medication_schedules s
                INNER JOIN medications m ON m.id = s.medication_id
                INNER JOIN patients p ON p.id = s.patient_id
                WHERE s.user_id = :uid';
        $params = [':uid' => $userId];
        if ($patientId !== null) {
            $sql .= ' AND s.patient_id = :pid';
            $params[':pid'] = $patientId;
        }
        $sql .= ' ORDER BY s.is_active DESC, s.created_at DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['scheduled_times']   = json_decode((string)$row['scheduled_times'], true) ?: [];
            $row['selected_weekdays'] = json_decode((string)($row['selected_weekdays'] ?? '[]'), true) ?: [];
            $row['specific_dates']    = json_decode((string)($row['specific_dates'] ?? '[]'), true) ?: [];
        }
        return $rows;
    }

    public function findForUser(int $id, int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT s.*, m.name AS medication_name, m.prescribed_dosage, m.unit, p.full_name AS patient_name
             FROM medication_schedules s
             INNER JOIN medications m ON m.id = s.medication_id
             INNER JOIN patients p ON p.id = s.patient_id
             WHERE s.id = :id AND s.user_id = :uid
             LIMIT 1'
        );
        $stmt->execute([':id' => $id, ':uid' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $row['scheduled_times']   = json_decode((string)$row['scheduled_times'], true) ?: [];
        $row['selected_weekdays'] = json_decode((string)($row['selected_weekdays'] ?? '[]'), true) ?: [];
        $row['specific_dates']    = json_decode((string)($row['specific_dates'] ?? '[]'), true) ?: [];
        return $row;
    }

    public function create(int $userId, array $data): array
    {
        $times = is_array($data['scheduled_times'] ?? null) ? array_values($data['scheduled_times']) : [];
        $weekdays = is_array($data['selected_weekdays'] ?? null) ? array_values($data['selected_weekdays']) : null;
        $specificDates = is_array($data['specific_dates'] ?? null) ? array_values($data['specific_dates']) : null;

        $stmt = $this->pdo->prepare(
            'INSERT INTO medication_schedules
                (user_id, patient_id, medication_id, client_uuid, repeat_pattern, scheduled_times,
                 selected_weekdays, interval_hours, specific_dates, start_date, end_date, instructions,
                 reminder_enabled, reminder_minutes_before, grace_period_minutes, is_active)
             VALUES
                (:uid, :pid, :mid, :uuid, :pattern, :times, :weekdays, :interval_h, :spec_dates,
                 :start_d, :end_d, :instr, :rem_en, :rem_min, :grace, :active)'
        );
        $stmt->execute([
            ':uid'        => $userId,
            ':pid'        => (int)$data['patient_id'],
            ':mid'        => (int)$data['medication_id'],
            ':uuid'       => $data['client_uuid'] ?? null,
            ':pattern'    => (string)($data['repeat_pattern'] ?? 'once_daily'),
            ':times'      => json_encode($times),
            ':weekdays'   => $weekdays !== null ? json_encode($weekdays) : null,
            ':interval_h' => !empty($data['interval_hours']) ? (int)$data['interval_hours'] : null,
            ':spec_dates' => $specificDates !== null ? json_encode($specificDates) : null,
            ':start_d'    => (string)($data['start_date'] ?? date('Y-m-d')),
            ':end_d'      => !empty($data['end_date']) ? $data['end_date'] : null,
            ':instr'      => $data['instructions'] ?? null,
            ':rem_en'     => isset($data['reminder_enabled']) ? (int)(bool)$data['reminder_enabled'] : 1,
            ':rem_min'    => (int)($data['reminder_minutes_before'] ?? 0),
            ':grace'      => (int)($data['grace_period_minutes'] ?? 60),
            ':active'     => isset($data['is_active']) ? (int)(bool)$data['is_active'] : 1,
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

        $times = isset($data['scheduled_times']) && is_array($data['scheduled_times'])
            ? array_values($data['scheduled_times']) : $existing['scheduled_times'];
        $weekdays = array_key_exists('selected_weekdays', $data)
            ? (is_array($data['selected_weekdays']) ? array_values($data['selected_weekdays']) : null)
            : $existing['selected_weekdays'];
        $specDates = array_key_exists('specific_dates', $data)
            ? (is_array($data['specific_dates']) ? array_values($data['specific_dates']) : null)
            : $existing['specific_dates'];

        $stmt = $this->pdo->prepare(
            'UPDATE medication_schedules SET
                repeat_pattern = :pattern,
                scheduled_times = :times,
                selected_weekdays = :weekdays,
                interval_hours = :interval_h,
                specific_dates = :spec_dates,
                start_date = :start_d,
                end_date = :end_d,
                instructions = :instr,
                reminder_enabled = :rem_en,
                reminder_minutes_before = :rem_min,
                grace_period_minutes = :grace,
                is_active = :active
             WHERE id = :id AND user_id = :uid'
        );
        $stmt->execute([
            ':pattern'    => (string)($data['repeat_pattern'] ?? $existing['repeat_pattern']),
            ':times'      => json_encode($times),
            ':weekdays'   => $weekdays !== null ? json_encode($weekdays) : null,
            ':interval_h' => array_key_exists('interval_hours', $data) ? ($data['interval_hours'] ? (int)$data['interval_hours'] : null) : $existing['interval_hours'],
            ':spec_dates' => $specDates !== null ? json_encode($specDates) : null,
            ':start_d'    => (string)($data['start_date'] ?? $existing['start_date']),
            ':end_d'      => array_key_exists('end_date', $data) ? ($data['end_date'] ?: null) : $existing['end_date'],
            ':instr'      => array_key_exists('instructions', $data) ? $data['instructions'] : $existing['instructions'],
            ':rem_en'     => isset($data['reminder_enabled']) ? (int)(bool)$data['reminder_enabled'] : (int)$existing['reminder_enabled'],
            ':rem_min'    => isset($data['reminder_minutes_before']) ? (int)$data['reminder_minutes_before'] : (int)$existing['reminder_minutes_before'],
            ':grace'      => isset($data['grace_period_minutes']) ? (int)$data['grace_period_minutes'] : (int)$existing['grace_period_minutes'],
            ':active'     => isset($data['is_active']) ? (int)(bool)$data['is_active'] : (int)$existing['is_active'],
            ':id'         => $id,
            ':uid'        => $userId,
        ]);
        return $this->findForUser($id, $userId);
    }

    public function delete(int $id, int $userId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM medication_schedules WHERE id = :id AND user_id = :uid');
        $stmt->execute([':id' => $id, ':uid' => $userId]);
        return $stmt->rowCount() > 0;
    }
}
