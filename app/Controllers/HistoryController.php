<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Models\MedicationActivity;

final class HistoryController
{
    private MedicationActivity $activities;

    public function __construct()
    {
        $this->activities = new MedicationActivity();
    }

    public function index(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $rows = $this->activities->listHistory($userId, $req['query']);

        if (!empty($req['query']['include_corrections'])) {
            foreach ($rows as &$row) {
                $row['corrections'] = ((int)$row['corrections_count'] > 0)
                    ? $this->activities->getCorrections((int)$row['id'], $userId)
                    : [];
            }
        }

        Response::success($rows);
    }
}
