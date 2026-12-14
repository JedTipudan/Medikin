<?php
declare(strict_types=1);

namespace App\Patterns\Adapter;

/**
 * Adaptee #1: Browser Web Notification / Service Worker API Contract.
 * Has a browser-specific method signature (showBrowserToast / revokeBrowserTag)
 * that is incompatible with MediKin's common NotificationAdapterInterface.
 */
final class WebBrowserNotificationApi
{
    public function buildServiceWorkerPush(
        string $tag,
        string $heading,
        string $bodyText,
        string $iconPath,
        int $triggerEpochMs,
        bool $requireInteraction
    ): array {
        return [
            'transport'           => 'web_service_worker_notification',
            'tag'                 => $tag,
            'title'               => $heading,
            'options'             => [
                'body'               => $bodyText,
                'icon'               => $iconPath,
                'badge'              => $iconPath,
                'tag'                => $tag,
                'requireInteraction' => $requireInteraction,
                'data'               => [
                    'triggerEpochMs' => $triggerEpochMs,
                    'url'            => '/calendar',
                ],
            ],
            'browser_limitation'  => 'Web notifications require browser permission and may not fire if the browser process is completely closed.',
        ];
    }

    public function revokeBrowserTag(string $tag): array
    {
        return [
            'transport' => 'web_service_worker_notification',
            'action'    => 'close_by_tag',
            'tag'       => $tag,
        ];
    }
}
