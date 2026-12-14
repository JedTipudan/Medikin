<?php
declare(strict_types=1);

namespace App\Core;

/**
 * PHP Sessions Manager (Bonus +5 Implementation)
 * Demonstrates: session_start(), $_SESSION, session_regenerate_id(), session_destroy(),
 * secure session cookie attributes, inactivity timeout, flash messages, and CSRF tokens.
 */
final class Session
{
    public static function start(array $securityConfig = []): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            self::enforceTimeout($securityConfig);
            return;
        }

        $lifetime = (int)($securityConfig['session_lifetime'] ?? 7200);
        $secure   = (bool)($securityConfig['cookie_secure'] ?? false);
        $name     = (string)($securityConfig['session_name'] ?? 'MEDIKIN_SESSID');

        session_name($name);
        session_set_cookie_params([
            'lifetime' => $lifetime,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');

        session_start();
        self::enforceTimeout($securityConfig);

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    private static function enforceTimeout(array $securityConfig): void
    {
        $lifetime = (int)($securityConfig['session_lifetime'] ?? 7200);
        $now = time();
        if (isset($_SESSION['last_activity']) && ($now - (int)$_SESSION['last_activity']) > $lifetime) {
            $expiredUid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
            $expiredRole = isset($_SESSION['user_role']) ? (string)$_SESSION['user_role'] : 'user';
            if ($expiredUid !== null) {
                SystemLogger::log('session_expired', 'authentication', 'User session expired due to inactivity', 'warning', $expiredUid, $expiredRole, 'user', $expiredUid);
            }
            self::destroy();
            session_start();
            $_SESSION['flash'] = ['type' => 'warning', 'message' => 'Your session expired due to inactivity. Please sign in again.'];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            return;
        }
        $_SESSION['last_activity'] = $now;
    }

    public static function loginUser(array $user): void
    {
        // Prevent session fixation
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['user_name'] = (string)$user['full_name'];
        $_SESSION['user_email'] = (string)$user['email'];
        $_SESSION['user_role'] = (string)($user['role'] ?? 'user');
        $_SESSION['tracking_mode'] = (string)($user['tracking_mode'] ?? 'both');
        $_SESSION['logged_in_at'] = time();
        $_SESSION['last_activity'] = time();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    public static function isAuthenticated(): bool
    {
        return !empty($_SESSION['user_id']) && is_int($_SESSION['user_id']);
    }

    public static function userId(): ?int
    {
        return self::isAuthenticated() ? (int)$_SESSION['user_id'] : null;
    }

    public static function user(): ?array
    {
        if (!self::isAuthenticated()) {
            return null;
        }
        return [
            'id'            => (int)$_SESSION['user_id'],
            'full_name'     => (string)($_SESSION['user_name'] ?? ''),
            'email'         => (string)($_SESSION['user_email'] ?? ''),
            'role'          => (string)($_SESSION['user_role'] ?? 'user'),
            'tracking_mode' => (string)($_SESSION['tracking_mode'] ?? 'both'),
        ];
    }

    public static function setTrackingMode(string $mode): void
    {
        if (self::isAuthenticated() && in_array($mode, ['myself', 'someone', 'both'], true)) {
            $_SESSION['tracking_mode'] = $mode;
        }
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string)$_SESSION['csrf_token'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        if (empty($token) || empty($_SESSION['csrf_token'])) {
            return false;
        }
        return hash_equals((string)$_SESSION['csrf_token'], $token);
    }

    public static function setFlash(string $type, string $message): void
    {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }

    public static function pullFlash(): ?array
    {
        if (!isset($_SESSION['flash'])) {
            return null;
        }
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'],
                    'domain'   => $params['domain'],
                    'secure'   => (bool)$params['secure'],
                    'httponly' => (bool)$params['httponly'],
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}
