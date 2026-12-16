<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Session;
use App\Core\SystemLogger;
use App\Models\Patient;
use App\Models\User;

/**
 * Google OAuth 2.0 Authentication Controller (External API Integration)
 * Uses pure PHP cURL with Google's OpenID Connect endpoints — no external Composer libraries required.
 */
final class GoogleAuthController
{
    private array $config;
    private string $baseUrl;

    public function __construct(array $config, string $baseUrl = '')
    {
        $this->config  = $config;
        $this->baseUrl = $baseUrl;
    }

    public function isConfigured(): bool
    {
        $g = $this->config['google'] ?? [];
        return !empty($g['client_id']) && !empty($g['client_secret']);
    }

    private function resolveRedirectUri(): string
    {
        $configured = trim((string)($this->config['google']['redirect_uri'] ?? ''));
        if ($configured !== '') {
            return $configured;
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
            || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

        $scheme = $isHttps ? 'https' : 'http';
        $host   = (string)($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost');

        return $scheme . '://' . $host . $this->baseUrl . '/auth/google/callback';
    }

    private function redirectTo(string $path): never
    {
        header('Location: ' . $this->baseUrl . $path);
        exit;
    }

    /**
     * Step 1: Redirect user to Google's OAuth 2.0 consent screen with a CSRF state token.
     */
    public function redirect(): never
    {
        if (!$this->isConfigured()) {
            Session::setFlash('warning', 'Google Sign-In is not configured yet. Please set GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET in your environment variables.');
            $this->redirectTo('/login');
        }

        $state = bin2hex(random_bytes(24));
        $_SESSION['google_oauth_state'] = $state;

        $mode = (string)($_GET['mode'] ?? '');
        if (in_array($mode, ['myself', 'someone', 'both'], true)) {
            $_SESSION['google_oauth_mode'] = $mode;
        }

        $params = http_build_query([
            'client_id'     => (string)$this->config['google']['client_id'],
            'redirect_uri'  => $this->resolveRedirectUri(),
            'response_type' => 'code',
            'scope'         => 'openid email profile',
            'state'         => $state,
            'prompt'        => 'select_account',
            'access_type'   => 'online',
        ]);

        header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $params);
        exit;
    }

    /**
     * Step 2: Handle Google OAuth 2.0 callback, verify state, exchange code, and sign in or register user.
     */
    public function callback(): never
    {
        if (!$this->isConfigured()) {
            Session::setFlash('warning', 'Google Sign-In is not configured.');
            $this->redirectTo('/login');
        }

        if (!empty($_GET['error'])) {
            Session::setFlash('warning', 'Google sign-in was cancelled or denied.');
            $this->redirectTo('/login');
        }

        $returnedState = (string)($_GET['state'] ?? '');
        $expectedState = (string)($_SESSION['google_oauth_state'] ?? '');
        unset($_SESSION['google_oauth_state']);

        if ($returnedState === '' || $expectedState === '' || !hash_equals($expectedState, $returnedState)) {
            SystemLogger::log('google_oauth_state_mismatch', 'security', 'Google OAuth state verification failed', 'warning', null, 'guest', 'auth', null);
            Session::setFlash('warning', 'Security check failed (invalid OAuth state). Please try signing in with Google again.');
            $this->redirectTo('/login');
        }

        $code = trim((string)($_GET['code'] ?? ''));
        if ($code === '') {
            Session::setFlash('warning', 'Missing authorization code from Google.');
            $this->redirectTo('/login');
        }

        // Exchange authorization code for access token
        $tokenResponse = $this->httpPostForm('https://oauth2.googleapis.com/token', [
            'code'          => $code,
            'client_id'     => (string)$this->config['google']['client_id'],
            'client_secret' => (string)$this->config['google']['client_secret'],
            'redirect_uri'  => $this->resolveRedirectUri(),
            'grant_type'    => 'authorization_code',
        ]);

        $accessToken = (string)($tokenResponse['access_token'] ?? '');
        if ($accessToken === '') {
            SystemLogger::log('google_oauth_token_error', 'authentication', 'Failed to exchange Google OAuth code for token', 'warning', null, 'guest', 'auth', null);
            Session::setFlash('warning', 'Could not complete Google authentication. Verify your OAuth Redirect URI and credentials.');
            $this->redirectTo('/login');
        }

        // Fetch verified user profile from Google OpenID Connect userinfo endpoint
        $profile = $this->httpGetJson('https://openidconnect.googleapis.com/v1/userinfo', $accessToken);
        $email = strtolower(trim((string)($profile['email'] ?? '')));
        $emailVerified = !empty($profile['email_verified']);
        $fullName = trim((string)($profile['name'] ?? ''));

        if ($email === '' || !$emailVerified) {
            Session::setFlash('warning', 'Your Google account must have a verified email address to sign in.');
            $this->redirectTo('/login');
        }
        if ($fullName === '') {
            $fullName = strstr($email, '@', true) ?: 'MediKin User';
        }

        $users = new User();
        $existing = $users->findByEmail($email);

        if ($existing !== null) {
            if ((int)$existing['is_active'] !== 1) {
                SystemLogger::log('disabled_account_google_login', 'authentication', 'Google login blocked for deactivated account', 'warning', (int)$existing['id'], (string)$existing['role'], 'user', (int)$existing['id']);
                Session::setFlash('warning', 'This account is disabled. Please contact an administrator.');
                $this->redirectTo('/login');
            }

            $users->updateLastLogin((int)$existing['id']);
            $safeUser = [
                'id'            => (int)$existing['id'],
                'full_name'     => (string)$existing['full_name'],
                'email'         => (string)$existing['email'],
                'role'          => (string)$existing['role'],
                'tracking_mode' => (string)$existing['tracking_mode'],
            ];

            Session::loginUser($safeUser);
            SystemLogger::log('google_login', 'authentication', 'User signed in via Google OAuth 2.0', 'success', $safeUser['id'], $safeUser['role'], 'user', $safeUser['id']);

            $this->redirectTo($safeUser['role'] === 'admin' ? '/admin' : '/dashboard');
        }

        // New Google user: create account + default Self patient profile atomically
        $trackingMode = (string)($_SESSION['google_oauth_mode'] ?? 'both');
        unset($_SESSION['google_oauth_mode']);
        if (!in_array($trackingMode, ['myself', 'someone', 'both'], true)) {
            $trackingMode = 'both';
        }

        $randomPassword = bin2hex(random_bytes(24));
        $createdUser = Database::transaction(function () use ($users, $fullName, $email, $randomPassword, $trackingMode): array {
            $u = $users->create($fullName, $email, $randomPassword, $trackingMode, null);
            $patients = new Patient();
            $patients->create((int)$u['id'], [
                'full_name'    => $u['full_name'],
                'relationship' => 'Self',
                'avatar_color' => '#087F75',
            ]);
            return $u;
        });

        $users->updateLastLogin((int)$createdUser['id']);
        Session::loginUser($createdUser);
        SystemLogger::log('google_user_registered', 'account', 'User registered via Google OAuth 2.0', 'success', (int)$createdUser['id'], (string)($createdUser['role'] ?? 'user'), 'user', (int)$createdUser['id']);
        Session::setFlash('info', 'Welcome to MediKin! Your account was created with Google.');

        $this->redirectTo('/dashboard');
    }

    private function httpPostForm(string $url, array $fields): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => http_build_query($fields),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
            ]);
            $raw = curl_exec($ch);
            curl_close($ch);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            return is_array($decoded) ? $decoded : [];
        }

        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/x-www-form-urlencoded\r\nAccept: application/json\r\n",
                'content'       => http_build_query($fields),
                'timeout'       => 15,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($decoded) ? $decoded : [];
    }

    private function httpGetJson(string $url, string $bearerToken): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $bearerToken, 'Accept: application/json'],
            ]);
            $raw = curl_exec($ch);
            curl_close($ch);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            return is_array($decoded) ? $decoded : [];
        }

        $ctx = stream_context_create([
            'http' => [
                'method'        => 'GET',
                'header'        => "Authorization: Bearer {$bearerToken}\r\nAccept: application/json\r\n",
                'timeout'       => 15,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($decoded) ? $decoded : [];
    }
}
