<?php
declare(strict_types=1);

namespace App\Patterns\FactoryMethod;

/**
 * PATTERN 1: FACTORY METHOD (Creational Design Pattern)
 * Product interface implemented by platform-specific notification classes.
 */
interface NotificationInterface
{
    public function sendNotification(array $reminder): array;

    public function scheduleNotification(array $reminder): array;

    public function cancelNotification(int $notificationId, int $userId): bool;
}
