<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Core\Validator;
use App\Models\Patient;

final class PatientController
{
    private Patient $patients;

    public function __construct()
    {
        $this->patients = new Patient();
    }

    public function index(array $req): void
    {
        $includeArchived = filter_var($req['query']['include_archived'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $list = $this->patients->allForUser((int)$req['user']['id'], $includeArchived);
        Response::success($list);
    }

    public function show(array $req): void
    {
        $id = (int)($req['params']['id'] ?? 0);
        $patient = $this->patients->findForUser($id, (int)$req['user']['id']);
        if (!$patient) {
            Response::error('Patient profile not found.', 404);
        }
        Response::success($patient);
    }

    public function store(array $req): void
    {
        if (($req['user']['tracking_mode'] ?? 'both') === 'myself') {
            $existing = $this->patients->allForUser((int)$req['user']['id'], false);
            if (count($existing) >= 1) {
                Response::error('Your account is in "Myself only" mode. Switch to "Both" or "Someone I care for" in Settings to add other patient profiles.', 403);
            }
        }
        $body = $req['body'];
        $errors = Validator::requireFields($body, ['full_name']);
        if (!empty($body['date_of_birth']) && !Validator::validDate((string)$body['date_of_birth'])) {
            $errors['date_of_birth'] = 'Date of birth must be YYYY-MM-DD.';
        }
        if (!empty($errors)) {
            Response::error('Validation failed.', 422, $errors);
        }

        $created = $this->patients->create((int)$req['user']['id'], $body);
        Response::success($created, 'Patient profile created.', 201);
    }

    public function update(array $req): void
    {
        $id = (int)($req['params']['id'] ?? 0);
        $body = $req['body'];
        if (!empty($body['date_of_birth']) && !Validator::validDate((string)$body['date_of_birth'])) {
            Response::error('Date of birth must be YYYY-MM-DD.', 422);
        }

        $updated = $this->patients->update($id, (int)$req['user']['id'], $body);
        if (!$updated) {
            Response::error('Patient profile not found.', 404);
        }
        Response::success($updated, 'Patient profile updated.');
    }

    public function destroy(array $req): void
    {
        $id = (int)($req['params']['id'] ?? 0);
        $permanent = filter_var($req['query']['permanent'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($permanent) {
            $ok = $this->patients->delete($id, (int)$req['user']['id']);
            if (!$ok) {
                Response::error('Patient profile not found.', 404);
            }
            Response::success(null, 'Patient profile permanently deleted.');
        }

        $ok = $this->patients->setArchived($id, (int)$req['user']['id'], true);
        if (!$ok) {
            Response::error('Patient profile not found.', 404);
        }
        Response::success(null, 'Patient profile archived.');
    }
}
