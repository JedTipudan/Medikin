<?php
declare(strict_types=1);

namespace App\Patterns\Adapter;

/**
 * Adaptee #2: Native Android AlarmManager + NotificationChannel Contract.
 * Uses Android-specific concepts (channelId, alarmRequestCode, triggerAtMillis, importance)
 * which are incompatible with MediKin's common NotificationAdapterInterface.
 */
final class AndroidLocalNotificationApi
{
    public function createExactAlarmIntent(
        string $channelId,
        int $requestCode,
        string $contentTitle,
        string $contentText,
        int $triggerAtMillis,
        string $priority
    ): array {
        return [
            'transport'        => 'android_alarm_manager_local',
            'channel_id'       => $channelId,
            'request_code'     => $requestCode,
            'content_title'    => $contentTitle,
            'content_text'     => $contentText,
            'trigger_at_ms'    => $triggerAtMillis,
            'priority'         => $priority,
            'auto_cancel'      => true,
            'exact_allow_idle' => true,
        ];
    }

    public function cancelPendingAlarm(int $requestCode): array
    {
        return [
            'transport'    => 'android_alarm_manager_local',
            'action'       => 'cancel_pending_intent',
            'request_code' => $requestCode,
        ];
    }
}
