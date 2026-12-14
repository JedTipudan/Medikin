<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Core\Validator;
use App\Models\Inventory;
use App\Models\InventoryTransaction;
use App\Models\Medication;

final class InventoryController
{
    private Inventory $inventory;
    private InventoryTransaction $transactions;
    private Medication $medications;

    public function __construct()
    {
        $this->inventory = new Inventory();
        $this->transactions = new InventoryTransaction();
        $this->medications = new Medication();
    }

    public function index(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $patientId = !empty($req['query']['patient_id']) ? (int)$req['query']['patient_id'] : null;
        $items = $this->inventory->allForUser($userId, $patientId);
        $txs = $this->transactions->listForUser($userId);

        Response::success([
            'items'        => $items,
            'transactions' => $txs,
        ]);
    }

    public function store(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $body = $req['body'];
        $errors = Validator::requireFields($body, ['medication_id', 'available_quantity']);
        if (isset($body['available_quantity']) && !Validator::nonNegativeNumber($body['available_quantity'])) {
            $errors['available_quantity'] = 'Available quantity cannot be negative.';
        }
        if (!empty($errors)) {
            Response::error('Validation failed.', 422, $errors);
        }

        $med = $this->medications->findForUser((int)$body['medication_id'], $userId);
        if (!$med) {
            Response::error('Medication not found or unauthorized.', 403);
        }

        $saved = $this->inventory->upsertForMedication($userId, $body);
        $this->transactions->record(
            $userId,
            (int)$saved['id'],
            (int)$med['id'],
            'initial',
            (float)$saved['available_quantity'],
            (float)$saved['available_quantity'],
            $body['notes'] ?? 'Inventory initialized'
        );

        Response::success($saved, 'Medication inventory saved.', 201);
    }

    public function update(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $id = (int)($req['params']['id'] ?? 0);
        $body = $req['body'];

        $delta = isset($body['quantity_delta']) ? (float)$body['quantity_delta'] : 0.0;
        $type = in_array((string)($body['transaction_type'] ?? 'manual_adjustment'), ['refill', 'manual_adjustment'], true)
            ? (string)($body['transaction_type'] ?? 'manual_adjustment') : 'manual_adjustment';

        $updated = $this->inventory->adjust(
            $id,
            $userId,
            $delta,
            $type,
            $body['notes'] ?? null,
            isset($body['low_stock_threshold']) ? (float)$body['low_stock_threshold'] : null,
            $body['refill_source'] ?? null,
            !empty($body['next_refill_date']) ? (string)$body['next_refill_date'] : null
        );

        if (!$updated) {
            Response::error('Inventory item not found.', 404);
        }

        Response::success($updated, 'Inventory updated.');
    }
}
