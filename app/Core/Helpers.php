<?php
declare(strict_types=1);

namespace App\Core;

use DateInterval;
use DateTimeImmutable;

/**
 * MediKin Reusable Domain & Utility Functions.
 * Explicitly demonstrates meaningful PHP conditionals (if/elseif/else, switch, match),
 * loops (foreach, for, while, do-while), date/schedule calculations, adherence statistics,
 * and XSS escaping.
 */
final class Helpers
{
    /**
     * Escape output for safe HTML rendering (XSS protection).
     */
    public static function e(?string $value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Time-of-day greeting using if / elseif / else.
     */
    public static function greetingForHour(int $hour): string
    {
        if ($hour >= 5 && $hour < 12) {
            return 'Good morning';
        } elseif ($hour >= 12 && $hour < 18) {
            return 'Good afternoon';
        } else {
            return 'Good evening';
        }
    }

    /**
     * Map activity status to UI badge metadata using PHP 8 match expression.
     */
    public static function statusMeta(string $status): array
    {
        return match ($status) {
            'taken'     => ['label' => 'Taken',     'color' => 'green',  'affects_inventory' => true],
            'given'     => ['label' => 'Given',     'color' => 'teal',   'affects_inventory' => true],
            'skipped'   => ['label' => 'Skipped',   'color' => 'slate',  'affects_inventory' => false],
            'missed'    => ['label' => 'Missed',    'color' => 'red',    'affects_inventory' => false],
            default     => ['label' => 'Scheduled', 'color' => 'amber',  'affects_inventory' => false],
        };
    }

    /**
     * Human-readable repeat pattern label using switch statement.
     */
    public static function repeatPatternLabel(string $pattern): string
    {
        switch ($pattern) {
            case 'once_daily':
                return 'Once daily';
            case 'multiple_daily':
                return 'Multiple times daily';
            case 'weekdays':
                return 'Selected weekdays';
            case 'custom_times':
                return 'Custom times';
            case 'interval_hours':
                return 'Every N hours';
            case 'specific_dates':
                return 'Specific dates';
            case 'prn':
                return 'As needed (PRN)';
            default:
                return 'Scheduled';
        }
    }

    /**
     * Generate medication occurrence datetimes for a schedule across a date window.
     * Demonstrates foreach, for, while, and do-while loops in real scheduling logic.
     *
     * @return array<int, array{scheduled_date:string, scheduled_time:string, scheduled_at:string}>
     */
    public static function generateOccurrenceSlots(array $schedule, string $rangeStart, string $rangeEnd): array
    {
        $pattern = (string)($schedule['repeat_pattern'] ?? 'once_daily');
        if ($pattern === 'prn') {
            // PRN medications never generate automatic missed occurrences
            return [];
        }

        $times = is_array($schedule['scheduled_times'])
            ? $schedule['scheduled_times']
            : (json_decode((string)($schedule['scheduled_times'] ?? '[]'), true) ?: []);

        $weekdays = is_array($schedule['selected_weekdays'] ?? null)
            ? $schedule['selected_weekdays']
            : (json_decode((string)($schedule['selected_weekdays'] ?? '[]'), true) ?: []);

        $specificDates = is_array($schedule['specific_dates'] ?? null)
            ? $schedule['specific_dates']
            : (json_decode((string)($schedule['specific_dates'] ?? '[]'), true) ?: []);

        $schedStart = new DateTimeImmutable((string)$schedule['start_date']);
        $winStart   = new DateTimeImmutable($rangeStart);
        $effectiveStart = $winStart > $schedStart ? $winStart : $schedStart;

        $winEnd = new DateTimeImmutable($rangeEnd);
        if (!empty($schedule['end_date'])) {
            $schedEnd = new DateTimeImmutable((string)$schedule['end_date']);
            $effectiveEnd = $winEnd < $schedEnd ? $winEnd : $schedEnd;
        } else {
            $effectiveEnd = $winEnd;
        }

        if ($effectiveStart > $effectiveEnd) {
            return [];
        }

        $slots = [];

        if ($pattern === 'specific_dates') {
            foreach ($specificDates as $d) {
                if (!Validator::validDate((string)$d)) {
                    continue;
                }
                $dt = new DateTimeImmutable((string)$d);
                if ($dt < $effectiveStart || $dt > $effectiveEnd) {
                    continue;
                }
                foreach ($times as $t) {
                    $normTime = strlen((string)$t) === 5 ? $t . ':00' : (string)$t;
                    $slots[] = [
                        'scheduled_date' => $dt->format('Y-m-d'),
                        'scheduled_time' => $normTime,
                        'scheduled_at'   => $dt->format('Y-m-d') . ' ' . $normTime,
                    ];
                }
            }
            return $slots;
        }

        if ($pattern === 'interval_hours') {
            $intervalHours = max(1, (int)($schedule['interval_hours'] ?? 8));
            $firstTime = !empty($times[0]) ? (string)$times[0] : '08:00';
            $cursor = new DateTimeImmutable($effectiveStart->format('Y-m-d') . ' ' . $firstTime);
            $limit  = new DateTimeImmutable($effectiveEnd->format('Y-m-d') . ' 23:59:59');

            // do-while loop stepping through fixed hour intervals
            do {
                $slots[] = [
                    'scheduled_date' => $cursor->format('Y-m-d'),
                    'scheduled_time' => $cursor->format('H:i:s'),
                    'scheduled_at'   => $cursor->format('Y-m-d H:i:s'),
                ];
                $cursor = $cursor->add(new DateInterval('PT' . $intervalHours . 'H'));
            } while ($cursor <= $limit);

            return $slots;
        }

        // Standard daily / multiple_daily / weekdays / custom_times using while loop
        $currentDay = $effectiveStart;
        while ($currentDay <= $effectiveEnd) {
            $dayOfWeek = (int)$currentDay->format('w'); // 0=Sun..6=Sat
            $allowedDay = true;
            if ($pattern === 'weekdays') {
                // Default to Mon–Fri (1..5) if no specific weekdays were supplied so Calendar never marks all 7 days
                $effectiveWeekdays = !empty($weekdays) ? array_map('intval', $weekdays) : [1, 2, 3, 4, 5];
                $allowedDay = in_array($dayOfWeek, $effectiveWeekdays, true);
            }

            if ($allowedDay) {
                $count = count($times);
                for ($i = 0; $i < $count; $i++) {
                    $t = (string)$times[$i];
                    if (!Validator::validTime($t)) {
                        continue;
                    }
                    $normTime = strlen($t) === 5 ? $t . ':00' : $t;
                    $slots[] = [
                        'scheduled_date' => $currentDay->format('Y-m-d'),
                        'scheduled_time' => $normTime,
                        'scheduled_at'   => $currentDay->format('Y-m-d') . ' ' . $normTime,
                    ];
                }
            }

            $currentDay = $currentDay->add(new DateInterval('P1D'));
        }

        return $slots;
    }

    /**
     * Calculate adherence percentage from scheduled vs completed (Taken + Given) counts.
     */
    public static function calculateAdherence(int $completedDoses, int $totalScheduledDoses): float
    {
        if ($totalScheduledDoses <= 0) {
            return 0.0;
        }
        $pct = ($completedDoses / $totalScheduledDoses) * 100.0;
        return round(min(100.0, max(0.0, $pct)), 1);
    }

    /**
     * Estimate remaining days of supply when daily dose consumption is known.
     */
    public static function estimateDaysRemaining(float $availableQty, float $dailyConsumption): ?int
    {
        if ($dailyConsumption <= 0.0) {
            return null;
        }
        return (int)floor($availableQty / $dailyConsumption);
    }

    /**
     * Generate a RFC 4122 v4 UUID for client/server idempotency.
     */
    public static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
