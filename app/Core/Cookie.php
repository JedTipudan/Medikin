<?php
declare(strict_types=1);

namespace App\Core;

/**
 * PHP Cookies Manager (Bonus +5 Implementation)
 * Stores ONLY non-sensitive UI preferences (theme, language, date/time format, density).
 * NEVER stores passwords, tokens, or medication/health records.
 */
final class Cookie
{
    private const ALLOWED_VALUES = [
        'medikin_theme'       => ['light', 'dark', 'system'],
        'medikin_lang'        => ['en', 'fil', 'es'],
        'medikin_time_format' => ['12h', '24h'],
        'medikin_density'     => ['comfortable', 'compact'],
    ];

    public static function setPreference(string $name, string $value, int $days = 90, bool $secure = false): bool
    {
        if (!isset(self::ALLOWED_VALUES[$name])) {
            return false;
        }
        if (!in_array($value, self::ALLOWED_VALUES[$name], true)) {
            return false;
        }

        $expires = time() + ($days * 86400);
        $_COOKIE[$name] = $value;

        return setcookie($name, $value, [
            'expires'  => $expires,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $secure,
            'httponly' => false, // Readable by theme/UI JS for instant FOUC-free rendering; contains zero sensitive data
            'samesite' => 'Lax',
        ]);
    }

    public static function getPreference(string $name, string $default): string
    {
        if (!isset(self::ALLOWED_VALUES[$name])) {
            return $default;
        }
        $raw = $_COOKIE[$name] ?? null;
        if (!is_string($raw)) {
            return $default;
        }
        $clean = trim($raw);
        return in_array($clean, self::ALLOWED_VALUES[$name], true) ? $clean : $default;
    }

    public static function deletePreference(string $name, bool $secure = false): bool
    {
        if (!isset(self::ALLOWED_VALUES[$name])) {
            return false;
        }
        unset($_COOKIE[$name]);
        return setcookie($name, '', [
            'expires'  => time() - 3600,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $secure,
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
    }

    public static function allPreferences(): array
    {
        return [
            'theme'       => self::getPreference('medikin_theme', 'light'),
            'language'    => self::getPreference('medikin_lang', 'en'),
            'time_format' => self::getPreference('medikin_time_format', '12h'),
            'density'     => self::getPreference('medikin_density', 'comfortable'),
        ];
    }
}
