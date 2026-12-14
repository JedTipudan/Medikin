<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Helpers;
use App\Core\Response;
use App\Core\SystemLogger;
use App\Core\Validator;
use App\Models\Caregiver;
use App\Models\Medication;
use App\Models\MedicationActivity;
use App\Models\MedicationOccurrence;
use App\Patterns\Observer\ActivityEvent;
use App\Patterns\Observer\MedicationActivitySubject;

/**
 * Records and corrects medication activities (Taken, Given, Skipped, Missed).
 * Actively executes PATTERN 3 (Observer) inside a MySQL transaction so
 * InventoryObserver, DashboardObserver, ActivityHistoryObserver, and AuditObserver
 * remain consistent and decoupled from controller logic.
 */
final class ActivityController
{
    private MedicationActivity $activities;
    private Medication $medications;
    private MedicationOccurrence $occurrences;

    public function __construct()
    {
        $this->activities = new MedicationActivity();
        $this->medications = new Medication();
        $this->occurrences = new MedicationOccurrence();
    }

    public function index(array $req): void
    {
        $list = $this->activities->listHistory((int)$req['user']['id'], $req['query']);
        Response::success($list);
    }

    public function store(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $body = $req['body'];

        $errors = Validator::requireFields($body, ['medication_id', 'status']);
        $validStatuses = ['taken', 'given', 'skipped', 'missed'];
        if (!empty($body['status']) && !Validator::inEnum((string)$body['status'], $validStatuses)) {
            $errors['status'] = 'Status must be taken, given, skipped, or missed.';
        }
        if (!empty($errors)) {
            Response::error('Validation failed.', 422, $errors);
        }

        // Idempotency check for offline synchronization (prevents duplicates)
        $operationId = !empty($body['operation_id']) ? trim((string)$body['operation_id']) : Helpers::uuidV4();
        $existingOp = $this->activities->findByOperationId($userId, $operationId);
        if ($existingOp) {
            Response::success($existingOp, 'Activity already synchronized (duplicate prevented).', 200);
        }

        // Ownership validation on medication
        $med = $this->medications->findForUser((int)$body['medication_id'], $userId);
        if (!$med) {
            Response::error('Medication not found or unauthorized.', 403);
        }

        $occurrenceId = !empty($body['occurrence_id']) ? (int)$body['occurrence_id'] : null;
        $scheduledAt = $body['scheduled_at'] ?? null;

        if ($occurrenceId !== null) {
            $occ = $this->occurrences->findForUser($occurrenceId, $userId);
            if (!$occ) {
                Response::error('Medication occurrence not found or unauthorized.', 403);
            }
            $existingOccAct = $this->activities->findByOccurrenceId($userId, $occurrenceId);
            if ($existingOccAct) {
                Response::error('An activity has already been recorded for this scheduled dose. Use PUT to record a correction.', 409);
            }
            $scheduledAt = $occ['scheduled_at'];
        }

        // Optional caregiver validation for GIVEN status
        $caregiverId = !empty($body['caregiver_id']) ? (int)$body['caregiver_id'] : null;
        if ($caregiverId !== null) {
            $cgModel = new Caregiver();
            if (!$cgModel->findForUser($caregiverId, $userId)) {
                Response::error('Selected caregiver is unauthorized.', 403);
            }
        }

        $status = (string)$body['status'];
        $dosageQty = in_array($status, ['taken', 'given'], true)
            ? (float)($body['dosage_quantity'] ?? $med['prescribed_dosage'] ?? 1.0)
            : 0.0;

        $recordedBy = !empty($body['recorded_by'])
            ? trim((string)$body['recorded_by'])
            : (string)($req['user']['full_name'] ?? 'User');

        $platform = in_array($req['platform'] ?? 'web', ['web', 'android'], true) ? $req['platform'] : 'web';

        // Atomic transaction: insert activity + notify all attached observers
        $activity = Database::transaction(function () use (
            $userId, $med, $occurrenceId, $caregiverId, $operationId,
            $scheduledAt, $body, $status, $dosageQty, $recordedBy, $platform
        ): array {
            $created = $this->activities->create($userId, [
                'patient_id'      => (int)$med['patient_id'],
                'medication_id'   => (int)$med['id'],
                'occurrence_id'   => $occurrenceId,
                'caregiver_id'    => $caregiverId,
                'operation_id'    => $operationId,
                'scheduled_at'    => $scheduledAt,
                'actual_at'       => !empty($body['actual_at']) ? (string)$body['actual_at'] : date('Y-m-d H:i:s'),
                'status'          => $status,
                'dosage_quantity' => $dosageQty,
                'recorded_by'     => $recordedBy,
                'notes'           => $body['notes'] ?? null,
            ]);

            $eventName = match ($status) {
                'taken'   => 'MedicationTaken',
                'given'   => 'MedicationGiven',
                'skipped' => 'MedicationSkipped',
                'missed'  => 'MedicationMissed',
                default   => 'MedicationActivityRecorded',
            };

            // PATTERN 3: OBSERVER — dispatch event to Inventory, Dashboard, History, Audit observers
            $subject = MedicationActivitySubject::createDefault();
            $subject->notify(new ActivityEvent(
                eventName: $eventName,
                userId: $userId,
                activity: $created,
                medication: $med,
                previousStatus: null,
                correctionReason: null,
                platform: $platform
            ));

            return $created;
        });

        // Privacy-safe system log (never records medication name, dosage, or specific status details)
        SystemLogger::log('activity_recorded', 'medication', 'User recorded a medication activity', 'success', $userId, (string)($req['user']['role'] ?? 'user'), 'medication_activity', (int)($activity['id'] ?? 0));

        Response::success($activity, 'Medication activity recorded.', 201);
    }

    public function update(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $id = (int)($req['params']['id'] ?? 0);
        $body = $req['body'];

        $existing = $this->activities->findForUser($id, $userId);
        if (!$existing) {
            Response::error('Medication activity not found.', 404);
        }

        $newStatus = (string)($body['status'] ?? $existing['status']);
        if (!Validator::inEnum($newStatus, ['taken', 'given', 'skipped', 'missed'])) {
            Response::error('Invalid activity status.', 422);
        }

        $med = $this->medications->findForUser((int)$existing['medication_id'], $userId) ?? [];
        $reason = trim((string)($body['correction_reason'] ?? 'Updated by user'));
        $platform = in_array($req['platform'] ?? 'web', ['web', 'android'], true) ? $req['platform'] : 'web';

        $updated = Database::transaction(function () use ($id, $userId, $newStatus, $body, $existing, $med, $reason, $platform): array {
            $saved = $this->activities->updateStatus(
                $id,
                $userId,
                $newStatus,
                $body['notes'] ?? null,
                isset($body['caregiver_id']) ? (int)$body['caregiver_id'] : null
            );

            $subject = MedicationActivitySubject::createDefault();
            $subject->notify(new ActivityEvent(
                eventName: 'MedicationActivityCorrected',
                userId: $userId,
                activity: $saved,
                medication: $med,
                previousStatus: (string)$existing['status'],
                correctionReason: $reason,
                platform: $platform
            ));

            return $saved;
        });

        Response::success($updated, 'Medication activity updated with audit trail.');
    }
}
