<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Core\SystemLogger;
use App\Core\Validator;
use App\Models\Medication;
use App\Models\MedicationOccurrence;
use App\Models\MedicationSchedule;
use App\Patterns\FactoryMethod\NotificationFactory;

/**
 * Manages medication schedules, occurrence generation, and platform reminders.
 * Actively uses PATTERN 1 (Factory Method) and PATTERN 2 (Adapter) when scheduling reminders.
 */
final class ScheduleController
{
    private MedicationSchedule $schedules;
    private MedicationOccurrence $occurrences;
    private Medication $medications;

    public function __construct()
    {
        $this->schedules = new MedicationSchedule();
        $this->occurrences = new MedicationOccurrence();
        $this->medications = new Medication();
    }

    public function index(array $req): void
    {
        $patientId = !empty($req['query']['patient_id']) ? (int)$req['query']['patient_id'] : null;
        $list = $this->schedules->allForUser((int)$req['user']['id'], $patientId);
        Response::success($list);
    }

    public function store(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $body = $req['body'];
        $errors = Validator::requireFields($body, ['medication_id', 'repeat_pattern', 'start_date']);

        $validPatterns = ['once_daily', 'multiple_daily', 'weekdays', 'custom_times', 'interval_hours', 'specific_dates', 'prn'];
        if (!empty($body['repeat_pattern']) && !Validator::inEnum((string)$body['repeat_pattern'], $validPatterns)) {
            $errors['repeat_pattern'] = 'Invalid repeat pattern.';
        }
        if (!empty($body['start_date']) && !Validator::validDate((string)$body['start_date'])) {
            $errors['start_date'] = 'Start date must be YYYY-MM-DD.';
        }
        if (($body['repeat_pattern'] ?? '') !== 'prn' && empty($body['scheduled_times'])) {
            $errors['scheduled_times'] = 'At least one scheduled time is required for non-PRN schedules.';
        }
        if (($body['repeat_pattern'] ?? '') === 'once_daily' && is_array($body['scheduled_times'] ?? null) && count($body['scheduled_times']) > 1) {
            $body['scheduled_times'] = [reset($body['scheduled_times'])];
        }
        if (($body['repeat_pattern'] ?? '') === 'weekdays' && empty($body['selected_weekdays'])) {
            $body['selected_weekdays'] = [1, 2, 3, 4, 5];
        }
        if (!empty($errors)) {
            Response::error('Validation failed.', 422, $errors);
        }

        // Verify ownership of medication
        $med = $this->medications->findForUser((int)$body['medication_id'], $userId);
        if (!$med) {
            Response::error('Medication not found or unauthorized.', 403);
        }
        $body['patient_id'] = (int)$med['patient_id'];

        $schedule = $this->schedules->create($userId, $body);

        // Generate 14 days of occurrences from today
        $rangeStart = date('Y-m-d');
        $rangeEnd = date('Y-m-d', strtotime('+14 days'));
        $generatedCount = $this->occurrences->generateForSchedule($schedule, $rangeStart, $rangeEnd);

        // PATTERN 1 (Factory Method) + PATTERN 2 (Adapter):
        // Schedule a reminder for the next upcoming slot using the platform-appropriate notification object.
        $scheduledReminder = null;
        if (!empty($schedule['reminder_enabled']) && $schedule['repeat_pattern'] !== 'prn' && !empty($schedule['scheduled_times'][0])) {
            $platform = in_array($req['platform'] ?? 'web', ['web', 'android'], true) ? $req['platform'] : 'web';
            $notifier = NotificationFactory::createNotification($platform);
            $nextTime = $schedule['scheduled_times'][0];
            $scheduledFor = date('Y-m-d') . ' ' . (strlen($nextTime) === 5 ? $nextTime . ':00' : $nextTime);
            $scheduledReminder = $notifier->scheduleNotification([
                'user_id'       => $userId,
                'patient_id'    => (int)$med['patient_id'],
                'medication_id' => (int)$med['id'],
                'patient_name'  => $med['patient_name'],
                'medication'    => $med,
                'scheduled_for' => $scheduledFor,
            ]);
        }

        // Privacy-safe system log (never records medication names or dosage times)
        SystemLogger::log('schedule_created', 'medication', 'User created a medication schedule', 'success', $userId, (string)($req['user']['role'] ?? 'user'), 'schedule', (int)($schedule['id'] ?? 0));

        Response::success([
            'schedule'             => $schedule,
            'occurrences_created'  => $generatedCount,
            'reminder'             => $scheduledReminder,
        ], 'Medication schedule created.', 201);
    }

    public function update(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $id = (int)($req['params']['id'] ?? 0);
        $updated = $this->schedules->update($id, $userId, $req['body']);
        if (!$updated) {
            Response::error('Schedule not found.', 404);
        }

        // Refresh upcoming occurrences for next 14 days
        $this->occurrences->generateForSchedule($updated, date('Y-m-d'), date('Y-m-d', strtotime('+14 days')));
        Response::success($updated, 'Schedule updated.');
    }

    public function destroy(array $req): void
    {
        $id = (int)($req['params']['id'] ?? 0);
        $ok = $this->schedules->delete($id, (int)$req['user']['id']);
        if (!$ok) {
            Response::error('Schedule not found.', 404);
        }
        Response::success(null, 'Schedule deleted.');
    }
}
