<?php
declare(strict_types=1);

namespace App\Patterns\Observer;

use App\Core\Database;
use App\Patterns\FactoryMethod\NotificationFactory;
use PDO;

/**
 * Concrete Observer #1: InventoryObserver
 * Decrements medication stock ONLY for 'taken' and 'given' activities using the actual dosage quantity.
 * Never automatically deducts stock for 'skipped' or 'missed'.
 * Handles status corrections cleanly and triggers a low-stock alert via NotificationFactory.
 */
final class InventoryObserver implements ActivityObserverInterface
{
    public function update(ActivityEvent $event): void
    {
        $pdo = Database::getConnection();
        $activity = $event->activity;
        $medicationId = (int)$activity['medication_id'];
        $status = (string)$activity['status'];
        $prevStatus = $event->previousStatus;

        $stmt = $pdo->prepare(
            'SELECT * FROM medication_inventory WHERE medication_id = :mid AND user_id = :uid LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([':mid' => $medicationId, ':uid' => $event->userId]);
        $inv = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$inv) {
            return; // No inventory record configured for this medication
        }

        $dosageQty = isset($activity['dosage_quantity']) && (float)$activity['dosage_quantity'] > 0
            ? (float)$activity['dosage_quantity']
            : (float)($event->medication['prescribed_dosage'] ?? 1.0);

        $wasDeducted = in_array($prevStatus, ['taken', 'given'], true);
        $shouldDeduct = in_array($status, ['taken', 'given'], true);

        $delta = 0.0;
        $txType = 'dose_deduction';
        $note = '';

        if ($prevStatus === null) {
            // New activity recorded
            if ($shouldDeduct) {
                $delta = -$dosageQty;
                $note = sprintf('Auto-deducted for %s activity (#%d)', strtoupper($status), (int)$activity['id']);
            }
        } else {
            // Correction of an existing activity
            if (!$wasDeducted && $shouldDeduct) {
                $delta = -$dosageQty;
                $txType = 'correction_adjustment';
                $note = sprintf('Deducted after status correction %s -> %s', $prevStatus, $status);
            } elseif ($wasDeducted && !$shouldDeduct) {
                $delta = $dosageQty;
                $txType = 'correction_adjustment';
                $note = sprintf('Restored after status correction %s -> %s', $prevStatus, $status);
            }
        }

        if ($delta === 0.0) {
            return;
        }

        $currentQty = (float)$inv['available_quantity'];
        $newBalance = max(0.0, round($currentQty + $delta, 2));

        $upd = $pdo->prepare('UPDATE medication_inventory SET available_quantity = :qty WHERE id = :id');
        $upd->execute([':qty' => $newBalance, ':id' => (int)$inv['id']]);

        $ins = $pdo->prepare(
            'INSERT INTO inventory_transactions
                (user_id, inventory_id, medication_id, activity_id, transaction_type, quantity_delta, balance_after, notes)
             VALUES (:uid, :inv_id, :mid, :aid, :type, :delta, :bal, :notes)'
        );
        $ins->execute([
            ':uid'    => $event->userId,
            ':inv_id' => (int)$inv['id'],
            ':mid'    => $medicationId,
            ':aid'    => (int)$activity['id'],
            ':type'   => $txType,
            ':delta'  => $delta,
            ':bal'    => $newBalance,
            ':notes'  => $note,
        ]);

        // Trigger low-stock notification via Factory Method if threshold breached
        if ($delta < 0 && $newBalance <= (float)$inv['low_stock_threshold']) {
            $notifier = NotificationFactory::createNotification($event->platform);
            $notifier->sendNotification([
                'user_id'           => $event->userId,
                'patient_id'        => (int)$activity['patient_id'],
                'medication_id'     => $medicationId,
                'notification_type' => 'low_stock',
                'title'             => 'Low Stock Alert: ' . ($event->medication['name'] ?? 'Medication'),
                'body'              => sprintf(
                    'Only %.2f %s remaining (threshold: %.2f). Consider planning a refill.',
                    $newBalance,
                    (string)$inv['unit'],
                    (float)$inv['low_stock_threshold']
                ),
                'medication'        => $event->medication,
                'scheduled_for'     => date('Y-m-d H:i:s'),
            ]);
        }
    }
}
