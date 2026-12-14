<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Helpers;
use App\Core\Response;
use App\Models\Inventory;
use App\Models\MedicationActivity;
use App\Models\MedicationOccurrence;
use App\Models\MedicationSchedule;
use App\Models\Notification;
use App\Models\Patient;
use PDO;

final class ReportController
{
    public function dashboard(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $patientId = !empty($req['query']['patient_id']) ? (int)$req['query']['patient_id'] : null;
        $today = date('Y-m-d');

        // Ensure today's occurrences exist for active schedules
        $schedModel = new MedicationSchedule();
        $occModel = new MedicationOccurrence();
        foreach ($schedModel->allForUser($userId, $patientId) as $s) {
            if ((int)$s['is_active'] === 1) {
                $occModel->generateForSchedule($s, $today, $today);
            }
        }
        $occModel->markOverdueAsMissed($userId);

        $pdo = Database::getConnection();

        // Counts
        $pModel = new Patient();
        $patients = $pModel->allForUser($userId, false);

        $medSql = 'SELECT COUNT(*) FROM medications WHERE user_id = :uid AND status = "active"'
            . ($patientId ? ' AND patient_id = :pid' : '');
        $medStmt = $pdo->prepare($medSql);
        $medParams = [':uid' => $userId];
        if ($patientId) {
            $medParams[':pid'] = $patientId;
        }
        $medStmt->execute($medParams);
        $activeMeds = (int)$medStmt->fetchColumn();

        $todayOccurrences = $occModel->listByDateRange($userId, $today, $today, $patientId);

        $totalToday = 0;
        $takenGiven = 0;
        $skipped = 0;
        $missed = 0;
        $pending = 0;
        foreach ($todayOccurrences as $occ) {
            if ((int)$occ['is_prn'] === 1) {
                continue;
            }
            $totalToday++;
            match ($occ['status']) {
                'taken', 'given' => $takenGiven++,
                'skipped'        => $skipped++,
                'missed'         => $missed++,
                default          => $pending++,
            };
        }

        $actModel = new MedicationActivity();
        $recent = array_slice($actModel->listHistory($userId, $patientId ? ['patient_id' => $patientId] : []), 0, 8);

        $invModel = new Inventory();
        $lowStock = array_values(array_filter(
            $invModel->allForUser($userId, $patientId),
            static fn(array $item): bool => !empty($item['is_low_stock'])
        ));

        $notifModel = new Notification();
        $reminders = $notifModel->upcomingForUser($userId, 6);

        Response::success([
            'greeting'           => Helpers::greetingForHour((int)date('G')),
            'user_name'          => (string)$req['user']['full_name'],
            'date'               => $today,
            'date_label'         => date('l, F j'),
            'total_patients'     => count($patients),
            'active_medications' => $activeMeds,
            'today_summary'      => [
                'scheduled'         => $totalToday,
                'taken_and_given'   => $takenGiven,
                'skipped'           => $skipped,
                'missed'            => $missed,
                'pending'           => $pending,
                'adherence_percent' => Helpers::calculateAdherence($takenGiven, $totalToday),
            ],
            'today_doses'        => $todayOccurrences,
            'recent_activities'  => $recent,
            'low_stock_alerts'   => $lowStock,
            'upcoming_reminders' => $reminders,
        ]);
    }

    public function reports(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $period = (string)($req['query']['period'] ?? 'weekly'); // daily | weekly | monthly
        $patientId = !empty($req['query']['patient_id']) ? (int)$req['query']['patient_id'] : null;
        $format = strtolower((string)($req['query']['format'] ?? 'json'));

        $endDate = date('Y-m-d');
        $startDate = match ($period) {
            'daily'   => $endDate,
            'monthly' => date('Y-m-d', strtotime('-29 days')),
            default   => date('Y-m-d', strtotime('-6 days')),
        };

        $pdo = Database::getConnection();
        $params = [':uid' => $userId, ':start_d' => $startDate, ':end_d' => $endDate];
        $patientFilter = '';
        if ($patientId !== null) {
            $patientFilter = ' AND o.patient_id = :pid';
            $params[':pid'] = $patientId;
        }

        // Daily breakdown
        $dailyStmt = $pdo->prepare(
            "SELECT o.scheduled_date AS date,
                    COUNT(*) AS scheduled,
                    SUM(CASE WHEN o.status IN ('taken','given') THEN 1 ELSE 0 END) AS completed,
                    SUM(CASE WHEN o.status = 'skipped' THEN 1 ELSE 0 END) AS skipped,
                    SUM(CASE WHEN o.status = 'missed' THEN 1 ELSE 0 END) AS missed
             FROM medication_occurrences o
             WHERE o.user_id = :uid AND o.is_prn = 0
               AND o.scheduled_date BETWEEN :start_d AND :end_d {$patientFilter}
             GROUP BY o.scheduled_date
             ORDER BY o.scheduled_date ASC"
        );
        $dailyStmt->execute($params);
        $dailyRows = $dailyStmt->fetchAll(PDO::FETCH_ASSOC);

        // Per-patient breakdown
        $patStmt = $pdo->prepare(
            "SELECT p.id AS patient_id, p.full_name AS patient_name,
                    COUNT(*) AS scheduled,
                    SUM(CASE WHEN o.status IN ('taken','given') THEN 1 ELSE 0 END) AS completed,
                    SUM(CASE WHEN o.status = 'skipped' THEN 1 ELSE 0 END) AS skipped,
                    SUM(CASE WHEN o.status = 'missed' THEN 1 ELSE 0 END) AS missed
             FROM medication_occurrences o
             INNER JOIN patients p ON p.id = o.patient_id
             WHERE o.user_id = :uid AND o.is_prn = 0
               AND o.scheduled_date BETWEEN :start_d AND :end_d {$patientFilter}
             GROUP BY p.id, p.full_name"
        );
        $patStmt->execute($params);
        $patientRows = $patStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($patientRows as &$pr) {
            $pr['adherence_percent'] = Helpers::calculateAdherence((int)$pr['completed'], (int)$pr['scheduled']);
        }

        // Per-medication breakdown
        $medStmt = $pdo->prepare(
            "SELECT m.id AS medication_id, m.name AS medication_name, p.full_name AS patient_name,
                    COUNT(*) AS scheduled,
                    SUM(CASE WHEN o.status IN ('taken','given') THEN 1 ELSE 0 END) AS completed,
                    SUM(CASE WHEN o.status = 'skipped' THEN 1 ELSE 0 END) AS skipped,
                    SUM(CASE WHEN o.status = 'missed' THEN 1 ELSE 0 END) AS missed
             FROM medication_occurrences o
             INNER JOIN medications m ON m.id = o.medication_id
             INNER JOIN patients p ON p.id = o.patient_id
             WHERE o.user_id = :uid AND o.is_prn = 0
               AND o.scheduled_date BETWEEN :start_d AND :end_d {$patientFilter}
             GROUP BY m.id, m.name, p.full_name"
        );
        $medStmt->execute($params);
        $medRows = $medStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($medRows as &$mr) {
            $mr['adherence_percent'] = Helpers::calculateAdherence((int)$mr['completed'], (int)$mr['scheduled']);
        }

        $totSched = 0; $totComp = 0; $totSkip = 0; $totMiss = 0;
        foreach ($dailyRows as &$dr) {
            $s = (int)$dr['scheduled'];
            $c = (int)$dr['completed'];
            $dr['adherence_percent'] = Helpers::calculateAdherence($c, $s);
            $totSched += $s;
            $totComp += $c;
            $totSkip += (int)$dr['skipped'];
            $totMiss += (int)$dr['missed'];
        }

        if ($format === 'csv') {
            $csvRows = [];
            foreach ($medRows as $mr) {
                $csvRows[] = [
                    $mr['patient_name'],
                    $mr['medication_name'],
                    $mr['scheduled'],
                    $mr['completed'],
                    $mr['skipped'],
                    $mr['missed'],
                    $mr['adherence_percent'] . '%',
                ];
            }
            Response::csv(
                "medikin-adherence-{$period}-{$endDate}.csv",
                ['Patient', 'Medication', 'Scheduled', 'Taken/Given', 'Skipped', 'Missed', 'Adherence Estimate'],
                $csvRows
            );
        }

        Response::success([
            'period'     => $period,
            'start_date' => $startDate,
            'end_date'   => $endDate,
            'disclaimer' => 'Adherence percentages reflect recorded doses in MediKin and are not a medical diagnosis or clinical outcome assessment.',
            'totals'     => [
                'scheduled'         => $totSched,
                'completed'         => $totComp,
                'skipped'           => $totSkip,
                'missed'            => $totMiss,
                'adherence_percent' => Helpers::calculateAdherence($totComp, $totSched),
            ],
            'daily'       => $dailyRows,
            'by_patient'  => $patientRows,
            'by_medication' => $medRows,
        ]);
    }
}
