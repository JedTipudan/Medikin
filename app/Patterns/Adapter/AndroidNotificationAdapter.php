<?php
declare(strict_types=1);

namespace App\Patterns\Adapter;

/**
 * Concrete Adapter #2: Adapts AndroidLocalNotificationApi to NotificationAdapterInterface.
 */
final class AndroidNotificationAdapter implements NotificationAdapterInterface
{
    private AndroidLocalNotificationApi $androidApi;

    public function __construct(?AndroidLocalNotificationApi $androidApi = null)
    {
        $this->androidApi = $androidApi ?? new AndroidLocalNotificationApi();
    }

    public function scheduleReminder(array $medication, string $scheduledTime, array $context = []): array
    {
        $medName     = (string)($medication['name'] ?? 'Medication');
        $dosage      = trim((string)($medication['prescribed_dosage'] ?? '1') . ' ' . (string)($medication['unit'] ?? 'dose'));
        $patient     = (string)($context['patient_name'] ?? 'Patient');
        $requestCode = (int)($context['notification_id'] ?? random_int(1000, 999999));
        $triggerMs   = (int)(strtotime($scheduledTime) * 1000);

        return $this->androidApi->createExactAlarmIntent(
            'medikin_reminders_channel',
            $requestCode,
            "Time for {$medName}",
            "{$patient}: {$dosage} scheduled at " . date('g:i A', strtotime($scheduledTime)),
            $triggerMs,
            'HIGH'
        );
    }

    public function sendImmediateReminder(array $medication, array $context = []): array
    {
        return $this->scheduleReminder($medication, date('Y-m-d H:i:s'), $context);
    }

    public function cancelReminder(int $notificationId): array
    {
        return $this->androidApi->cancelPendingAlarm($notificationId);
    }
}
