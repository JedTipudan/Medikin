<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Helpers;
use PDO;

final class Inventory
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function allForUser(int $userId, ?int $patientId = null): array
    {
        $sql = 'SELECT inv.*, m.name AS medication_name, m.strength, m.prescribed_dosage, m.patient_id,
                       p.full_name AS patient_name,
                       (SELECT COUNT(*) FROM medication_schedules s WHERE s.medication_id = m.id AND s.is_active = 1 AND s.repeat_pattern != "prn") AS active_schedules
                FROM medication_inventory inv
                INNER JOIN medications m ON m.id = inv.medication_id
                INNER JOIN patients p ON p.id = m.patient_id
                WHERE inv.user_id = :uid';
        $params = [':uid' => $userId];
        if ($patientId !== null) {
            $sql .= ' AND m.patient_id = :pid';
            $params[':pid'] = $patientId;
        }
        $sql .= ' ORDER BY (inv.available_quantity <= inv.low_stock_threshold) DESC, m.name ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $qty = (float)$r['available_quantity'];
            $thresh = (float)$r['low_stock_threshold'];
            $r['is_low_stock'] = $qty <= $thresh;
            $dailyEst = ((int)$r['active_schedules'] > 0) ? (float)$r['prescribed_dosage'] * (int)$r['active_schedules'] : 0.0;
            $r['estimated_days_remaining'] = Helpers::estimateDaysRemaining($qty, $dailyEst);
        }
        return $rows;
    }

    public function findForUser(int $id, int $userId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM medication_inventory WHERE id = :id AND user_id = :uid LIMIT 1');
        $stmt->execute([':id' => $id, ':uid' => $userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function upsertForMedication(int $userId, array $data): array
    {
        $medId = (int)$data['medication_id'];
        $qty = (float)($data['available_quantity'] ?? 0);
        $unit = trim((string)($data['unit'] ?? 'tablet')) ?: 'tablet';
        $threshold = (float)($data['low_stock_threshold'] ?? 10);
        $refillSource = $data['refill_source'] ?? null;
        $nextRefill = !empty($data['next_refill_date']) ? $data['next_refill_date'] : null;

        $stmt = $this->pdo->prepare(
            'INSERT INTO medication_inventory
                (user_id, medication_id, available_quantity, unit, low_stock_threshold, refill_source, last_refill_at, next_refill_date)
             VALUES
                (:uid, :mid, :qty, :unit, :thresh, :source, NOW(), :next_d)
             ON DUPLICATE KEY UPDATE
                available_quantity = VALUES(available_quantity),
                unit = VALUES(unit),
                low_stock_threshold = VALUES(low_stock_threshold),
                refill_source = VALUES(refill_source),
                next_refill_date = VALUES(next_refill_date)'
        );
        $stmt->execute([
            ':uid'    => $userId,
            ':mid'    => $medId,
            ':qty'    => $qty,
            ':unit'   => $unit,
            ':thresh' => $threshold,
            ':source' => $refillSource,
            ':next_d' => $nextRefill,
        ]);

        $fetch = $this->pdo->prepare('SELECT * FROM medication_inventory WHERE medication_id = :mid AND user_id = :uid LIMIT 1');
        $fetch->execute([':mid' => $medId, ':uid' => $userId]);
        return $fetch->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    public function adjust(int $id, int $userId, float $delta, string $type, ?string $notes = null, ?float $newThreshold = null, ?string $refillSource = null, ?string $nextRefillDate = null): ?array
    {
        return Database::transaction(function (PDO $pdo) use ($id, $userId, $delta, $type, $notes, $newThreshold, $refillSource, $nextRefillDate): ?array {
            $stmt = $pdo->prepare('SELECT * FROM medication_inventory WHERE id = :id AND user_id = :uid LIMIT 1 FOR UPDATE');
            $stmt->execute([':id' => $id, ':uid' => $userId]);
            $inv = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$inv) {
                return null;
            }

            $newBalance = max(0.0, round((float)$inv['available_quantity'] + $delta, 2));
            $isRefill = $type === 'refill' && $delta > 0;

            $upd = $pdo->prepare(
                'UPDATE medication_inventory
                 SET available_quantity = :qty,
                     low_stock_threshold = COALESCE(:thresh, low_stock_threshold),
                     refill_source = COALESCE(:source, refill_source),
                     next_refill_date = COALESCE(:next_d, next_refill_date),
                     last_refill_at = IF(:is_refill = 1, NOW(), last_refill_at)
                 WHERE id = :id AND user_id = :uid'
            );
            $upd->execute([
                ':qty'       => $newBalance,
                ':thresh'    => $newThreshold,
                ':source'    => $refillSource,
                ':next_d'    => $nextRefillDate,
                ':is_refill' => $isRefill ? 1 : 0,
                ':id'        => $id,
                ':uid'       => $userId,
            ]);

            if ($delta !== 0.0) {
                $tx = new InventoryTransaction();
                $tx->record($userId, $id, (int)$inv['medication_id'], $type, $delta, $newBalance, $notes);
            }

            return $this->findForUser($id, $userId);
        });
    }
}
