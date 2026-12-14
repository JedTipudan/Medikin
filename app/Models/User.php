<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class User
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, full_name, username, email, role, tracking_mode, is_active, last_login_at, created_at
             FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => strtolower(trim($email))]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findByUsername(string $username): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE username_normalized = :u LIMIT 1');
        $stmt->execute([':u' => strtolower(trim($username))]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findByIdentifier(string $identifier): ?array
    {
        $norm = strtolower(trim($identifier));
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE email = :e OR username_normalized = :u LIMIT 1');
        $stmt->execute([':e' => $norm, ':u' => $norm]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function create(string $fullName, string $email, string $plainPassword, string $trackingMode = 'both', ?string $username = null): array
    {
        $hash = password_hash($plainPassword, PASSWORD_DEFAULT);
        $cleanUsername = $username !== null && trim($username) !== ''
            ? trim($username)
            : preg_replace('/[^a-zA-Z0-9._-]/', '', strstr($email, '@', true) ?: 'user') . '_' . random_int(100, 999);
        $normUsername = strtolower($cleanUsername);

        $stmt = $this->pdo->prepare(
            'INSERT INTO users (full_name, username, username_normalized, email, password_hash, role, tracking_mode)
             VALUES (:name, :uname, :unorm, :email, :hash, :role, :mode)'
        );
        $stmt->execute([
            ':name'  => trim($fullName),
            ':uname' => $cleanUsername,
            ':unorm' => $normUsername,
            ':email' => strtolower(trim($email)),
            ':hash'  => $hash,
            ':role'  => 'user',
            ':mode'  => in_array($trackingMode, ['myself', 'someone', 'both'], true) ? $trackingMode : 'both',
        ]);
        $id = (int)$this->pdo->lastInsertId();

        // Create default user_settings row
        $set = $this->pdo->prepare('INSERT IGNORE INTO user_settings (user_id) VALUES (:uid)');
        $set->execute([':uid' => $id]);

        return $this->findById($id) ?? ['id' => $id, 'full_name' => $fullName, 'username' => $cleanUsername, 'email' => $email, 'role' => 'user'];
    }

    public function updateLastLogin(int $id): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
        $stmt->execute([':id' => $id]);
    }

    public function updateProfile(int $id, string $fullName, string $trackingMode): ?array
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users SET full_name = :name, tracking_mode = :mode WHERE id = :id'
        );
        $stmt->execute([
            ':name' => trim($fullName),
            ':mode' => in_array($trackingMode, ['myself', 'someone', 'both'], true) ? $trackingMode : 'both',
            ':id'   => $id,
        ]);
        return $this->findById($id);
    }

    /**
     * Issue a revocable opaque API token for Native Android / API clients.
     * Only the SHA-256 hash is persisted in MySQL; the plain token is returned once.
     */
    public function createApiToken(int $userId, string $deviceName = 'Android Device', string $platform = 'android', int $ttlDays = 30): string
    {
        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);
        $expiresAt = date('Y-m-d H:i:s', time() + ($ttlDays * 86400));

        $stmt = $this->pdo->prepare(
            'INSERT INTO api_tokens (user_id, token_hash, device_name, platform, expires_at)
             VALUES (:uid, :hash, :dev, :plat, :exp)'
        );
        $stmt->execute([
            ':uid'  => $userId,
            ':hash' => $tokenHash,
            ':dev'  => substr(trim($deviceName) ?: 'Android Device', 0, 120),
            ':plat' => in_array($platform, ['android', 'web', 'other'], true) ? $platform : 'android',
            ':exp'  => $expiresAt,
        ]);

        return $plainToken;
    }

    public function findByApiToken(string $plainToken): ?array
    {
        $hash = hash('sha256', $plainToken);
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.role, u.tracking_mode, t.id AS token_id
             FROM api_tokens t
             INNER JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = :hash
               AND t.revoked_at IS NULL
               AND t.expires_at > NOW()
               AND u.is_active = 1
             LIMIT 1'
        );
        $stmt->execute([':hash' => $hash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $upd = $this->pdo->prepare('UPDATE api_tokens SET last_used_at = NOW() WHERE id = :tid');
        $upd->execute([':tid' => (int)$row['token_id']]);
        unset($row['token_id']);
        $row['id'] = (int)$row['id'];
        return $row;
    }

    public function revokeApiToken(string $plainToken): void
    {
        $hash = hash('sha256', $plainToken);
        $stmt = $this->pdo->prepare('UPDATE api_tokens SET revoked_at = NOW() WHERE token_hash = :hash');
        $stmt->execute([':hash' => $hash]);
    }
}
