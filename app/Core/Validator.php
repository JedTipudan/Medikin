<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Server-Side Input Validation Functions.
 */
final class Validator
{
    public static function requireFields(array $data, array $fields): array
    {
        $errors = [];
        foreach ($fields as $field) {
            if (!isset($data[$field]) || (is_string($data[$field]) && trim($data[$field]) === '')) {
                $errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' is required.';
            }
        }
        return $errors;
    }

    public static function email(string $value): bool
    {
        return filter_var(trim($value), FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function passwordStrong(string $password): ?string
    {
        if (strlen($password) < 8) {
            return 'Password must be at least 8 characters long.';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            return 'Password must contain at least one letter and one number.';
        }
        return null;
    }

    public static function inEnum(string $value, array $allowed): bool
    {
        return in_array($value, $allowed, true);
    }

    public static function positiveNumber(mixed $value): bool
    {
        return is_numeric($value) && (float)$value > 0;
    }

    public static function nonNegativeNumber(mixed $value): bool
    {
        return is_numeric($value) && (float)$value >= 0;
    }

    public static function validDate(?string $date): bool
    {
        if ($date === null || $date === '') {
            return true;
        }
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        return $dt !== false && $dt->format('Y-m-d') === $date;
    }

    public static function validUsername(string $username): ?string
    {
        $u = trim($username);
        if (strlen($u) < 3 || strlen($u) > 40) {
            return 'Username must be between 3 and 40 characters.';
        }
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $u)) {
            return 'Username may only contain letters, numbers, dots, underscores, and hyphens.';
        }
        return null;
    }

    public static function validPastDate(string $date): ?string
    {
        if (!self::validDate($date)) {
            return 'Date of birth must be a valid date (YYYY-MM-DD).';
        }
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        $today = new \DateTimeImmutable('today');
        $minDate = new \DateTimeImmutable('1900-01-01');
        if ($dt === false || $dt > $today) {
            return 'Date of birth cannot be in the future.';
        }
        if ($dt < $minDate) {
            return 'Please enter a realistic date of birth.';
        }
        return null;
    }

    public static function validPhone(string $phone): ?string
    {
        $clean = trim($phone);
        if ($clean === '') {
            return 'Emergency phone number is required.';
        }
        $digits = preg_replace('/\D+/', '', $clean) ?? '';
        if (strlen($digits) < 7 || strlen($digits) > 15) {
            return 'Emergency phone must contain 7 to 15 digits.';
        }
        if (!preg_match('/^[0-9+\-\s()]+$/', $clean)) {
            return 'Emergency phone contains invalid characters.';
        }
        return null;
    }

    public static function validTime(string $time): bool
    {
        return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $time);
    }

    public static function sanitizeString(?string $value, int $maxLength = 255): string
    {
        $clean = trim((string)($value ?? ''));
        if (mb_strlen($clean) > $maxLength) {
            $clean = mb_substr($clean, 0, $maxLength);
        }
        return $clean;
    }
}
