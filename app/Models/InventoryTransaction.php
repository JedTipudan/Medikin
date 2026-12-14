<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class InventoryTransaction
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function record(
        int $userId,
        int $inventoryId,
        int $medicationId,
        string $type,
        float $delta,
        float $balanceAfter,
        ?string $notes = null,
        ?int $activityId = null
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO inventory_transactions
                (user_id, inventory_id, medication_id, activity_id, transaction_type, quantity_delta, balance_after, notes)
             VALUES (:uid, :inv_id, :mid, :aid, :type, :delta, :bal, :notes)'
        );
        $stmt->execute([
            ':uid'    => $userId,
            ':inv_id' => $inventoryId,
            ':mid'    => $medicationId,
            ':aid'    => $activityId,
            ':type'   => $type,
            ':delta'  => $delta,
            ':bal'    => $balanceAfter,
            ':notes'  => $notes,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function listForUser(int $userId, ?int $inventoryId = null): array
    {
        $sql = 'SELECT t.*, m.name AS medication_name
                FROM inventory_transactions t
                INNER JOIN medications m ON m.id = t.medication_id
                WHERE t.user_id = :uid';
        $params = [':uid' => $userId];
        if ($inventoryId !== null) {
            $sql .= ' AND t.inventory_id = :inv';
            $params[':inv'] = $inventoryId;
        }
        $sql .= ' ORDER BY t.created_at DESC LIMIT 100';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
