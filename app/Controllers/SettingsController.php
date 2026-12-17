<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Cookie;
use App\Core\Database;
use App\Core\Response;
use App\Core\Session;
use App\Models\Caregiver;
use App\Models\Inventory;
use App\Models\Medication;
use App\Models\MedicationActivity;
use App\Models\MedicationOccurrence;
use App\Models\MedicationSchedule;
use App\Models\Patient;
use App\Models\User;
use App\Models\UserSettings;
use App\Patterns\FactoryMethod\NotificationFactory;
use PDO;

final class SettingsController
{
    private UserSettings $settings;
    private array $securityConfig;

    public function __construct(array $securityConfig = [])
    {
        $this->settings = new UserSettings();
        $this->securityConfig = $securityConfig;
    }

    public function show(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $prefs = $this->settings->getForUser($userId);
        $prefs['cookies'] = Cookie::allPreferences();
        Response::success($prefs);
    }

    public function update(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $body = $req['body'];
        $secure = (bool)($this->securityConfig['cookie_secure'] ?? false);

        // Save non-sensitive UI preferences in PHP Cookies (Bonus +5)
        if (!empty($body['theme'])) {
            Cookie::setPreference('medikin_theme', (string)$body['theme'], 90, $secure);
        }
        if (!empty($body['language'])) {
            Cookie::setPreference('medikin_lang', (string)$body['language'], 90, $secure);
        }
        if (!empty($body['time_format'])) {
            Cookie::setPreference('medikin_time_format', (string)$body['time_format'], 90, $secure);
        }
        if (!empty($body['density'])) {
            Cookie::setPreference('medikin_density', (string)$body['density'], 90, $secure);
        }
        if (!empty($body['reset_cookies'])) {
            Cookie::deletePreference('medikin_theme', $secure);
            Cookie::deletePreference('medikin_lang', $secure);
            Cookie::deletePreference('medikin_time_format', $secure);
            Cookie::deletePreference('medikin_density', $secure);
        }

        // Allow switching tracking_mode (myself | someone | both) in Settings
        if (!empty($body['tracking_mode']) && in_array((string)$body['tracking_mode'], ['myself', 'someone', 'both'], true)) {
            $newMode = (string)$body['tracking_mode'];
            $userModel = new User();
            $userModel->updateProfile($userId, (string)($req['user']['full_name'] ?? 'User'), $newMode);
            Session::setTrackingMode($newMode);
        }

        $updated = $this->settings->updateForUser($userId, $body);
        $updated['cookies'] = Cookie::allPreferences();
        $updated['tracking_mode'] = Session::user()['tracking_mode'] ?? ($body['tracking_mode'] ?? 'both');
        Response::success($updated, 'Settings updated.');
    }

    /**
     * Send a test notification demonstrating Factory Method + Adapter.
     */
    public function testNotification(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $platform = in_array((string)($req['body']['platform'] ?? $req['platform'] ?? 'web'), ['web', 'android'], true)
            ? (string)($req['body']['platform'] ?? $req['platform'] ?? 'web')
            : 'web';

        $notifier = NotificationFactory::createNotification($platform);
        $result = $notifier->sendNotification([
            'user_id'           => $userId,
            'patient_name'      => (string)$req['user']['full_name'],
            'notification_type' => 'reminder',
            'title'             => 'MediKin Test Reminder',
            'body'              => 'Your local reminders are configured and ready.',
            'medication'        => ['name' => 'Test Medication', 'prescribed_dosage' => 1, 'unit' => 'tablet'],
            'scheduled_for'     => date('Y-m-d H:i:s'),
        ]);

        Response::success($result, 'Test reminder dispatched via ' . strtoupper($platform) . ' adapter.');
    }

    /**
     * Export full user data as a portable JSON backup.
     */
    public function backup(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $payload = [
            'exported_at' => date('c'),
            'app'         => 'MediKin',
            'version'     => '1.0.0',
            'patients'    => (new Patient())->allForUser($userId, true),
            'medications' => (new Medication())->allForUser($userId),
            'schedules'   => (new MedicationSchedule())->allForUser($userId),
            'activities'  => (new MedicationActivity())->listHistory($userId),
            'caregivers'  => (new Caregiver())->allForUser($userId),
            'inventory'   => (new Inventory())->allForUser($userId),
            'settings'    => $this->settings->getForUser($userId),
        ];
        Response::success($payload, 'Backup generated.');
    }

    /**
     * Restore patients & medications from a MediKin JSON backup safely inside a transaction.
     */
    public function restore(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $body = $req['body'];
        if (empty($body['patients']) || !is_array($body['patients'])) {
            Response::error('Backup payload must include a patients array.', 422);
        }

        $restoredPatients = 0;
        $restoredMeds = 0;

        Database::transaction(function () use ($userId, $body, &$restoredPatients, &$restoredMeds): void {
            $patientModel = new Patient();
            $medModel = new Medication();
            $patientMap = [];

            foreach ($body['patients'] as $p) {
                if (empty($p['full_name'])) {
                    continue;
                }
                $created = $patientModel->create($userId, [
                    'full_name'         => $p['full_name'],
                    'avatar_color'      => $p['avatar_color'] ?? '#0F766E',
                    'date_of_birth'     => $p['date_of_birth'] ?? null,
                    'gender'            => $p['gender'] ?? '',
                    'relationship'      => $p['relationship'] ?? 'Self',
                    'emergency_contact' => $p['emergency_contact'] ?? null,
                    'notes'             => $p['notes'] ?? null,
                ]);
                if (isset($p['id'])) {
                    $patientMap[(int)$p['id']] = (int)$created['id'];
                }
                $restoredPatients++;
            }

            if (!empty($body['medications']) && is_array($body['medications'])) {
                foreach ($body['medications'] as $m) {
                    if (empty($m['name'])) {
                        continue;
                    }
                    $oldPid = (int)($m['patient_id'] ?? 0);
                    $newPid = $patientMap[$oldPid] ?? (reset($patientMap) ?: null);
                    if (!$newPid) {
                        continue;
                    }
                    $medModel->create($userId, array_merge($m, ['patient_id' => $newPid, 'client_uuid' => null]));
                    $restoredMeds++;
                }
            }
        });

        Response::success([
            'patients_restored'    => $restoredPatients,
            'medications_restored' => $restoredMeds,
        ], 'Backup restored successfully.');
    }

    /**
     * Batch synchronization endpoint for offline-first Web (IndexedDB) and Android (SQLite) queues.
     */
    public function sync(array $req): void
    {
        $userId = (int)$req['user']['id'];
        $ops = $req['body']['operations'] ?? [];
        if (!is_array($ops)) {
            Response::error('operations must be an array.', 422);
        }

        $pdo = Database::getConnection();
        $platform = in_array($req['platform'] ?? 'web', ['web', 'android'], true) ? $req['platform'] : 'web';
        $results = [];

        foreach ($ops as $op) {
            $opId = (string)($op['operation_id'] ?? '');
            $entity = (string)($op['entity'] ?? '');
            $action = (string)($op['action'] ?? 'create');
            $data = is_array($op['payload'] ?? null) ? $op['payload'] : [];

            if ($opId === '' || $entity === '') {
                $results[] = ['operation_id' => $opId, 'status' => 'failed', 'reason' => 'Missing operation_id or entity'];
                continue;
            }

            // Check if already synced
            $check = $pdo->prepare('SELECT id FROM synchronization_logs WHERE user_id = :uid AND operation_id = :op AND status = "synced" LIMIT 1');
            $check->execute([':uid' => $userId, ':op' => $opId]);
            if ($check->fetchColumn()) {
                $results[] = ['operation_id' => $opId, 'status' => 'duplicate_skipped'];
                continue;
            }

            try {
                $entityId = null;
                if ($entity === 'patient' && $action === 'create') {
                    $fullName = trim((string)($data['full_name'] ?? ''));
                    $existingPid = $this->findPatientByName($pdo, $userId, $fullName);
                    if ($existingPid !== null) {
                        $entityId = $existingPid;
                    } else {
                        $row = (new Patient())->create($userId, array_merge($data, ['client_uuid' => $opId]));
                        $entityId = (int)$row['id'];
                    }
                } elseif ($entity === 'medication' && $action === 'create') {
                    $resolvedPid = $this->resolvePatientId($pdo, $userId, $data, (string)$req['user']['full_name']);
                    $medPayload = array_merge($data, [
                        'patient_id'  => $resolvedPid,
                        'client_uuid' => $opId,
                    ]);
                    $row = (new Medication())->create($userId, $medPayload);
                    $entityId = (int)$row['id'];

                    // Also sync initial inventory stock if provided
                    if (isset($data['initial_quantity']) && is_numeric($data['initial_quantity'])) {
                        (new Inventory())->upsertForMedication($userId, [
                            'medication_id'       => $entityId,
                            'available_quantity'  => (float)$data['initial_quantity'],
                            'unit'                => (string)($data['unit'] ?? 'tablet'),
                            'low_stock_threshold' => (float)($data['low_stock_threshold'] ?? 10.0),
                        ]);
                    }

                    // Also create the schedule + 30-day occurrences (supports multiple times & weekdays from Mobile/Web offline)
                    $rawSchedTimes = trim((string)($data['schedule_time'] ?? ''));
                    $validTimes = [];
                    foreach (explode(',', $rawSchedTimes) as $part) {
                        $t = trim($part);
                        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t)) {
                            $validTimes[] = $t;
                        }
                    }
                    $validTimes = array_values(array_unique($validTimes));
                    if (!empty($validTimes)) {
                        $reqPattern = (string)($data['repeat_pattern'] ?? '');
                        $pattern = in_array($reqPattern, ['once_daily', 'multiple_daily', 'weekdays', 'interval_hours', 'prn'], true)
                            ? $reqPattern
                            : (count($validTimes) > 1 ? 'multiple_daily' : 'once_daily');
                        if ($pattern === 'once_daily' && count($validTimes) > 1) {
                            $validTimes = [$validTimes[0]];
                        }
                        $selWeekdays = $data['selected_weekdays'] ?? null;
                        if ($pattern === 'weekdays' && empty($selWeekdays)) {
                            $selWeekdays = [1, 2, 3, 4, 5];
                        }
                        $schedModel = new MedicationSchedule();
                        $sched = $schedModel->create($userId, [
                            'patient_id'        => $resolvedPid,
                            'medication_id'     => $entityId,
                            'client_uuid'       => $opId . '-sched',
                            'repeat_pattern'    => $pattern,
                            'scheduled_times'   => $validTimes,
                            'selected_weekdays' => $selWeekdays,
                            'interval_hours'    => !empty($data['interval_hours']) ? (int)$data['interval_hours'] : null,
                            'start_date'        => date('Y-m-d'),
                            'reminder_enabled'  => 1,
                            'is_active'         => 1,
                        ]);
                        if (!empty($sched['id'])) {
                            (new MedicationOccurrence())->generateForSchedule(
                                $sched,
                                date('Y-m-d'),
                                date('Y-m-d', strtotime('+30 days'))
                            );
                        }
                    }
                } elseif ($entity === 'medication' && $action === 'delete') {
                    $medModel = new Medication();
                    $medName = trim((string)($data['medication_name'] ?? $data['name'] ?? ''));
                    if ($medName !== '') {
                        $findStmt = $pdo->prepare(
                            'SELECT id FROM medications WHERE user_id = :uid AND LOWER(TRIM(name)) = LOWER(TRIM(:name))'
                        );
                        $findStmt->execute([':uid' => $userId, ':name' => $medName]);
                        $ids = $findStmt->fetchAll(\PDO::FETCH_COLUMN);
                        foreach ($ids as $delId) {
                            $medModel->delete((int)$delId, $userId);
                            $entityId = (int)$delId;
                        }
                    } elseif (!empty($data['medication_id'])) {
                        $delId = (int)$data['medication_id'];
                        if ($medModel->delete($delId, $userId)) {
                            $entityId = $delId;
                        }
                    }
                } elseif ($entity === 'activity' && $action === 'create') {
                    $actModel = new MedicationActivity();
                    $dup = $actModel->findByOperationId($userId, $opId);
                    if ($dup) {
                        $results[] = ['operation_id' => $opId, 'status' => 'duplicate_skipped', 'entity_id' => (int)$dup['id']];
                        continue;
                    }
                    $resolvedPid = $this->resolvePatientId($pdo, $userId, $data, (string)$req['user']['full_name']);
                    $resolvedMid = $this->resolveMedicationId($pdo, $userId, $resolvedPid, $data);
                    if ($resolvedMid === null) {
                        throw new \RuntimeException('Medication not found on server yet');
                    }

                    // Link to today's scheduled occurrence if one exists
                    $occId = $data['occurrence_id'] ?? null;
                    if (empty($occId)) {
                        $occStmt = $pdo->prepare(
                            'SELECT id FROM medication_occurrences
                             WHERE user_id = :uid AND medication_id = :mid AND scheduled_date = :today
                             ORDER BY id ASC LIMIT 1'
                        );
                        $occStmt->execute([':uid' => $userId, ':mid' => $resolvedMid, ':today' => date('Y-m-d')]);
                        $foundOcc = $occStmt->fetchColumn();
                        if ($foundOcc) {
                            $occId = (int)$foundOcc;
                        }
                    }

                    $row = $actModel->create($userId, array_merge($data, [
                        'patient_id'    => $resolvedPid,
                        'medication_id' => $resolvedMid,
                        'occurrence_id' => $occId,
                        'operation_id'  => $opId,
                        'recorded_by'   => $data['recorded_by'] ?? $req['user']['full_name'],
                    ]));
                    $entityId = (int)$row['id'];

                    if (!empty($occId) && !empty($data['status'])) {
                        $upOcc = $pdo->prepare('UPDATE medication_occurrences SET status = :st WHERE id = :oid AND user_id = :uid');
                        $upOcc->execute([':st' => (string)$data['status'], ':oid' => (int)$occId, ':uid' => $userId]);
                    }
                }

                $log = $pdo->prepare(
                    'INSERT INTO synchronization_logs (user_id, operation_id, platform, entity_type, entity_id, action, status, details)
                     VALUES (:uid, :op, :plat, :ent, :eid, :act, "synced", :det)'
                );
                $log->execute([
                    ':uid'  => $userId,
                    ':op'   => $opId,
                    ':plat' => $platform,
                    ':ent'  => $entity,
                    ':eid'  => $entityId,
                    ':act'  => $action,
                    ':det'  => json_encode($data, JSON_UNESCAPED_UNICODE),
                ]);

                $results[] = ['operation_id' => $opId, 'status' => 'synced', 'entity_id' => $entityId];
            } catch (\Throwable $e) {
                $results[] = ['operation_id' => $opId, 'status' => 'failed', 'reason' => 'Sync conflict or invalid reference'];
            }
        }

        Response::success(['results' => $results], 'Synchronization completed.');
    }

    private function findPatientByName(\PDO $pdo, int $userId, string $fullName): ?int
    {
        if ($fullName === '') {
            return null;
        }
        $stmt = $pdo->prepare('SELECT id FROM patients WHERE user_id = :uid AND LOWER(full_name) = LOWER(:name) AND is_archived = 0 LIMIT 1');
        $stmt->execute([':uid' => $userId, ':name' => $fullName]);
        $id = $stmt->fetchColumn();
        return $id ? (int)$id : null;
    }

    private function resolvePatientId(\PDO $pdo, int $userId, array $data, string $fallbackUserName): int
    {
        // 1. Check if patient_id belongs to this user
        if (!empty($data['patient_id'])) {
            $stmt = $pdo->prepare('SELECT id FROM patients WHERE id = :pid AND user_id = :uid LIMIT 1');
            $stmt->execute([':pid' => (int)$data['patient_id'], ':uid' => $userId]);
            $id = $stmt->fetchColumn();
            if ($id) {
                return (int)$id;
            }
        }
        // 2. Match by patient_name
        if (!empty($data['patient_name'])) {
            $byName = $this->findPatientByName($pdo, $userId, trim((string)$data['patient_name']));
            if ($byName !== null) {
                return $byName;
            }
        }
        // 3. Fallback to first active patient for this user
        $first = $pdo->prepare('SELECT id FROM patients WHERE user_id = :uid AND is_archived = 0 ORDER BY id ASC LIMIT 1');
        $first->execute([':uid' => $userId]);
        $firstId = $first->fetchColumn();
        if ($firstId) {
            return (int)$firstId;
        }
        // 4. Create default Self patient if user has none yet
        $created = (new Patient())->create($userId, [
            'full_name'    => $fallbackUserName ?: 'Myself',
            'relationship' => 'Self',
        ]);
        return (int)$created['id'];
    }

    private function resolveMedicationId(\PDO $pdo, int $userId, int $patientId, array $data): ?int
    {
        if (!empty($data['medication_id'])) {
            $stmt = $pdo->prepare('SELECT id FROM medications WHERE id = :mid AND user_id = :uid LIMIT 1');
            $stmt->execute([':mid' => (int)$data['medication_id'], ':uid' => $userId]);
            $id = $stmt->fetchColumn();
            if ($id) {
                return (int)$id;
            }
        }
        if (!empty($data['medication_name'])) {
            $stmt = $pdo->prepare(
                'SELECT id FROM medications WHERE user_id = :uid AND patient_id = :pid AND LOWER(name) = LOWER(:name) ORDER BY id DESC LIMIT 1'
            );
            $stmt->execute([':uid' => $userId, ':pid' => $patientId, ':name' => trim((string)$data['medication_name'])]);
            $id = $stmt->fetchColumn();
            if ($id) {
                return (int)$id;
            }
        }
        return null;
    }
}
