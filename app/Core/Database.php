<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

/**
 * PDO Database Connection Wrapper with Transaction Support.
 */
final class Database
{
    private static ?PDO $instance = null;
    private static array $config = [];

    public static function init(array $dbConfig): void
    {
        self::$config = $dbConfig;
    }

    public static function getConnection(): PDO
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        if (empty(self::$config)) {
            $appConfig = require dirname(__DIR__, 2) . '/config/config.php';
            self::$config = $appConfig['db'];
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            self::$config['host'],
            self::$config['port'],
            self::$config['name'],
            self::$config['charset'] ?? 'utf8mb4'
        );

        try {
            self::$instance = new PDO(
                $dsn,
                self::$config['user'],
                self::$config['pass'],
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
            // Align MySQL session clock with Philippine Standard Time (UTC+8)
            self::$instance->exec("SET time_zone = '+08:00'");
        } catch (PDOException $e) {
            error_log('[MediKin DB Error] ' . $e->getMessage());
            throw new RuntimeException('Unable to connect to the MediKin database. Please check database configuration.', 500);
        }

        return self::$instance;
    }

    /**
     * Execute a callable inside a MySQL transaction.
     */
    public static function transaction(callable $callback): mixed
    {
        $pdo = self::getConnection();
        $started = !$pdo->inTransaction();
        if ($started) {
            $pdo->beginTransaction();
        }
        try {
            $result = $callback($pdo);
            if ($started) {
                $pdo->commit();
            }
            return $result;
        } catch (\Throwable $e) {
            if ($started && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
