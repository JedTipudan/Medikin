<?php
declare(strict_types=1);

namespace App\Patterns\Observer;

use App\Core\Database;
use App\Core\Helpers;
use PDO;

/**
 * Concrete Observer #2: DashboardObserver
 * Synchronizes the occurrence status and refreshes the user's cached daily dashboard statistics.
 */
final class DashboardObserver implements ActivityObserverInterface
{
    public function update(ActivityEvent $event): void
    {
        $pdo = Database::getConnection();
        $activity = $event->activity;

        // 1. Update linked occurrence status
        if (!empty($activity['occurrence_id'])) {
            $upd = $pdo->prepare(
                'UPDATE medication_occurrences SET status = :status WHERE id = :oid AND user_id = :uid'
            );
            $upd->execute([
                ':status' => (string)$activity['status'],
                ':oid'    => (int)$activity['occurrence_id'],
                ':uid'    => $event->userId,
            ]);
        }

        // 2. Recompute today's adherence summary and persist in user_settings.dashboard_cache
        $today = date('Y-m-d');
        $stmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS total_today,
                SUM(CASE WHEN status IN ('taken','given') THEN 1 ELSE 0 END) AS completed_today,
                SUM(CASE WHEN status = 'skipped' THEN 1 ELSE 0 END) AS skipped_today,
                SUM(CASE WHEN status = 'missed' THEN 1 ELSE 0 END) AS missed_today,
                SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) AS pending_today
             FROM medication_occurrences
             WHERE user_id = :uid AND scheduled_date = :today AND is_prn = 0"
        );
        $stmt->execute([':uid' => $event->userId, ':today' => $today]);
        $stats = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $total     = (int)($stats['total_today'] ?? 0);
        $completed = (int)($stats['completed_today'] ?? 0);

        $cache = [
            'date'              => $today,
            'total_today'       => $total,
            'completed_today'   => $completed,
            'skipped_today'     => (int)($stats['skipped_today'] ?? 0),
            'missed_today'      => (int)($stats['missed_today'] ?? 0),
            'pending_today'     => (int)($stats['pending_today'] ?? 0),
            'adherence_percent' => Helpers::calculateAdherence($completed, $total),
            'refreshed_at'      => date('c'),
        ];

        $upsert = $pdo->prepare(
            'INSERT INTO user_settings (user_id, dashboard_cache)
             VALUES (:uid, :cache)
             ON DUPLICATE KEY UPDATE dashboard_cache = VALUES(dashboard_cache)'
        );
        $upsert->execute([
            ':uid'   => $event->userId,
            ':cache' => json_encode($cache, JSON_UNESCAPED_UNICODE),
        ]);
    }
}
