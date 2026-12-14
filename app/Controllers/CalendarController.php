<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Models\MedicationOccurrence;
use App\Models\MedicationSchedule;

final class CalendarController
{
    private MedicationOccurrence $occurrences;
    private MedicationSchedule $schedules;

    public function __construct()
    {
        $this->occurrences = new MedicationOccurrence();
        $this->schedules = new MedicationSchedule();
    }

    public function index(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $view = (string)($req['query']['view'] ?? 'month'); // day | week | month
        $date = (string)($req['query']['date'] ?? date('Y-m-d'));
        $patientId = !empty($req['query']['patient_id']) ? (int)$req['query']['patient_id'] : null;

        $ts = strtotime($date) ?: time();
        if ($view === 'day') {
            $start = date('Y-m-d', $ts);
            $end = $start;
        } elseif ($view === 'week') {
            $start = date('Y-m-d', strtotime('sunday this week -7 days', $ts));
            if (date('w', $ts) === '0') {
                $start = date('Y-m-d', $ts);
            }
            $end = date('Y-m-d', strtotime($start . ' +6 days'));
        } else {
            $start = date('Y-m-01', $ts);
            $end = date('Y-m-t', $ts);
        }

        // Ensure occurrences are materialized for active schedules within the requested window
        $activeSchedules = $this->schedules->allForUser($userId, $patientId);
        foreach ($activeSchedules as $sched) {
            if ((int)$sched['is_active'] === 1) {
                $this->occurrences->generateForSchedule($sched, $start, $end);
            }
        }

        $items = $this->occurrences->listByDateRange($userId, $start, $end, $patientId);

        // Group day summaries for calendar dot indicators (All recorded / In progress / Missed)
        $byDate = [];
        foreach ($items as $item) {
            $d = $item['scheduled_date'];
            if (!isset($byDate[$d])) {
                $byDate[$d] = ['total' => 0, 'recorded' => 0, 'missed' => 0, 'pending' => 0, 'state' => 'none'];
            }
            $byDate[$d]['total']++;
            if (in_array($item['status'], ['taken', 'given', 'skipped'], true)) {
                $byDate[$d]['recorded']++;
            } elseif ($item['status'] === 'missed') {
                $byDate[$d]['missed']++;
            } else {
                $byDate[$d]['pending']++;
            }
        }
        foreach ($byDate as &$day) {
            if ($day['missed'] > 0) {
                $day['state'] = 'missed';
            } elseif ($day['pending'] > 0) {
                $day['state'] = 'in_progress';
            } elseif ($day['recorded'] > 0) {
                $day['state'] = 'all_recorded';
            }
        }

        Response::success([
            'view'        => $view,
            'start_date'  => $start,
            'end_date'    => $end,
            'day_summary' => $byDate,
            'occurrences' => $items,
        ]);
    }
}
