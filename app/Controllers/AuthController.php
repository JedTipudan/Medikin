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
    private User $users;
    private array $securityConfig;

    public function __construct(array $securityConfig = [])
    {
        $this->users = new User();
        $this->securityConfig = $securityConfig;
    }

    public function register(array $req): void
    {
        $ip = RateLimiter::clientIp();
        if (!RateLimiter::check('register', $ip, 10, 300)) {
            Response::error('Too many registration attempts. Please try again later.', 429);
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
        $body = $req['body'];
        $identifier = strtolower(trim((string)($body['email'] ?? $body['username'] ?? $body['identifier'] ?? '')));
        $ip = RateLimiter::clientIp();

        if ($identifier === '' || empty($body['password'])) {
            Response::error('Email or username and password are required.', 422);
        }

        $user = $this->users->findByIdentifier($identifier);

        // Adaptive Rate Limiting Policy:
        // - Unknown / non-existent email or username -> STRICT IP rate limit ACTIVE (5 attempts / 5 min)
        // - Existing registered account              -> Rate limit DEACTIVATED (never blocks valid users)
        if (!$user) {
            $unknownLimit = 5;
            $windowSec = (int)($this->securityConfig['rate_limit_window'] ?? 300);
            $rl = RateLimiter::hit('login_unknown_account', $ip, $unknownLimit, $windowSec);
            RateLimiter::sendHeaders($rl, 'unknown-account-throttle');

            if (!$rl['allowed']) {
                SystemLogger::log(
                    'login_rate_limited',
                    'security',
                    'Blocked repeated login attempts with non-existent account(s)',
                    'warning',
                    null,
                    'guest',
                    'auth',
                    null,
                    ['policy' => 'unknown-account-throttle', 'attempts' => $rl['attempts'], 'retry_after_seconds' => $rl['retry_after_seconds']]
                );
                Response::error(
                    'Too many attempts with unrecognized account credentials. Please wait before trying again.',
                    429,
                    [
                        'rate_limit' => [
                            'policy'              => 'active',
                            'limit'               => $rl['limit'],
                            'remaining'           => 0,
                            'retry_after_seconds' => $rl['retry_after_seconds'],
                            'reset_at'            => $rl['reset_at'],
                        ],
                    ]
                );
            }

            SystemLogger::log(
                'failed_login',
                'authentication',
                'Failed login attempt for unrecognized account',
                'warning',
                null,
                'guest',
                'auth',
                null,
                ['remaining_attempts' => $rl['remaining']]
            );
            Response::error(
                'Invalid email/username or password.',
                401,
                [
                    'rate_limit' => [
                        'policy'    => 'active',
                        'limit'     => $rl['limit'],
                        'remaining' => $rl['remaining'],
                        'reset_at'  => $rl['reset_at'],
                    ],
                ]
            );
        }

        // Existing registered account: rate limit is deactivated
        if (!headers_sent()) {
            header('X-RateLimit-Policy: bypassed-registered-account');
        }

        if (!password_verify((string)$body['password'], (string)$user['password_hash'])) {
            SystemLogger::log(
                'failed_login',
                'authentication',
                'Failed login attempt (wrong password)',
                'warning',
                (int)$user['id'],
                (string)$user['role'],
                'auth',
                (int)$user['id']
            );
            Response::error('Invalid email/username or password.', 401);
        }
        if ((int)$user['is_active'] !== 1) {
            SystemLogger::log('disabled_account_login', 'authentication', 'Login blocked for deactivated account', 'warning', (int)$user['id'], (string)$user['role'], 'user', (int)$user['id']);
            Response::error('This account is disabled.', 403);
        }

        RateLimiter::clear('login_unknown_account', $ip);
        RateLimiter::clear('login', $ip . '|' . $identifier);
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
