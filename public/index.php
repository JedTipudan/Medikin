<?php
declare(strict_types=1);

/**
 * MediKin Web Application MVC Front Controller
 * Handles PHP Session authentication, PHP Cookie UI preferences,
 * and renders all 12 MVC Views cleanly.
 */

$config = require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Cookie;
use App\Core\Helpers;
use App\Core\Session;

Session::start($config['security']);

// Compute base path so MediKin works both at / and in subdirectories like /MediKin/public
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$scriptDir = (PHP_SAPI !== 'cli-server' && str_ends_with($scriptName, '/index.php'))
    ? rtrim(dirname($scriptName), '/')
    : '';
$baseUrl = ($scriptDir === '' || $scriptDir === '/') ? '' : $scriptDir;

// Serve existing static files directly when running under PHP built-in server (php -S)
if (PHP_SAPI === 'cli-server') {
    $staticFile = __DIR__ . (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '');
    if (is_file($staticFile)) {
        return false;
    }
}

// Extract route path
$rawPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($baseUrl !== '' && str_starts_with($rawPath, $baseUrl)) {
    $rawPath = substr($rawPath, strlen($baseUrl));
}
$route = '/' . trim($rawPath, '/');
if ($route !== '/') {
    $route = rtrim($route, '/');
}

// Forward /api/v1/* if running under PHP built-in server (php -S) without Apache .htaccess
if (str_starts_with($route, '/api/v1')) {
    require __DIR__ . '/api/index.php';
    exit;
}

// Handle direct GET /logout
if ($route === '/logout') {
    Session::destroy();
    header('Location: ' . $baseUrl . '/login');
    exit;
}

// Handle Google OAuth 2.0 Sign-In routes (External Service Integration)
if ($route === '/auth/google' || $route === '/auth/google/callback') {
    $googleAuth = new \App\Controllers\GoogleAuthController($config, $baseUrl);
    if ($route === '/auth/google') {
        $googleAuth->redirect();
    }
    $googleAuth->callback();
}

// Public routes vs protected routes
$publicRoutes = ['/', '/login', '/register'];
$isLoggedIn = Session::isAuthenticated();
$userRole = $isLoggedIn ? (string)(Session::user()['role'] ?? 'user') : 'guest';

if (!$isLoggedIn && !in_array($route, $publicRoutes, true)) {
    header('Location: ' . $baseUrl . '/login');
    exit;
}
if ($isLoggedIn && in_array($route, ['/login', '/register'], true)) {
    header('Location: ' . $baseUrl . ($userRole === 'admin' ? '/admin' : '/dashboard'));
    exit;
}
if ($isLoggedIn && $route === '/') {
    header('Location: ' . $baseUrl . ($userRole === 'admin' ? '/admin' : '/dashboard'));
    exit;
}

// Strict server-side Admin Panel route protection
if (str_starts_with($route, '/admin') && $userRole !== 'admin') {
    \App\Core\SystemLogger::log(
        'forbidden_admin_page',
        'security',
        "Non-admin user attempted to open {$route}",
        'warning',
        Session::userId(),
        $userRole
    );
    http_response_code(403);
    Session::setFlash('warning', 'Administrator privileges are required to access that page.');
    header('Location: ' . $baseUrl . '/dashboard');
    exit;
}

// Enforce tracking_mode route guard: "myself" accounts do not access caregiving-only pages
$trackingMode = $isLoggedIn ? (string)(Session::user()['tracking_mode'] ?? 'both') : 'guest';
if ($isLoggedIn && $userRole !== 'admin' && $trackingMode === 'myself' && in_array($route, ['/patients', '/caregivers'], true)) {
    Session::setFlash('info', 'Patients and Caregivers are hidden in "Myself only" mode. You can change your tracking mode anytime in Settings.');
    header('Location: ' . $baseUrl . '/dashboard');
    exit;
}

// Map route to MVC View
$routeMap = [
    '/'                    => ['view' => 'landing/index',       'title' => 'Your Medications, Organized', 'nav' => 'landing',       'layout' => 'landing'],
    '/login'               => ['view' => 'auth/login',          'title' => 'Sign In',                     'nav' => 'login',         'layout' => 'auth'],
    '/register'            => ['view' => 'auth/register',       'title' => 'Create Account',              'nav' => 'register',      'layout' => 'auth'],
    '/dashboard'           => ['view' => 'dashboard/index',     'title' => 'Today',                       'nav' => 'dashboard',     'layout' => 'app'],
    '/patients'            => ['view' => 'patients/index',      'title' => 'Patient Profiles',            'nav' => 'patients',      'layout' => 'app'],
    '/medications'         => ['view' => 'medications/index',   'title' => 'Medications',                 'nav' => 'medications',   'layout' => 'app'],
    '/schedules'           => ['view' => 'schedules/index',     'title' => 'Schedules & Reminders',       'nav' => 'schedules',     'layout' => 'app'],
    '/calendar'            => ['view' => 'calendar/index',      'title' => 'Calendar',                    'nav' => 'calendar',      'layout' => 'app'],
    '/history'             => ['view' => 'history/index',       'title' => 'Medication History',          'nav' => 'history',       'layout' => 'app'],
    '/caregivers'          => ['view' => 'caregivers/index',    'title' => 'Caregivers',                  'nav' => 'caregivers',    'layout' => 'app'],
    '/inventory'           => ['view' => 'inventory/index',     'title' => 'Inventory & Refills',         'nav' => 'inventory',     'layout' => 'app'],
    '/reports'             => ['view' => 'reports/index',       'title' => 'Reports & Insights',          'nav' => 'reports',       'layout' => 'app'],
    '/settings'            => ['view' => 'settings/index',      'title' => 'Settings & About',            'nav' => 'settings',      'layout' => 'app'],
    // Administrator Panel routes
    '/admin'               => ['view' => 'admin/dashboard',     'title' => 'Admin Dashboard',             'nav' => 'admin-dashboard',     'layout' => 'admin'],
    '/admin/users'         => ['view' => 'admin/users',         'title' => 'User Management',             'nav' => 'admin-users',         'layout' => 'admin'],
    '/admin/logs'          => ['view' => 'admin/logs',          'title' => 'System Logs & Audit Trail',   'nav' => 'admin-logs',          'layout' => 'admin'],
    '/admin/security'      => ['view' => 'admin/security',      'title' => 'Security Monitoring',         'nav' => 'admin-security',      'layout' => 'admin'],
    '/admin/announcements' => ['view' => 'admin/announcements', 'title' => 'Announcements',               'nav' => 'admin-announcements', 'layout' => 'admin'],
    '/admin/settings'      => ['view' => 'admin/settings',      'title' => 'System Settings',             'nav' => 'admin-settings',      'layout' => 'admin'],
    '/admin/backups'       => ['view' => 'admin/backups',       'title' => 'Backup & Restore',            'nav' => 'admin-backups',       'layout' => 'admin'],
    '/admin/profile'       => ['view' => 'admin/profile',       'title' => 'Admin Profile',               'nav' => 'admin-profile',       'layout' => 'admin'],
];

if (!isset($routeMap[$route])) {
    http_response_code(404);
    $routeInfo = ['view' => 'dashboard/index', 'title' => 'Today', 'nav' => 'dashboard', 'layout' => 'app'];
} else {
    $routeInfo = $routeMap[$route];
}

// Read non-sensitive UI preferences from PHP Cookies (Bonus +5)
$cookiePrefs = Cookie::allPreferences();
$currentUser = Session::user();
$csrfToken   = Session::csrfToken();
$flash       = Session::pullFlash();
$pageTitle   = $routeInfo['title'];
$activeNav   = $routeInfo['nav'];
$viewFile    = MEDIKIN_ROOT . '/app/Views/' . $routeInfo['view'] . '.php';
$layoutFile  = MEDIKIN_ROOT . '/app/Views/layouts/' . $routeInfo['layout'] . '.php';

// Render view into $content, then wrap in layout
ob_start();
require $viewFile;
$content = ob_get_clean();

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
if ($isLoggedIn) {
    // Prevent browser Back button from revealing cached private pages after Sign Out
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}
require $layoutFile;
