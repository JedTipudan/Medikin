<?php
declare(strict_types=1);

namespace App\Patterns\FactoryMethod;

use InvalidArgumentException;

/**
 * PATTERN 1: FACTORY METHOD (Creational Design Pattern)
 * Creates the appropriate NotificationInterface implementation based on target platform
 * without coupling calling controllers to concrete classes.
 */
final class NotificationFactory
{
    public static function createNotification(string $platform): NotificationInterface
    {
        return match (strtolower(trim($platform))) {
            'web'     => new WebNotification(),
            'android' => new AndroidNotification(),
            default   => throw new InvalidArgumentException("Unsupported notification platform: {$platform}"),
        };
    }
}
