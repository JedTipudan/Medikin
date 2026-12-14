<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Core\Validator;
use App\Models\Caregiver;

final class CaregiverController
{
    private Caregiver $caregivers;

    public function __construct()
    {
        $this->caregivers = new Caregiver();
    }

    public function index(array $req): void
    {
        $list = $this->caregivers->allForUser((int)$req['user']['id']);
        Response::success($list);
    }

    public function store(array $req): void
    {
        if (($req['user']['tracking_mode'] ?? 'both') === 'myself') {
            Response::error('Caregiver management is hidden in "Myself only" mode. Switch your tracking mode in Settings to manage caregivers.', 403);
        }
        $errors = Validator::requireFields($req['body'], ['full_name']);
        if (!empty($errors)) {
            Response::error('Validation failed.', 422, $errors);
        }
        $created = $this->caregivers->create((int)$req['user']['id'], $req['body']);
        Response::success($created, 'Caregiver added.', 201);
    }

    public function update(array $req): void
    {
        $id = (int)($req['params']['id'] ?? 0);
        $updated = $this->caregivers->update($id, (int)$req['user']['id'], $req['body']);
        if (!$updated) {
            Response::error('Caregiver not found.', 404);
        }
        Response::success($updated, 'Caregiver updated.');
    }

    public function destroy(array $req): void
    {
        $id = (int)($req['params']['id'] ?? 0);
        $ok = $this->caregivers->delete($id, (int)$req['user']['id']);
        if (!$ok) {
            Response::error('Caregiver not found.', 404);
        }
        Response::success(null, 'Caregiver deleted.');
    }
}
