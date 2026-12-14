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
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

return [
    'app' => [
        'name' => 'MediKin',
        'tagline' => 'Your medications, organized. Your loved ones, cared for.',
        'version' => '1.0.0',
        'env' => (string)medikin_env('APP_ENV', 'local'),
        'debug' => filter_var(medikin_env('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN),
        'url' => rtrim((string)medikin_env('APP_URL', 'http://localhost/MediKin/public'), '/'),
    ],
    'db' => [
        'host' => (string)medikin_env('DB_HOST', '127.0.0.1'),
        'port' => (int)medikin_env('DB_PORT', 3306),
        'name' => (string)medikin_env('DB_NAME', 'medikin_db'),
        'user' => (string)medikin_env('DB_USER', 'root'),
        'pass' => (string)medikin_env('DB_PASS', ''),
        'charset' => 'utf8mb4',
    ],
    'security' => [
        'session_name' => 'MEDIKIN_SESSID',
        'session_lifetime' => (int)medikin_env('SESSION_LIFETIME', 7200),
        'cookie_secure' => filter_var(medikin_env('COOKIE_SECURE', $isHttps), FILTER_VALIDATE_BOOLEAN),
        'api_token_ttl_days' => (int)medikin_env('API_TOKEN_TTL_DAYS', 30),
        'rate_limit_window' => 300, // 5 minutes
        'rate_limit_max_auth' => 15,
    ],
];
