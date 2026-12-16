<?php
declare(strict_types=1);

/**
 * MediKin Application Configuration
 * Loads environment overrides from config/.env or project root .env if present.
 */

if (!defined('MEDIKIN_ROOT')) {
    define('MEDIKIN_ROOT', dirname(__DIR__));
}

/**
 * Load simple key=value pairs from a .env file into $_ENV.
 */
if (!function_exists('medikin_load_env')) {
    function medikin_load_env(string $filePath): void
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return;
        }

        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $pos));
            $val = trim(substr($trimmed, $pos + 1));
            $val = trim($val, "\"'");
            if ($key !== '' && !isset($_ENV[$key])) {
                $_ENV[$key] = $val;
            }
        }
    }
}

medikin_load_env(MEDIKIN_ROOT . '/.env');
medikin_load_env(MEDIKIN_ROOT . '/config/.env');

if (!function_exists('medikin_env')) {
    function medikin_env(string $key, mixed $default = null): mixed
    {
        if (isset($_ENV[$key])) {
            return $_ENV[$key];
        }
        $val = getenv($key);
        return $val !== false ? $val : $default;
    }
}

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
    || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

$railwayDomain = trim((string)medikin_env('RAILWAY_PUBLIC_DOMAIN', ''));
$defaultAppUrl = $railwayDomain !== ''
    ? 'https://' . $railwayDomain
    : 'http://localhost/MediKin/public';

// Support Railway's built-in MYSQL_URL / MYSQL* variables as automatic fallbacks
$dbHost = (string)medikin_env('DB_HOST', medikin_env('MYSQLHOST', '127.0.0.1'));
$dbPort = (int)medikin_env('DB_PORT', medikin_env('MYSQLPORT', 3306));
$dbName = (string)medikin_env('DB_NAME', medikin_env('MYSQLDATABASE', 'medikin_db'));
$dbUser = (string)medikin_env('DB_USER', medikin_env('MYSQLUSER', 'root'));
$dbPass = (string)medikin_env('DB_PASS', medikin_env('MYSQLPASSWORD', ''));

$mysqlUrl = trim((string)medikin_env('MYSQL_URL', ''));
if ($mysqlUrl !== '' && medikin_env('DB_HOST') === null && medikin_env('MYSQLHOST') === null) {
    $parsed = parse_url($mysqlUrl);
    if (is_array($parsed)) {
        $dbHost = (string)($parsed['host'] ?? $dbHost);
        $dbPort = (int)($parsed['port'] ?? $dbPort);
        $dbName = ltrim((string)($parsed['path'] ?? $dbName), '/');
        $dbUser = rawurldecode((string)($parsed['user'] ?? $dbUser));
        $dbPass = rawurldecode((string)($parsed['pass'] ?? $dbPass));
    }
}

$appUrl = rtrim((string)medikin_env('APP_URL', $defaultAppUrl), '/');

$trustedProxiesRaw = trim((string)medikin_env('TRUSTED_PROXIES', $railwayDomain !== '' ? '10.0.0.0/8,100.64.0.0/10,127.0.0.1,::1' : ''));
$trustedProxies = $trustedProxiesRaw === ''
    ? []
    : array_values(array_filter(array_map('trim', explode(',', $trustedProxiesRaw)), static fn(string $v): bool => $v !== ''));

return [
    'app' => [
        'name' => 'MediKin',
        'tagline' => 'Your medications, organized. Your loved ones, cared for.',
        'version' => '1.0.0',
        'env' => (string)medikin_env('APP_ENV', $railwayDomain !== '' ? 'production' : 'local'),
        'debug' => filter_var(medikin_env('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN),
        'url' => $appUrl,
    ],
    'db' => [
        'host' => $dbHost,
        'port' => $dbPort,
        'name' => $dbName,
        'user' => $dbUser,
        'pass' => $dbPass,
        'charset' => 'utf8mb4',
    ],
    'google' => [
        'client_id' => trim((string)medikin_env('GOOGLE_CLIENT_ID', '')),
        'client_secret' => trim((string)medikin_env('GOOGLE_CLIENT_SECRET', '')),
        'redirect_uri' => trim((string)medikin_env('GOOGLE_REDIRECT_URI', '')),
    ],
    'security' => [
        'session_name' => 'MEDIKIN_SESSID',
        'session_lifetime' => (int)medikin_env('SESSION_LIFETIME', 7200),
        'cookie_secure' => filter_var(medikin_env('COOKIE_SECURE', $isHttps), FILTER_VALIDATE_BOOLEAN),
        'api_token_ttl_days' => (int)medikin_env('API_TOKEN_TTL_DAYS', 30),
        'rate_limit' => [
            'secret' => (string)medikin_env('RATE_LIMIT_SECRET', hash('sha256', $dbPass . '|' . $appUrl . '|medikin-rl-v2')),
            'trusted_proxies' => $trustedProxies,
            'register_ip_max' => (int)medikin_env('RATE_LIMIT_REGISTER_IP_MAX', 5),
            'register_ip_window' => (int)medikin_env('RATE_LIMIT_REGISTER_IP_WINDOW', 900),
            'login_ip_max' => (int)medikin_env('RATE_LIMIT_LOGIN_IP_MAX', 20),
            'login_ip_window' => (int)medikin_env('RATE_LIMIT_LOGIN_IP_WINDOW', 900),
            'account_observation_window' => (int)medikin_env('RATE_LIMIT_ACCOUNT_WINDOW', 900),
            'account_cooldown_tiers' => [
                5  => (int)medikin_env('RATE_LIMIT_COOLDOWN_5', 60),
                10 => (int)medikin_env('RATE_LIMIT_COOLDOWN_10', 300),
                15 => (int)medikin_env('RATE_LIMIT_COOLDOWN_15', 900),
                20 => (int)medikin_env('RATE_LIMIT_COOLDOWN_20', 1800),
            ],
            'max_records' => (int)medikin_env('RATE_LIMIT_MAX_RECORDS', 10000),
            'cleanup_ttl' => (int)medikin_env('RATE_LIMIT_CLEANUP_TTL', 3600),
        ],
    ],
];
