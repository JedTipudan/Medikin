<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class Notification
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function upcomingForUser(int $userId, int $limit = 15): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT n.*, m.name AS medication_name, p.full_name AS patient_name
             FROM notifications n
             LEFT JOIN medications m ON m.id = n.medication_id
             LEFT JOIN patients p ON p.id = n.patient_id
             WHERE n.user_id = :uid AND n.status IN ("scheduled", "sent")
             ORDER BY n.scheduled_for DESC
             LIMIT :lim'
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
