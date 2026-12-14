<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Core\SystemLogger;
use App\Core\Validator;
use App\Models\Inventory;
use App\Models\Medication;
use App\Models\Patient;

final class MedicationController
{
    private Medication $medications;
    private Patient $patients;

    public function __construct()
    {
        $this->medications = new Medication();
        $this->patients = new Patient();
    }

    public function index(array $req): void
    {
        $filters = [
            'patient_id'    => $req['query']['patient_id'] ?? null,
            'status'        => $req['query']['status'] ?? null,
            'reminder_mode' => $req['query']['reminder_mode'] ?? null,
            'search'        => $req['query']['search'] ?? null,
        ];
        $list = $this->medications->allForUser((int)$req['user']['id'], $filters);
        Response::success($list);
    }

    public function show(array $req): void
    {
        $id = (int)($req['params']['id'] ?? 0);
        $med = $this->medications->findForUser($id, (int)$req['user']['id']);
        if (!$med) {
            Response::error('Medication not found.', 404);
        }
        Response::success($med);
    }

    public function store(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $body = $req['body'];
        $errors = Validator::requireFields($body, ['patient_id', 'name']);

        if (isset($body['prescribed_dosage']) && !Validator::positiveNumber($body['prescribed_dosage'])) {
            $errors['prescribed_dosage'] = 'Prescribed dosage must be greater than zero.';
        }
        if (!empty($errors)) {
            Response::error('Validation failed.', 422, $errors);
        }

        // Enforce patient ownership
        $patient = $this->patients->findForUser((int)$body['patient_id'], $userId);
        if (!$patient) {
            Response::error('Selected patient profile does not exist or is unauthorized.', 403);
        }

        $med = $this->medications->create($userId, $body);

        // Optionally initialize inventory if initial_quantity is provided
        if (isset($body['initial_quantity']) && is_numeric($body['initial_quantity'])) {
            $inv = new Inventory();
            $inv->upsertForMedication($userId, [
                'medication_id'       => $med['id'],
                'available_quantity'  => (float)$body['initial_quantity'],
                'unit'                => $med['unit'] ?? 'tablet',
                'low_stock_threshold' => (float)($body['low_stock_threshold'] ?? 10),
                'refill_source'       => $body['refill_source'] ?? null,
            ]);
        }

        // Privacy-safe system log (never records medication name, strength, or dosage)
        SystemLogger::log('medication_created', 'medication', 'User created a medication record', 'success', $userId, (string)($req['user']['role'] ?? 'user'), 'medication', (int)($med['id'] ?? 0));

        Response::success($med, 'Medication added successfully.', 201);
    }

    public function update(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $id = (int)($req['params']['id'] ?? 0);
        $body = $req['body'];

        if (isset($body['patient_id'])) {
            if (!$this->patients->findForUser((int)$body['patient_id'], $userId)) {
                Response::error('Selected patient profile is unauthorized.', 403);
            }
        }
        if (isset($body['prescribed_dosage']) && !Validator::positiveNumber($body['prescribed_dosage'])) {
            Response::error('Prescribed dosage must be greater than zero.', 422);
        }

        $updated = $this->medications->update($id, $userId, $body);
        if (!$updated) {
            Response::error('Medication not found.', 404);
        }
        Response::success($updated, 'Medication updated.');
    }

    public function destroy(array $req): void
    {
        $id = (int)($req['params']['id'] ?? 0);
        $ok = $this->medications->delete($id, (int)$req['user']['id']);
        if (!$ok) {
            Response::error('Medication not found.', 404);
        }
        Response::success(null, 'Medication deleted.');
    }
}
