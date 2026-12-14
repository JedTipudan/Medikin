<?php
declare(strict_types=1);

namespace App\Patterns\Observer;

use App\Core\Database;

/**
 * Concrete Observer #3: ActivityHistoryObserver
 * Preserves historical activity corrections in medication_activity_corrections
 * whenever an existing activity status is changed.
 */
final class ActivityHistoryObserver implements ActivityObserverInterface
{
    public function update(ActivityEvent $event): void
    {
        if ($event->previousStatus === null) {
            return;
        }

        $newStatus = (string)$event->activity['status'];
        if ($event->previousStatus === $newStatus) {
            return;
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO medication_activity_corrections
                (activity_id, user_id, previous_status, new_status, reason, corrected_by)
             VALUES (:aid, :uid, :prev, :new_st, :reason, :by)'
        );
        $stmt->execute([
            ':aid'    => (int)$event->activity['id'],
            ':uid'    => $event->userId,
            ':prev'   => $event->previousStatus,
            ':new_st' => $newStatus,
            ':reason' => $event->correctionReason ?: 'Status corrected by user',
            ':by'     => (string)($event->activity['recorded_by'] ?? 'User'),
        ]);
    }
}
