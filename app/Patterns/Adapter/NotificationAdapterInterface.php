<?php
declare(strict_types=1);

namespace App\Patterns\Adapter;

/**
 * PATTERN 2: ADAPTER (Structural Design Pattern)
 * Target interface expected by MediKin's notification layer.
 * Translates common MediKin reminder requests into platform-specific operations.
 */
interface NotificationAdapterInterface
{
    /**
     * Translate a MediKin reminder into a platform-specific scheduled payload.
     */
    public function scheduleReminder(array $medication, string $scheduledTime, array $context = []): array;

    /**
     * Translate an immediate MediKin alert into a platform-specific dispatch payload.
     */
    public function sendImmediateReminder(array $medication, array $context = []): array;

    /**
     * Cancel a previously scheduled reminder on the target platform.
     */
    public function cancelReminder(int $notificationId): array;
}
