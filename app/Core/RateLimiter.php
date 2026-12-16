<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Adaptive Database-Backed Rate Limiter for Sensitive Auth Endpoints.
 *
 * Features:
 * - Proxy-aware client IP detection (supports Railway / reverse proxies via X-Forwarded-For)
 * - Structured status metadata (limit, remaining, retry_after_seconds, reset_at)
 * - Standard IETF / RFC 6585 HTTP headers (X-RateLimit-Limit, X-RateLimit-Remaining, X-RateLimit-Reset, Retry-After)
 * - Supports peek (inspect without incrementing), hit (increment & evaluate), and clear
 */
final class RateLimiter
{
    /**
     * Resolve the real client IP safely behind Railway/Apache reverse proxies.
     */
    public static function clientIp(): string
    {
        $forwarded = trim((string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        if ($forwarded !== '') {
            $first = trim(explode(',', $forwarded)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP)) {
                return $first;
            }
        }
        $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
        return $remote !== '' ? $remote : 'unknown';
    }

    /**
     * Inspect current rate-limit state WITHOUT incrementing the attempt counter.
     */
    public static function inspect(string $action, string $identifier, int $maxAttempts = 5, int $windowSeconds = 300): array
    {
        $key = hash('sha256', $action . '|' . $identifier);
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare('SELECT attempts, window_start FROM rate_limits WHERE rate_key = :k LIMIT 1');
        $stmt->execute([':k' => $key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $now = time();
        if (!$row) {
            return [
                'allowed'             => true,
                'attempts'            => 0,
                'limit'               => $maxAttempts,
                'remaining'           => $maxAttempts,
                'retry_after_seconds' => 0,
                'reset_at'            => $now + $windowSeconds,
            ];
        }

        $windowStart = strtotime((string)$row['window_start']) ?: $now;
        $elapsed = max(0, $now - $windowStart);
        if ($elapsed >= $windowSeconds) {
            return [
                'allowed'             => true,
                'attempts'            => 0,
                'limit'               => $maxAttempts,
                'remaining'           => $maxAttempts,
                'retry_after_seconds' => 0,
                'reset_at'            => $now + $windowSeconds,
            ];
        }

        $attempts = (int)$row['attempts'];
        $remaining = max(0, $maxAttempts - $attempts);
        $retryAfter = max(1, $windowSeconds - $elapsed);

        return [
            'allowed'             => $attempts < $maxAttempts,
            'attempts'            => $attempts,
            'limit'               => $maxAttempts,
            'remaining'           => $remaining,
            'retry_after_seconds' => $attempts >= $maxAttempts ? $retryAfter : 0,
            'reset_at'            => $windowStart + $windowSeconds,
        ];
    }

    /**
     * Record one attempt and return the updated rate-limit status.
     */
    public static function hit(string $action, string $identifier, int $maxAttempts = 5, int $windowSeconds = 300): array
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
            return [
                'allowed'             => true,
                'attempts'            => 1,
                'limit'               => $maxAttempts,
                'remaining'           => max(0, $maxAttempts - 1),
                'retry_after_seconds' => 0,
                'reset_at'            => $now + $windowSeconds,
            ];
        }

        $windowStart = strtotime((string)$row['window_start']) ?: $now;
        $elapsed = max(0, $now - $windowStart);
        if ($elapsed >= $windowSeconds) {
            $upd = $pdo->prepare('UPDATE rate_limits SET attempts = 1, window_start = NOW() WHERE rate_key = :k');
            $upd->execute([':k' => $key]);
            return [
                'allowed'             => true,
                'attempts'            => 1,
                'limit'               => $maxAttempts,
                'remaining'           => max(0, $maxAttempts - 1),
                'retry_after_seconds' => 0,
                'reset_at'            => $now + $windowSeconds,
            ];
        }

        $attempts = (int)$row['attempts'];
        if ($attempts >= $maxAttempts) {
            $retryAfter = max(1, $windowSeconds - $elapsed);
            return [
                'allowed'             => false,
                'attempts'            => $attempts,
                'limit'               => $maxAttempts,
                'remaining'           => 0,
                'retry_after_seconds' => $retryAfter,
                'reset_at'            => $windowStart + $windowSeconds,
            ];
        }

        $newAttempts = $attempts + 1;
        $inc = $pdo->prepare('UPDATE rate_limits SET attempts = :a WHERE rate_key = :k');
        $inc->execute([':a' => $newAttempts, ':k' => $key]);

        $remaining = max(0, $maxAttempts - $newAttempts);
        $retryAfter = $newAttempts >= $maxAttempts ? max(1, $windowSeconds - $elapsed) : 0;

        return [
            'allowed'             => true,
            'attempts'            => $newAttempts,
            'limit'               => $maxAttempts,
            'remaining'           => $remaining,
            'retry_after_seconds' => $retryAfter,
            'reset_at'            => $windowStart + $windowSeconds,
        ];
    }

    /**
     * Emit standard HTTP Rate-Limit headers so DevTools & Postman display live quota state.
     */
    public static function sendHeaders(array $status, string $policy = 'active'): void
    {
        if (headers_sent()) {
            return;
        }
        header('X-RateLimit-Policy: ' . $policy);
        header('X-RateLimit-Limit: ' . (int)($status['limit'] ?? 0));
        header('X-RateLimit-Remaining: ' . (int)($status['remaining'] ?? 0));
        if (!empty($status['reset_at'])) {
            header('X-RateLimit-Reset: ' . (int)$status['reset_at']);
        }
        if (!empty($status['retry_after_seconds']) && (int)$status['retry_after_seconds'] > 0) {
            header('Retry-After: ' . (int)$status['retry_after_seconds']);
        }
    }

    /**
     * Backward-compatible boolean check wrapper (used by registration & legacy callers).
     */
    public static function check(string $action, string $identifier, int $maxAttempts = 15, int $windowSeconds = 300): bool
    {
        $status = self::hit($action, $identifier, $maxAttempts, $windowSeconds);
        self::sendHeaders($status, 'standard');
        return (bool)$status['allowed'];
    }

    public static function clear(string $action, string $identifier): void
    {
        $key = hash('sha256', $action . '|' . $identifier);
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('DELETE FROM rate_limits WHERE rate_key = :k');
        $stmt->execute([':k' => $key]);
    }
}
