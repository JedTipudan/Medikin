<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Production-Ready Dual-Layer Database-Backed Rate Limiter.
 *
 * Layer 1 (IP-Based):
 *   - Protects Registration (default 5 req / 15 min) and Login (default 20 req / 15 min)
 *   - Counts ALL requests (successful and unsuccessful) before expensive auth work
 *   - Validates client IP strictly against explicitly configured trusted proxies (never blindly trusts X-Forwarded-For)
 *
 * Layer 2 (Account-Based Failed-Login Protection):
 *   - Tracks failed logins independently of IP for BOTH registered and unregistered identifiers
 *   - Uses privacy-conscious keyed HMAC-SHA256 hashes (never stores raw emails in rate_limits)
 *   - Progressive, bounded temporary cooldowns (5->1m, 10->5m, 15->15m, 20->30m max; NEVER permanent lockout)
 *   - Active cooldowns are NOT extended by repeated requests (prevents account-lockout DoS abuse)
 *   - Cleared automatically on successful authentication or expiration
 *
 * Storage & Concurrency:
 *   - Uses InnoDB row-level locks (SELECT ... FOR UPDATE) inside transactions to prevent race conditions
 *   - Automatic expired-row cleanup + max-records cap prevents storage exhaustion from unlimited fake emails
 */
final class RateLimiter
{
    private const DEFAULT_TIERS = [
        5  => 60,
        10 => 300,
        15 => 900,
        20 => 1800,
    ];

    /**
     * Resolve the trusted client IP.
     * Only reads X-Forwarded-For when REMOTE_ADDR matches an explicitly configured trusted proxy IP/CIDR.
     */
    public static function clientIp(array $trustedProxies = [], ?array $server = null): string
    {
        $srv = $server ?? $_SERVER;
        $remote = trim((string)($srv['REMOTE_ADDR'] ?? ''));
        if ($remote === '' || !filter_var($remote, FILTER_VALIDATE_IP)) {
            return 'unknown';
        }

        if (!empty($trustedProxies) && self::ipMatchesAny($remote, $trustedProxies)) {
            $xff = trim((string)($srv['HTTP_X_FORWARDED_FOR'] ?? ''));
            if ($xff !== '') {
                // Walk from right to left to find the first untrusted client IP in the proxy chain
                $chain = array_reverse(array_map('trim', explode(',', $xff)));
                foreach ($chain as $candidate) {
                    if (!filter_var($candidate, FILTER_VALIDATE_IP)) {
                        continue;
                    }
                    if (!self::ipMatchesAny($candidate, $trustedProxies)) {
                        return $candidate;
                    }
                }
            }
        }

        return $remote;
    }

    public static function normalizeIdentifier(string $identifier): string
    {
        return strtolower(trim($identifier));
    }

    public static function keyedHash(string $prefix, string $value, string $secret): string
    {
        $key = $secret !== '' ? $secret : 'medikin-default-rl-key';
        return $prefix . ':' . hash_hmac('sha256', $value, $key);
    }

    /**
     * LAYER 1: Atomic IP-based fixed-window rate limiter.
     */
    public static function consumeIpLimit(
        string $action,
        string $ip,
        int $maxRequests,
        int $windowSeconds,
        array $cfg = [],
        ?PDO $pdo = null,
        ?int $nowOverride = null
    ): array {
        $db = $pdo ?? Database::getConnection();
        $secret = (string)($cfg['secret'] ?? '');
        $rateKey = self::keyedHash('ip_' . $action, $ip, $secret);
        $now = $nowOverride ?? time();

        self::maybeCleanup($db, $cfg, $now);

        return self::inTransaction($db, static function () use ($db, $rateKey, $maxRequests, $windowSeconds, $now): array {
            $row = self::lockRow($db, $rateKey);
            $nowSql = date('Y-m-d H:i:s', $now);

            if (!$row) {
                $ins = $db->prepare('INSERT INTO rate_limits (rate_key, attempts, window_start) VALUES (:k, 1, :ws)');
                $ins->execute([':k' => $rateKey, ':ws' => $nowSql]);
                return [
                    'allowed'             => true,
                    'attempts'            => 1,
                    'limit'               => $maxRequests,
                    'remaining'           => max(0, $maxRequests - 1),
                    'retry_after_seconds' => 0,
                    'reset_at'            => $now + $windowSeconds,
                ];
            }

            $windowStart = strtotime((string)$row['window_start']) ?: $now;
            $elapsed = max(0, $now - $windowStart);

            if ($elapsed >= $windowSeconds) {
                $upd = $db->prepare('UPDATE rate_limits SET attempts = 1, window_start = :ws WHERE rate_key = :k');
                $upd->execute([':ws' => $nowSql, ':k' => $rateKey]);
                return [
                    'allowed'             => true,
                    'attempts'            => 1,
                    'limit'               => $maxRequests,
                    'remaining'           => max(0, $maxRequests - 1),
                    'retry_after_seconds' => 0,
                    'reset_at'            => $now + $windowSeconds,
                ];
            }

            $attempts = (int)$row['attempts'];
            if ($attempts >= $maxRequests) {
                return [
                    'allowed'             => false,
                    'attempts'            => $attempts,
                    'limit'               => $maxRequests,
                    'remaining'           => 0,
                    'retry_after_seconds' => max(1, $windowSeconds - $elapsed),
                    'reset_at'            => $windowStart + $windowSeconds,
                ];
            }

            $next = $attempts + 1;
            $inc = $db->prepare('UPDATE rate_limits SET attempts = :a WHERE rate_key = :k');
            $inc->execute([':a' => $next, ':k' => $rateKey]);

            return [
                'allowed'             => true,
                'attempts'            => $next,
                'limit'               => $maxRequests,
                'remaining'           => max(0, $maxRequests - $next),
                'retry_after_seconds' => 0,
                'reset_at'            => $windowStart + $windowSeconds,
            ];
        });
    }

    /**
     * LAYER 2 (CHECK): Check if an account identifier is currently in a temporary cooldown.
     * CRITICAL: Does NOT extend the cooldown or increment counters (prevents lockout DoS abuse).
     */
    public static function checkAccountCooldown(
        string $normalizedIdentifier,
        array $cfg = [],
        ?PDO $pdo = null,
        ?int $nowOverride = null
    ): array {
        $db = $pdo ?? Database::getConnection();
        $secret = (string)($cfg['secret'] ?? '');
        $coolKey = self::keyedHash('acct_cool', $normalizedIdentifier, $secret);
        $now = $nowOverride ?? time();

        $stmt = $db->prepare('SELECT attempts, window_start FROM rate_limits WHERE rate_key = :k LIMIT 1');
        $stmt->execute([':k' => $coolKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return ['allowed' => true, 'retry_after_seconds' => 0, 'reset_at' => 0, 'cooldown_seconds' => 0];
        }

        $coolSeconds = (int)$row['attempts'];
        $coolStart = strtotime((string)$row['window_start']) ?: $now;
        $expiresAt = $coolStart + $coolSeconds;

        if ($now < $expiresAt) {
            return [
                'allowed'             => false,
                'retry_after_seconds' => max(1, $expiresAt - $now),
                'reset_at'            => $expiresAt,
                'cooldown_seconds'    => $coolSeconds,
            ];
        }

        return ['allowed' => true, 'retry_after_seconds' => 0, 'reset_at' => 0, 'cooldown_seconds' => 0];
    }

    /**
     * LAYER 2 (RECORD FAILURE): Atomically increment account failed-login count and apply
     * bounded progressive cooldown when a threshold (5, 10, 15, 20) is reached.
     * Works identically for registered and unregistered emails.
     */
    public static function recordAccountFailure(
        string $normalizedIdentifier,
        array $cfg = [],
        ?PDO $pdo = null,
        ?int $nowOverride = null
    ): array {
        $db = $pdo ?? Database::getConnection();
        $secret = (string)($cfg['secret'] ?? '');
        $obsWindow = (int)($cfg['account_observation_window'] ?? 900);
        $tiers = self::normalizedTiers($cfg['account_cooldown_tiers'] ?? self::DEFAULT_TIERS);
        $maxCooldown = !empty($tiers) ? max($tiers) : 1800;
        $retentionWindow = max($obsWindow, $maxCooldown + $obsWindow);

        $failKey = self::keyedHash('acct_fail', $normalizedIdentifier, $secret);
        $coolKey = self::keyedHash('acct_cool', $normalizedIdentifier, $secret);
        $now = $nowOverride ?? time();

        self::maybeCleanup($db, $cfg, $now);

        return self::inTransaction($db, static function () use ($db, $failKey, $coolKey, $retentionWindow, $tiers, $now): array {
            $nowSql = date('Y-m-d H:i:s', $now);

            // If an active cooldown is already in effect, do NOT extend it or inflate failures
            $coolRow = self::lockRow($db, $coolKey);
            if ($coolRow) {
                $coolSec = (int)$coolRow['attempts'];
                $coolStart = strtotime((string)$coolRow['window_start']) ?: $now;
                if ($now < ($coolStart + $coolSec)) {
                    return [
                        'attempts'            => 0,
                        'cooldown_triggered'  => false,
                        'cooldown_seconds'    => $coolSec,
                        'retry_after_seconds' => max(1, ($coolStart + $coolSec) - $now),
                        'reset_at'            => $coolStart + $coolSec,
                    ];
                }
            }

            $failRow = self::lockRow($db, $failKey);
            $newAttempts = 1;
            if (!$failRow) {
                $ins = $db->prepare('INSERT INTO rate_limits (rate_key, attempts, window_start) VALUES (:k, 1, :ws)');
                $ins->execute([':k' => $failKey, ':ws' => $nowSql]);
            } else {
                $winStart = strtotime((string)$failRow['window_start']) ?: $now;
                if (($now - $winStart) >= $retentionWindow) {
                    $newAttempts = 1;
                    $upd = $db->prepare('UPDATE rate_limits SET attempts = 1, window_start = :ws WHERE rate_key = :k');
                    $upd->execute([':ws' => $nowSql, ':k' => $failKey]);
                } else {
                    $newAttempts = (int)$failRow['attempts'] + 1;
                    $upd = $db->prepare('UPDATE rate_limits SET attempts = :a, window_start = :ws WHERE rate_key = :k');
                    $upd->execute([':a' => $newAttempts, ':ws' => $nowSql, ':k' => $failKey]);
                }
            }

            // Determine if this failure hits a progressive cooldown threshold (bounded at highest tier)
            $cooldownSeconds = self::cooldownForAttempt($newAttempts, $tiers);
            if ($cooldownSeconds > 0) {
                if ($coolRow) {
                    $upCool = $db->prepare('UPDATE rate_limits SET attempts = :sec, window_start = :ws WHERE rate_key = :k');
                    $upCool->execute([':sec' => $cooldownSeconds, ':ws' => $nowSql, ':k' => $coolKey]);
                } else {
                    $inCool = $db->prepare('INSERT INTO rate_limits (rate_key, attempts, window_start) VALUES (:k, :sec, :ws)');
                    $inCool->execute([':k' => $coolKey, ':sec' => $cooldownSeconds, ':ws' => $nowSql]);
                }

                return [
                    'attempts'            => $newAttempts,
                    'cooldown_triggered'  => true,
                    'cooldown_seconds'    => $cooldownSeconds,
                    'retry_after_seconds' => $cooldownSeconds,
                    'reset_at'            => $now + $cooldownSeconds,
                ];
            }

            return [
                'attempts'            => $newAttempts,
                'cooldown_triggered'  => false,
                'cooldown_seconds'    => 0,
                'retry_after_seconds' => 0,
                'reset_at'            => 0,
            ];
        });
    }

    /**
     * LAYER 2 (RESET): Clear account failed-login & cooldown state upon successful authentication.
     */
    public static function clearAccountFailures(string $normalizedIdentifier, array $cfg = [], ?PDO $pdo = null): void
    {
        $db = $pdo ?? Database::getConnection();
        $secret = (string)($cfg['secret'] ?? '');
        $failKey = self::keyedHash('acct_fail', $normalizedIdentifier, $secret);
        $coolKey = self::keyedHash('acct_cool', $normalizedIdentifier, $secret);

        $stmt = $db->prepare('DELETE FROM rate_limits WHERE rate_key IN (:fk, :ck)');
        $stmt->execute([':fk' => $failKey, ':ck' => $coolKey]);
    }

    /**
     * Emit standard HTTP Rate-Limit headers (Retry-After on 429; IP quota headers on Layer 1).
     */
    public static function sendHeaders(array $status, bool $includeQuotaHeaders = true): void
    {
        if (headers_sent()) {
            return;
        }
        if ($includeQuotaHeaders && isset($status['limit'])) {
            header('X-RateLimit-Limit: ' . (int)$status['limit']);
            header('X-RateLimit-Remaining: ' . (int)($status['remaining'] ?? 0));
            if (!empty($status['reset_at'])) {
                header('X-RateLimit-Reset: ' . (int)$status['reset_at']);
            }
        }
        if (!empty($status['retry_after_seconds']) && (int)$status['retry_after_seconds'] > 0) {
            header('Retry-After: ' . (int)$status['retry_after_seconds']);
        }
    }

    /**
     * Enforce expiration and max-record bounds to prevent storage exhaustion from unlimited fake emails.
     */
    public static function enforceStorageBounds(PDO $db, array $cfg = [], ?int $nowOverride = null): void
    {
        $now = $nowOverride ?? time();
        $ttl = max(900, (int)($cfg['cleanup_ttl'] ?? 3600));
        $maxRecords = max(10, (int)($cfg['max_records'] ?? 10000));
        $cutoff = date('Y-m-d H:i:s', $now - $ttl);

        $delExpired = $db->prepare('DELETE FROM rate_limits WHERE window_start < :cutoff');
        $delExpired->execute([':cutoff' => $cutoff]);

        $count = (int)$db->query('SELECT COUNT(*) FROM rate_limits')->fetchColumn();
        if ($count > $maxRecords) {
            $excess = $count - $maxRecords;
            $driver = (string)$db->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $evict = $db->prepare('DELETE FROM rate_limits WHERE id IN (SELECT id FROM rate_limits ORDER BY window_start ASC, id ASC LIMIT :lim)');
            } else {
                $evict = $db->prepare('DELETE FROM rate_limits ORDER BY window_start ASC, id ASC LIMIT :lim');
            }
            $evict->bindValue(':lim', $excess, PDO::PARAM_INT);
            $evict->execute();
        }
    }

    private static function maybeCleanup(PDO $db, array $cfg, int $now): void
    {
        // Lightweight probabilistic GC (~5% of writes) to avoid extra COUNT(*) on every single request
        try {
            if (random_int(1, 20) === 1) {
                self::enforceStorageBounds($db, $cfg, $now);
            }
        } catch (\Throwable) {
            // Never let background cleanup break authentication
        }
    }

    private static function lockRow(PDO $db, string $rateKey): ?array
    {
        $suffix = ((string)$db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') ? ' FOR UPDATE' : '';
        $stmt = $db->prepare('SELECT attempts, window_start FROM rate_limits WHERE rate_key = :k LIMIT 1' . $suffix);
        $stmt->execute([':k' => $rateKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private static function inTransaction(PDO $db, callable $fn): array
    {
        $startedHere = !$db->inTransaction();
        if ($startedHere) {
            $db->beginTransaction();
        }
        try {
            $result = $fn();
            if ($startedHere && $db->inTransaction()) {
                $db->commit();
            }
            return $result;
        } catch (\Throwable $e) {
            if ($startedHere && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    private static function normalizedTiers(array $raw): array
    {
        $tiers = [];
        foreach ($raw as $threshold => $seconds) {
            $t = (int)$threshold;
            $s = (int)$seconds;
            if ($t > 0 && $s > 0) {
                $tiers[$t] = $s;
            }
        }
        ksort($tiers);
        return $tiers ?: self::DEFAULT_TIERS;
    }

    private static function cooldownForAttempt(int $attempts, array $tiers): int
    {
        $thresholds = array_keys($tiers);
        if (empty($thresholds)) {
            return 0;
        }
        $first = $thresholds[0];
        if ($attempts < $first) {
            return 0;
        }
        // Trigger on exact tier thresholds (5, 10, 15, 20) and every step of 5 above the max tier (bounded at max cooldown)
        if (isset($tiers[$attempts])) {
            return $tiers[$attempts];
        }
        $maxThreshold = end($thresholds);
        if ($attempts > $maxThreshold && (($attempts - $maxThreshold) % 5 === 0)) {
            return $tiers[$maxThreshold];
        }
        return 0;
    }

    private static function ipMatchesAny(string $ip, array $rules): bool
    {
        foreach ($rules as $rule) {
            $rule = trim((string)$rule);
            if ($rule === '') {
                continue;
            }
            if ($rule === $ip) {
                return true;
            }
            if (str_contains($rule, '/') && self::ipv4InCidr($ip, $rule)) {
                return true;
            }
        }
        return false;
    }

    private static function ipv4InCidr(string $ip, string $cidr): bool
    {
        $parts = explode('/', $cidr, 2);
        if (count($parts) !== 2) {
            return false;
        }
        [$subnet, $prefix] = $parts;
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || !filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }
        $bits = (int)$prefix;
        if ($bits < 0 || $bits > 32) {
            return false;
        }
        $ipLong = ip2long($ip);
        $subLong = ip2long($subnet);
        if ($ipLong === false || $subLong === false) {
            return false;
        }
        $mask = $bits === 0 ? 0 : (~0 << (32 - $bits));
        return ($ipLong & $mask) === ($subLong & $mask);
    }

    /**
     * Backward-compatible check wrapper.
     */
    public static function check(string $action, string $identifier, int $maxAttempts = 15, int $windowSeconds = 300): bool
    {
        $status = self::consumeIpLimit($action, $identifier, $maxAttempts, $windowSeconds);
        self::sendHeaders($status, true);
        return (bool)$status['allowed'];
    }

    public static function clear(string $action, string $identifier, array $cfg = [], ?PDO $pdo = null): void
    {
        $db = $pdo ?? Database::getConnection();
        $secret = (string)($cfg['secret'] ?? '');
        $key = self::keyedHash('ip_' . $action, $identifier, $secret);
        $stmt = $db->prepare('DELETE FROM rate_limits WHERE rate_key = :k');
        $stmt->execute([':k' => $key]);
    }
}
