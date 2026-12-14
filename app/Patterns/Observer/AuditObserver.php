<?php
declare(strict_types=1);

namespace App\Patterns\Observer;

use App\Core\Database;

/**
 * Concrete Observer #4: AuditObserver
 * Records an immutable audit trail entry in synchronization_logs for every medication activity event.
 */
final class AuditObserver implements ActivityObserverInterface
{
    public function update(ActivityEvent $event): void
    {
        $pdo = Database::getConnection();
        $activity = $event->activity;

        $details = [
            'event'           => $event->eventName,
            'patient_id'      => (int)$activity['patient_id'],
            'medication_id'   => (int)$activity['medication_id'],
            'status'          => (string)$activity['status'],
            'previous_status' => $event->previousStatus,
            'recorded_by'     => (string)($activity['recorded_by'] ?? ''),
            'recorded_at'     => (string)($activity['actual_at'] ?? date('Y-m-d H:i:s')),
        ];

        $stmt = $pdo->prepare(
            "INSERT INTO synchronization_logs
                (user_id, operation_id, platform, entity_type, entity_id, action, status, details)
             VALUES (:uid, :op_id, :platform, 'medication_activity', :eid, :action, 'audit', :details)"
        );
        $stmt->execute([
            ':uid'      => $event->userId,
            ':op_id'    => $activity['operation_id'] ?? null,
            ':platform' => in_array($event->platform, ['web', 'android'], true) ? $event->platform : 'web',
            ':eid'      => (int)$activity['id'],
            ':action'   => $event->eventName,
            ':details'  => json_encode($details, JSON_UNESCAPED_UNICODE),
        ]);
    }
}
