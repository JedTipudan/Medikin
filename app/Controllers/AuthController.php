<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\RateLimiter;
use App\Core\Response;
use App\Core\Session;
use App\Core\SystemLogger;
use App\Core\Validator;
use App\Models\Patient;
use App\Models\User;

final class AuthController
{
    // Precomputed dummy bcrypt hash for constant-time verification when an account does not exist
    private const DUMMY_PASSWORD_HASH = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    private User $users;
    private array $securityConfig;

    public function __construct(array $securityConfig = [])
    {
        $this->users = new User();
        $this->securityConfig = $securityConfig;
    }

    private function rateLimitConfig(): array
    {
        return is_array($this->securityConfig['rate_limit'] ?? null)
            ? $this->securityConfig['rate_limit']
            : [];
    }

    public function register(array $req): void
    {
        $rlCfg = $this->rateLimitConfig();
        $ip = RateLimiter::clientIp((array)($rlCfg['trusted_proxies'] ?? []));
        $regMax = (int)($rlCfg['register_ip_max'] ?? 5);
        $regWin = (int)($rlCfg['register_ip_window'] ?? 900);

        // Layer 1: IP-based rate limit applied before validation/hashing (counts all attempts including duplicate emails)
        $ipLimit = RateLimiter::consumeIpLimit('register', $ip, $regMax, $regWin, $rlCfg);
        RateLimiter::sendHeaders($ipLimit, true);
        if (!$ipLimit['allowed']) {
            SystemLogger::log(
                'register_rate_limited',
                'security',
                'Excessive registration attempts blocked by IP rate limiter',
                'warning',
                null,
                'guest',
                'auth',
                null,
                ['layer' => 'ip', 'retry_after_seconds' => $ipLimit['retry_after_seconds']]
            );
            Response::error(
                'Too many registration attempts from this network. Please wait before trying again.',
                429,
                ['retry_after_seconds' => $ipLimit['retry_after_seconds']]
            );
        }

        $body = $req['body'];
        $errors = Validator::requireFields($body, ['full_name', 'email', 'password']);

        $fullName = trim((string)($body['full_name'] ?? ''));
        if ($fullName !== '' && mb_strlen($fullName) < 2) {
            $errors['full_name'] = 'Full name must be at least 2 characters.';
        }

        $username = isset($body['username']) ? trim((string)$body['username']) : '';
        if ($username !== '') {
            $uErr = Validator::validUsername($username);
            if ($uErr !== null) {
                $errors['username'] = $uErr;
            }
        }

        $email = strtolower(trim((string)($body['email'] ?? '')));
        if ($email !== '' && !Validator::email($email)) {
            $errors['email'] = 'Please enter a valid email address.';
        }

        $password = (string)($body['password'] ?? '');
        if ($password !== '') {
            $pwErr = Validator::passwordStrong($password);
            if ($pwErr !== null) {
                $errors['password'] = $pwErr;
            }
        }
        if (array_key_exists('password_confirmation', $body) && (string)$body['password_confirmation'] !== $password) {
            $errors['password_confirmation'] = 'Passwords do not match.';
        }

        // Validate optional/supplied personal info fields strictly when provided
        $dob = trim((string)($body['date_of_birth'] ?? ''));
        if ($dob !== '') {
            $dobErr = Validator::validPastDate($dob);
            if ($dobErr !== null) {
                $errors['date_of_birth'] = $dobErr;
            }
        }
        $emergencyPhone = trim((string)($body['emergency_contact'] ?? ''));
        if ($emergencyPhone !== '') {
            $phoneErr = Validator::validPhone($emergencyPhone);
            if ($phoneErr !== null) {
                $errors['emergency_contact'] = $phoneErr;
            }
        }

        if (!empty($errors)) {
            $firstMessage = (string)reset($errors);
            Response::error($firstMessage !== '' ? $firstMessage : 'Validation failed.', 422, $errors);
        }

        // Case-insensitive username uniqueness & email uniqueness checks
        if ($username !== '' && $this->users->findByUsername($username)) {
            Response::error('That username is already taken. Please choose another username.', 409, ['username' => 'Username is already taken.']);
        }
        if ($this->users->findByEmail($email)) {
            Response::error('An account with this email already exists.', 409, ['email' => 'Email is already registered.']);
        }

        $trackingMode = (string)($body['tracking_mode'] ?? 'both');

        // Atomic transaction: create user + starter patient profile(s) with no partial records
        try {
            $user = Database::transaction(function () use ($fullName, $email, $password, $trackingMode, $username, $dob, $emergencyPhone, $body): array {
                $createdUser = $this->users->create($fullName, $email, $password, $trackingMode, $username !== '' ? $username : null);
                $patients = new Patient();
                if ($trackingMode === 'myself') {
                    $patients->create((int)$createdUser['id'], [
                        'full_name'         => $createdUser['full_name'],
                        'date_of_birth'     => $dob !== '' ? $dob : null,
                        'emergency_contact' => $emergencyPhone !== '' ? $emergencyPhone : null,
                        'relationship'      => 'Self',
                        'avatar_color'      => '#087F75',
                    ]);
                } elseif ($trackingMode === 'someone') {
                    $careName = trim((string)($body['care_recipient_name'] ?? ''));
                    $careRel  = trim((string)($body['care_recipient_relationship'] ?? 'Family Member'));
                    $patients->create((int)$createdUser['id'], [
                        'full_name'    => $careName !== '' ? $careName : 'Loved One',
                        'relationship' => $careRel !== '' ? $careRel : 'Family Member',
                        'avatar_color' => '#2563EB',
                    ]);
                } else {
                    $patients->create((int)$createdUser['id'], [
                        'full_name'         => $createdUser['full_name'],
                        'date_of_birth'     => $dob !== '' ? $dob : null,
                        'emergency_contact' => $emergencyPhone !== '' ? $emergencyPhone : null,
                        'relationship'      => 'Self',
                        'avatar_color'      => '#087F75',
                    ]);
                    $careName = trim((string)($body['care_recipient_name'] ?? ''));
                    if ($careName !== '') {
                        $careRel = trim((string)($body['care_recipient_relationship'] ?? 'Family Member'));
                        $patients->create((int)$createdUser['id'], [
                            'full_name'    => $careName,
                            'relationship' => $careRel !== '' ? $careRel : 'Family Member',
                            'avatar_color' => '#2563EB',
                        ]);
                    }
                }
                return $createdUser;
            });
        } catch (\PDOException $e) {
            if ((string)$e->getCode() === '23000') {
                Response::error('That username or email is already registered.', 409);
            }
            throw $e;
        }

        $platform = (string)($body['platform'] ?? $req['platform'] ?? 'web');
        $payload = ['user' => $user];

        if ($platform === 'android' || !empty($body['issue_token'])) {
            $deviceName = (string)($body['device_name'] ?? 'Android Device');
            $ttl = (int)($this->securityConfig['api_token_ttl_days'] ?? 30);
            $payload['token'] = $this->users->createApiToken((int)$user['id'], $deviceName, 'android', $ttl);
            $payload['token_type'] = 'Bearer';
        } else {
            Session::start($this->securityConfig);
            Session::loginUser($user);
            $payload['csrf_token'] = Session::csrfToken();
        }

        SystemLogger::log(
            'user_registered',
            'account',
            'User account created',
            'success',
            (int)$user['id'],
            (string)($user['role'] ?? 'user'),
            'user',
            (int)$user['id'],
            ['platform' => $platform, 'tracking_mode' => $trackingMode]
        );

        Response::success($payload, 'Account registered successfully.', 201);
    }

    public function login(array $req): void
    {
        // 1-2. Receive and validate request structure
        $body = $req['body'];
        $rawIdentifier = (string)($body['email'] ?? $body['username'] ?? $body['identifier'] ?? '');
        $password = (string)($body['password'] ?? '');

        if (trim($rawIdentifier) === '' || $password === '') {
            Response::error('Email or username and password are required.', 422);
        }

        $rlCfg = $this->rateLimitConfig();

        // 3. Identify trusted client IP (only trusts forwarding headers from configured trusted proxies)
        $ip = RateLimiter::clientIp((array)($rlCfg['trusted_proxies'] ?? []));

        // 4. Layer 1: IP-based login rate limit (counts ALL attempts before expensive auth processing)
        $loginIpMax = (int)($rlCfg['login_ip_max'] ?? 20);
        $loginIpWin = (int)($rlCfg['login_ip_window'] ?? 900);
        $ipStatus = RateLimiter::consumeIpLimit('login', $ip, $loginIpMax, $loginIpWin, $rlCfg);
        RateLimiter::sendHeaders($ipStatus, true);

        if (!$ipStatus['allowed']) {
            SystemLogger::log(
                'login_ip_rate_limited',
                'security',
                'IP-based login rate limit exceeded',
                'warning',
                null,
                'guest',
                'auth',
                null,
                ['layer' => 'ip', 'retry_after_seconds' => $ipStatus['retry_after_seconds']]
            );
            Response::error(
                'Too many login attempts. Please wait before trying again.',
                429,
                ['retry_after_seconds' => $ipStatus['retry_after_seconds']]
            );
        }

        // 5-7. Normalize identifier & check Layer 2 account-based progressive cooldown (registered & unregistered alike)
        $identifier = RateLimiter::normalizeIdentifier($rawIdentifier);
        $cooldown = RateLimiter::checkAccountCooldown($identifier, $rlCfg);

        if (!$cooldown['allowed']) {
            RateLimiter::sendHeaders($cooldown, false);
            SystemLogger::log(
                'login_account_cooldown',
                'security',
                'Login attempt blocked during active progressive cooldown',
                'warning',
                null,
                'guest',
                'auth',
                null,
                ['layer' => 'account', 'retry_after_seconds' => $cooldown['retry_after_seconds']]
            );
            Response::error(
                'Too many failed login attempts. Please wait before trying again.',
                429,
                ['retry_after_seconds' => $cooldown['retry_after_seconds']]
            );
        }

        // 8. Perform authentication with constant-time dummy verification on missing user (prevents timing enumeration)
        $user = $this->users->findByIdentifier($identifier);
        $hashToVerify = $user ? (string)$user['password_hash'] : self::DUMMY_PASSWORD_HASH;
        $passwordValid = password_verify($password, $hashToVerify);

        // 9. On failure: record Layer 2 failure for BOTH registered and unregistered identifiers; return identical 401
        if (!$user || !$passwordValid) {
            $failState = RateLimiter::recordAccountFailure($identifier, $rlCfg);
            SystemLogger::log(
                'failed_login',
                'authentication',
                'Failed login attempt',
                'warning',
                $user ? (int)$user['id'] : null,
                $user ? (string)$user['role'] : 'guest',
                'auth',
                $user ? (int)$user['id'] : null,
                ['failure_count' => $failState['attempts'], 'cooldown_triggered' => $failState['cooldown_triggered']]
            );

            if (!empty($failState['cooldown_triggered'])) {
                RateLimiter::sendHeaders($failState, false);
                SystemLogger::log(
                    'login_account_cooldown',
                    'security',
                    'Progressive account cooldown triggered after repeated failed logins',
                    'warning',
                    $user ? (int)$user['id'] : null,
                    $user ? (string)$user['role'] : 'guest',
                    'auth',
                    $user ? (int)$user['id'] : null,
                    ['layer' => 'account', 'cooldown_seconds' => $failState['cooldown_seconds'], 'failure_count' => $failState['attempts']]
                );
                Response::error(
                    'Too many failed login attempts. Please wait before trying again.',
                    429,
                    ['retry_after_seconds' => $failState['retry_after_seconds']]
                );
            }

            Response::error('Invalid email/username or password.', 401);
        }

        if ((int)$user['is_active'] !== 1) {
            SystemLogger::log('disabled_account_login', 'authentication', 'Login blocked for deactivated account', 'warning', (int)$user['id'], (string)$user['role'], 'user', (int)$user['id']);
            Response::error('This account is disabled.', 403);
        }

        // 10. On success: reset Layer 2 account failed-login state (Layer 1 IP counter remains intact as designed)
        RateLimiter::clearAccountFailures($identifier, $rlCfg);
        $this->users->updateLastLogin((int)$user['id']);

        $safeUser = [
            'id'            => (int)$user['id'],
            'full_name'     => (string)$user['full_name'],
            'email'         => (string)$user['email'],
            'role'          => (string)$user['role'],
            'tracking_mode' => (string)$user['tracking_mode'],
        ];

        $platform = (string)($body['platform'] ?? $req['platform'] ?? 'web');
        $payload = ['user' => $safeUser];

        if ($platform === 'android' || !empty($body['issue_token'])) {
            $deviceName = (string)($body['device_name'] ?? 'Android Device');
            $ttl = (int)($this->securityConfig['api_token_ttl_days'] ?? 30);
            $payload['token'] = $this->users->createApiToken((int)$user['id'], $deviceName, 'android', $ttl);
            $payload['token_type'] = 'Bearer';
        } else {
            Session::start($this->securityConfig);
            Session::loginUser($safeUser);
            $payload['csrf_token'] = Session::csrfToken();
        }

        $isAdmin = ($safeUser['role'] === 'admin');
        SystemLogger::log(
            $isAdmin ? 'admin_login' : 'user_login',
            $isAdmin ? 'admin' : 'authentication',
            $isAdmin ? 'Administrator signed in' : 'User signed in successfully',
            'success',
            (int)$safeUser['id'],
            (string)$safeUser['role'],
            'user',
            (int)$safeUser['id'],
            ['platform' => $platform]
        );

        Response::success($payload, 'Signed in successfully.');
    }

    public function logout(array $req): void
    {
        Session::start($this->securityConfig);
        $current = Session::user();
        if ($current) {
            $isAdmin = (($current['role'] ?? '') === 'admin');
            SystemLogger::log(
                $isAdmin ? 'admin_logout' : 'user_logout',
                $isAdmin ? 'admin' : 'authentication',
                $isAdmin ? 'Administrator signed out' : 'User signed out',
                'success',
                (int)$current['id'],
                (string)$current['role'],
                'user',
                (int)$current['id']
            );
        }

        $authHeader = $req['headers']['authorization'] ?? '';
        if (str_starts_with($authHeader, 'Bearer ')) {
            $plainToken = trim(substr($authHeader, 7));
            if ($plainToken !== '') {
                $this->users->revokeApiToken($plainToken);
            }
        }

        Session::destroy();

        Response::success(null, 'Signed out successfully.');
    }

    public function me(array $req): void
    {
        $user = $this->users->findById((int)$req['user']['id']);
        Response::success([
            'user'       => $user,
            'auth_mode'  => $req['auth_mode'],
            'csrf_token' => $req['auth_mode'] === 'session' ? Session::csrfToken() : null,
        ]);
    }
}
