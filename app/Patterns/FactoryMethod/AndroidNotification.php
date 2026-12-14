<?php
declare(strict_types=1);

namespace App\Patterns\FactoryMethod;

use App\Core\Database;
use App\Patterns\Adapter\AndroidNotificationAdapter;
use App\Patterns\Adapter\NotificationAdapterInterface;

/**
 * Concrete Product #2: Native Android Platform Notification.
 * Persists Android reminders in MySQL and delegates native AlarmManager payload translation
 * to AndroidNotificationAdapter.
 */
final class AndroidNotification implements NotificationInterface
{
    private NotificationAdapterInterface $adapter;

    public function __construct(?NotificationAdapterInterface $adapter = null)
    {
        $this->adapter = $adapter ?? new AndroidNotificationAdapter();
    }

    public function sendNotification(array $reminder): array
    {
        $medication = $reminder['medication'] ?? ['name' => $reminder['title'] ?? 'Medication'];
        $payload = $this->adapter->sendImmediateReminder($medication, $reminder);
        $id = $this->persist($reminder, $payload, 'sent', date('Y-m-d H:i:s'));

        return [
            'id'       => $id,
            'platform' => 'android',
            'status'   => 'sent',
            'payload'  => $payload,
        ];
    }

    public function scheduleNotification(array $reminder): array
    {
        $medication   = $reminder['medication'] ?? ['name' => $reminder['title'] ?? 'Medication'];
        $scheduledFor = (string)($reminder['scheduled_for'] ?? date('Y-m-d H:i:s'));
        $payload      = $this->adapter->scheduleReminder($medication, $scheduledFor, $reminder);
        $id           = $this->persist($reminder, $payload, 'scheduled', null);

        return [
            'id'            => $id,
            'platform'      => 'android',
            'status'        => 'scheduled',
            'scheduled_for' => $scheduledFor,
            'payload'       => $payload,
        ];
    }

    public function cancelNotification(int $notificationId, int $userId): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            "UPDATE notifications SET status = 'cancelled' WHERE id = :id AND user_id = :uid AND platform = 'android'"
        );
        $stmt->execute([':id' => $notificationId, ':uid' => $userId]);
        $this->adapter->cancelReminder($notificationId);
        return $stmt->rowCount() > 0;
    }

    private function persist(array $reminder, array $payload, string $status, ?string $sentAt): int
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO notifications
                (user_id, patient_id, medication_id, occurrence_id, platform, notification_type, title, body, payload, scheduled_for, sent_at, status)
             VALUES
                (:user_id, :patient_id, :medication_id, :occurrence_id, :platform, :type, :title, :body, :payload, :scheduled_for, :sent_at, :status)'
        );
        $stmt->execute([
            ':user_id'       => (int)$reminder['user_id'],
            ':patient_id'    => isset($reminder['patient_id']) ? (int)$reminder['patient_id'] : null,
            ':medication_id' => isset($reminder['medication_id']) ? (int)$reminder['medication_id'] : null,
            ':occurrence_id' => isset($reminder['occurrence_id']) ? (int)$reminder['occurrence_id'] : null,
            ':platform'      => 'android',
            ':type'          => (string)($reminder['notification_type'] ?? 'reminder'),
            ':title'         => (string)($reminder['title'] ?? ($payload['content_title'] ?? 'MediKin Reminder')),
            ':body'          => (string)($reminder['body'] ?? ($payload['content_text'] ?? 'Scheduled medication reminder')),
            ':payload'       => json_encode($payload, JSON_UNESCAPED_UNICODE),
            ':scheduled_for' => (string)($reminder['scheduled_for'] ?? date('Y-m-d H:i:s')),
            ':sent_at'       => $sentAt,
            ':status'        => $status,
        ]);
        return (int)$pdo->lastInsertId();
    }
}
