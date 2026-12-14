<?php
declare(strict_types=1);

/**
 * MediKin Bootstrap & PSR-4 Autoloader for App\* classes.
 * Sets Philippine Standard Time (Asia/Manila, UTC+8) as the application timezone.
 */

date_default_timezone_set('Asia/Manila');

if (!defined('MEDIKIN_ROOT')) {
    define('MEDIKIN_ROOT', dirname(__DIR__));
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = MEDIKIN_ROOT . '/app/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

$medikinConfig = require MEDIKIN_ROOT . '/config/config.php';
App\Core\Database::init($medikinConfig['db']);

return $medikinConfig;
