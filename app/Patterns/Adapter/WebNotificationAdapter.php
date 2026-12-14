<?php
declare(strict_types=1);

namespace App\Patterns\Adapter;

/**
 * Concrete Adapter #1: Adapts WebBrowserNotificationApi to NotificationAdapterInterface.
 */
final class WebNotificationAdapter implements NotificationAdapterInterface
{
    private WebBrowserNotificationApi $browserApi;

    public function __construct(?WebBrowserNotificationApi $browserApi = null)
    {
        $this->browserApi = $browserApi ?? new WebBrowserNotificationApi();
    }

    public function scheduleReminder(array $medication, string $scheduledTime, array $context = []): array
    {
        $medName = (string)($medication['name'] ?? 'Medication');
        $dosage  = trim((string)($medication['prescribed_dosage'] ?? '1') . ' ' . (string)($medication['unit'] ?? 'dose'));
        $patient = (string)($context['patient_name'] ?? 'Patient');
        $tag     = 'medikin-web-' . ($context['notification_id'] ?? uniqid());
        $epochMs = (int)(strtotime($scheduledTime) * 1000);

        return $this->browserApi->buildServiceWorkerPush(
            $tag,
            "Medication Reminder: {$medName}",
            "{$patient} — {$dosage} scheduled for " . date('g:i A', strtotime($scheduledTime)),
            '/assets/img/medikin-logo.svg',
            $epochMs,
            true
        );
    }

    public function sendImmediateReminder(array $medication, array $context = []): array
    {
        return $this->scheduleReminder($medication, date('Y-m-d H:i:s'), $context);
    }

    public function cancelReminder(int $notificationId): array
    {
        return $this->browserApi->revokeBrowserTag('medikin-web-' . $notificationId);
    }
}
