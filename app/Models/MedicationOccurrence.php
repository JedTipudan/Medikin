<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Helpers;
use PDO;

final class MedicationOccurrence
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    /**
     * Generate occurrences for a schedule across a date window using INSERT IGNORE
     * to guarantee duplicate occurrences are never created.
     */
    public function generateForSchedule(array $schedule, string $rangeStart, string $rangeEnd): int
    {
        $slots = Helpers::generateOccurrenceSlots($schedule, $rangeStart, $rangeEnd);
        if (empty($slots)) {
            return 0;
        }

        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO medication_occurrences
                (user_id, schedule_id, patient_id, medication_id, scheduled_date, scheduled_time, scheduled_at, status, is_prn)
             VALUES
                (:uid, :sid, :pid, :mid, :sdate, :stime, :sat, "scheduled", 0)'
        );

        $inserted = 0;
        foreach ($slots as $slot) {
            $stmt->execute([
                ':uid'   => (int)$schedule['user_id'],
                ':sid'   => (int)$schedule['id'],
                ':pid'   => (int)$schedule['patient_id'],
                ':mid'   => (int)$schedule['medication_id'],
                ':sdate' => $slot['scheduled_date'],
                ':stime' => $slot['scheduled_time'],
                ':sat'   => $slot['scheduled_at'],
            ]);
            $inserted += $stmt->rowCount();
        }
        return $inserted;
    }

    /**
     * Automatically mark overdue non-PRN scheduled occurrences past their grace period as 'missed'.
     */
    public function markOverdueAsMissed(int $userId): int
    {
        $stmt = $this->pdo->prepare(
            "UPDATE medication_occurrences o
             INNER JOIN medication_schedules s ON s.id = o.schedule_id
             SET o.status = 'missed'
             WHERE o.user_id = :uid
               AND o.status = 'scheduled'
               AND o.is_prn = 0
               AND TIMESTAMPADD(MINUTE, s.grace_period_minutes, o.scheduled_at) < NOW()"
        );
        $stmt->execute([':uid' => $userId]);
        return $stmt->rowCount();
    }

    public function listByDateRange(int $userId, string $startDate, string $endDate, ?int $patientId = null): array
    {
        $this->markOverdueAsMissed($userId);

        $sql = 'SELECT o.*, m.name AS medication_name, m.strength, m.prescribed_dosage, m.unit, m.form, m.reminder_mode,
                       p.full_name AS patient_name, p.avatar_color AS patient_color,
                       a.id AS activity_id, a.actual_at, a.recorded_by, a.notes AS activity_notes, a.caregiver_id
                FROM medication_occurrences o
                INNER JOIN medications m ON m.id = o.medication_id
                INNER JOIN patients p ON p.id = o.patient_id
                LEFT JOIN medication_activities a ON a.occurrence_id = o.id
                WHERE o.user_id = :uid
                  AND o.scheduled_date BETWEEN :start_d AND :end_d';
        $params = [':uid' => $userId, ':start_d' => $startDate, ':end_d' => $endDate];

        if ($patientId !== null) {
            $sql .= ' AND o.patient_id = :pid';
            $params[':pid'] = $patientId;
        }
        $sql .= ' ORDER BY o.scheduled_at ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findForUser(int $id, int $userId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM medication_occurrences WHERE id = :id AND user_id = :uid LIMIT 1');
        $stmt->execute([':id' => $id, ':uid' => $userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
