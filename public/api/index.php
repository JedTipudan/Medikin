<?php
declare(strict_types=1);

/**
 * MediKin REST API Front Controller (/api/v1/*)
 * Lazy-instantiates controllers inside route handlers so errors are always caught
 * by Router::dispatch() and formatted as clean JSON without exposing stack traces.
 */

$config = require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Controllers\ActivityController;
use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\CalendarController;
use App\Controllers\CaregiverController;
use App\Controllers\HistoryController;
use App\Controllers\InventoryController;
use App\Controllers\MedicationController;
use App\Controllers\PatientController;
use App\Controllers\ReportController;
use App\Controllers\ScheduleController;
use App\Controllers\SettingsController;
use App\Core\Response;
use App\Core\Router;

$security = $config['security'];
$router = new Router($security);

// Health check
$router->get('/api/v1/health', static function (): void {
    Response::success([
        'service' => 'MediKin REST API',
        'version' => '1.0.0',
        'time'    => date('c'),
    ]);
}, false);

// Public & User Active Announcements + Maintenance Notice (Web & Android)
$router->get('/api/v1/announcements/active', static function (array $req): void {
    $role = $req['user']['role'] ?? null;
    $announcements = [];
    $maintenanceMode = false;
    $maintenanceMessage = '';
    try {
        $annModel = new \App\Models\Announcement();
        $announcements = $annModel->activeForAudience($role);
    } catch (\Throwable) {
        $announcements = [];
    }
    try {
        $sysModel = new \App\Models\SystemSetting();
        $settings = $sysModel->all();
        $maintenanceMode = ($settings['maintenance_mode'] ?? '0') === '1';
        $maintenanceMessage = trim((string)($settings['maintenance_message'] ?? ''));
    } catch (\Throwable) {
        $maintenanceMode = false;
    }
    Response::success([
        'maintenance_mode'    => $maintenanceMode,
        'maintenance_message' => $maintenanceMessage,
        'announcements'       => $announcements,
    ]);
}, false);

// AUTH
$router->post('/api/v1/auth/register', static fn(array $r) => (new AuthController($security))->register($r), false);
$router->post('/api/v1/auth/login',    static fn(array $r) => (new AuthController($security))->login($r),    false);
$router->post('/api/v1/auth/logout',   static fn(array $r) => (new AuthController($security))->logout($r),   false);
$router->get('/api/v1/auth/me',        static fn(array $r) => (new AuthController($security))->me($r),       true);

// PATIENTS
$router->get('/api/v1/patients',         static fn(array $r) => (new PatientController())->index($r));
$router->get('/api/v1/patients/{id}',    static fn(array $r) => (new PatientController())->show($r));
$router->post('/api/v1/patients',        static fn(array $r) => (new PatientController())->store($r));
$router->put('/api/v1/patients/{id}',    static fn(array $r) => (new PatientController())->update($r));
$router->delete('/api/v1/patients/{id}', static fn(array $r) => (new PatientController())->destroy($r));

// MEDICATIONS
$router->get('/api/v1/medications',         static fn(array $r) => (new MedicationController())->index($r));
$router->get('/api/v1/medications/{id}',    static fn(array $r) => (new MedicationController())->show($r));
$router->post('/api/v1/medications',        static fn(array $r) => (new MedicationController())->store($r));
$router->put('/api/v1/medications/{id}',    static fn(array $r) => (new MedicationController())->update($r));
$router->delete('/api/v1/medications/{id}', static fn(array $r) => (new MedicationController())->destroy($r));

// SCHEDULES (Factory Method + Adapter)
$router->get('/api/v1/schedules',         static fn(array $r) => (new ScheduleController())->index($r));
$router->post('/api/v1/schedules',        static fn(array $r) => (new ScheduleController())->store($r));
$router->put('/api/v1/schedules/{id}',    static fn(array $r) => (new ScheduleController())->update($r));
$router->delete('/api/v1/schedules/{id}', static fn(array $r) => (new ScheduleController())->destroy($r));

// ACTIVITIES (Observer)
$router->get('/api/v1/activities',      static fn(array $r) => (new ActivityController())->index($r));
$router->post('/api/v1/activities',     static fn(array $r) => (new ActivityController())->store($r));
$router->put('/api/v1/activities/{id}', static fn(array $r) => (new ActivityController())->update($r));

// CALENDAR
$router->get('/api/v1/calendar', static fn(array $r) => (new CalendarController())->index($r));

// HISTORY
$router->get('/api/v1/history', static fn(array $r) => (new HistoryController())->index($r));

// DASHBOARD & REPORTS
$router->get('/api/v1/dashboard', static fn(array $r) => (new ReportController())->dashboard($r));
$router->get('/api/v1/reports',   static fn(array $r) => (new ReportController())->reports($r));

// CAREGIVERS
$router->get('/api/v1/caregivers',         static fn(array $r) => (new CaregiverController())->index($r));
$router->post('/api/v1/caregivers',        static fn(array $r) => (new CaregiverController())->store($r));
$router->put('/api/v1/caregivers/{id}',    static fn(array $r) => (new CaregiverController())->update($r));
$router->delete('/api/v1/caregivers/{id}', static fn(array $r) => (new CaregiverController())->destroy($r));

// INVENTORY
$router->get('/api/v1/inventory',      static fn(array $r) => (new InventoryController())->index($r));
$router->post('/api/v1/inventory',     static fn(array $r) => (new InventoryController())->store($r));
$router->put('/api/v1/inventory/{id}', static fn(array $r) => (new InventoryController())->update($r));

// SETTINGS, TEST NOTIFICATION, BACKUP/RESTORE, SYNC
$router->get('/api/v1/settings',            static fn(array $r) => (new SettingsController($security))->show($r));
$router->put('/api/v1/settings',            static fn(array $r) => (new SettingsController($security))->update($r));
$router->post('/api/v1/notifications/test', static fn(array $r) => (new SettingsController($security))->testNotification($r));
$router->get('/api/v1/backup',              static fn(array $r) => (new SettingsController($security))->backup($r));
$router->post('/api/v1/restore',            static fn(array $r) => (new SettingsController($security))->restore($r));
$router->post('/api/v1/sync',               static fn(array $r) => (new SettingsController($security))->sync($r));

// ADMINISTRATOR PANEL API (Strictly role='admin' only — privacy-protected)
$router->get('/api/v1/admin/dashboard',                  static fn(array $r) => (new AdminController())->dashboard($r),            true, 'admin');
$router->get('/api/v1/admin/users',                      static fn(array $r) => (new AdminController())->usersIndex($r),           true, 'admin');
$router->get('/api/v1/admin/users/{id}',                 static fn(array $r) => (new AdminController())->userShow($r),             true, 'admin');
$router->put('/api/v1/admin/users/{id}/status',          static fn(array $r) => (new AdminController())->userUpdateStatus($r),     true, 'admin');
$router->put('/api/v1/admin/users/{id}/role',            static fn(array $r) => (new AdminController())->userUpdateRole($r),       true, 'admin');
$router->post('/api/v1/admin/users/{id}/recovery',       static fn(array $r) => (new AdminController())->userInitiateRecovery($r), true, 'admin');
$router->delete('/api/v1/admin/users/{id}',              static fn(array $r) => (new AdminController())->userDestroy($r),          true, 'admin');
$router->get('/api/v1/admin/logs',                       static fn(array $r) => (new AdminController())->logsIndex($r),            true, 'admin');
$router->get('/api/v1/admin/logs/statistics',            static fn(array $r) => (new AdminController())->logsStatistics($r),       true, 'admin');
$router->get('/api/v1/admin/logs/export',                static fn(array $r) => (new AdminController())->logsExport($r),           true, 'admin');
$router->get('/api/v1/admin/logs/{id}',                  static fn(array $r) => (new AdminController())->logShow($r),              true, 'admin');
$router->get('/api/v1/admin/system-status',              static fn(array $r) => (new AdminController())->systemStatus($r),         true, 'admin');
$router->get('/api/v1/admin/settings',                   static fn(array $r) => (new AdminController())->settingsShow($r),         true, 'admin');
$router->put('/api/v1/admin/settings',                   static fn(array $r) => (new AdminController())->settingsUpdate($r),       true, 'admin');
$router->get('/api/v1/admin/announcements',              static fn(array $r) => (new AdminController())->announcementsIndex($r),   true, 'admin');
$router->post('/api/v1/admin/announcements',             static fn(array $r) => (new AdminController())->announcementsStore($r),   true, 'admin');
$router->put('/api/v1/admin/announcements/{id}',         static fn(array $r) => (new AdminController())->announcementsUpdate($r),  true, 'admin');
$router->delete('/api/v1/admin/announcements/{id}',      static fn(array $r) => (new AdminController())->announcementsDestroy($r), true, 'admin');
$router->get('/api/v1/admin/backups',                    static fn(array $r) => (new AdminController())->backupsIndex($r),         true, 'admin');
$router->post('/api/v1/admin/backups',                   static fn(array $r) => (new AdminController())->backupsStore($r),         true, 'admin');
$router->post('/api/v1/admin/backups/{id}/restore',      static fn(array $r) => (new AdminController())->backupsRestore($r),       true, 'admin');

// Extract path relative to /api/v1/...
$requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$pos = strpos($requestUri, '/api/v1');
$apiPath = $pos !== false ? substr($requestUri, $pos) : $requestUri;

$router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $apiPath);
