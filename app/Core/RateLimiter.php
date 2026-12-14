<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Simple Database-Backed Rate Limiter for Sensitive Auth Endpoints.
 */
final class RateLimiter
{
    public static function check(string $action, string $identifier, int $maxAttempts = 15, int $windowSeconds = 300): bool
    {
        $key = hash('sha256', $action . '|' . $identifier);
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare('SELECT attempts, window_start FROM rate_limits WHERE rate_key = :k LIMIT 1');
        $stmt->execute([':k' => $key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $now = time();
        if (!$row) {
            $ins = $pdo->prepare('INSERT INTO rate_limits (rate_key, attempts, window_start) VALUES (:k, 1, NOW())');
            $ins->execute([':k' => $key]);
            return true;
        }

        $windowStart = strtotime((string)$row['window_start']);
        if (($now - $windowStart) > $windowSeconds) {
            $upd = $pdo->prepare('UPDATE rate_limits SET attempts = 1, window_start = NOW() WHERE rate_key = :k');
            $upd->execute([':k' => $key]);
            return true;
        }

        if ((int)$row['attempts'] >= $maxAttempts) {
            return false;
        }

        $inc = $pdo->prepare('UPDATE rate_limits SET attempts = attempts + 1 WHERE rate_key = :k');
        $inc->execute([':k' => $key]);
        return true;
    }

    public static function clear(string $action, string $identifier): void
    {
        $key = hash('sha256', $action . '|' . $identifier);
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('DELETE FROM rate_limits WHERE rate_key = :k');
        $stmt->execute([':k' => $key]);
    }
}
