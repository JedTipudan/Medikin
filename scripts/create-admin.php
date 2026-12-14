<?php
declare(strict_types=1);

/**
 * MediKin Protected CLI Administrator Setup Script
 * Usage (CLI only — never accessible over HTTP):
 *   php scripts/create-admin.php admin@medikin.local "Platform Admin" "StrongPass123"
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI only.');
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Core\SystemLogger;
use App\Core\Validator;

$email = strtolower(trim((string)($argv[1] ?? '')));
$fullName = trim((string)($argv[2] ?? 'MediKin Administrator'));
$password = (string)($argv[3] ?? '');

if ($email === '' || !Validator::email($email)) {
    fwrite(STDERR, "Usage: php scripts/create-admin.php <email> \"<Full Name>\" \"<StrongPassword>\"\n");
    exit(1);
}
$pwErr = Validator::passwordStrong($password);
if ($pwErr !== null) {
    fwrite(STDERR, "Error: {$pwErr}\n");
    exit(1);
}

$pdo = Database::getConnection();
$stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
$stmt->execute([':email' => $email]);
$existingId = $stmt->fetchColumn();

$hash = password_hash($password, PASSWORD_DEFAULT);

if ($existingId) {
    $upd = $pdo->prepare('UPDATE users SET full_name = :name, password_hash = :hash, role = "admin", is_active = 1 WHERE id = :id');
    $upd->execute([':name' => $fullName, ':hash' => $hash, ':id' => (int)$existingId]);
    SystemLogger::log('admin_promoted_cli', 'admin', 'Administrator account configured via protected CLI script', 'success', (int)$existingId, 'admin', 'user', (int)$existingId);
    echo "Updated existing user #{$existingId} ({$email}) as active Administrator.\n";
} else {
    $ins = $pdo->prepare('INSERT INTO users (full_name, email, password_hash, role, tracking_mode, is_active) VALUES (:name, :email, :hash, "admin", "both", 1)');
    $ins->execute([':name' => $fullName, ':email' => $email, ':hash' => $hash]);
    $newId = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT IGNORE INTO user_settings (user_id) VALUES (:uid)')->execute([':uid' => $newId]);
    SystemLogger::log('admin_created_cli', 'admin', 'Administrator account created via protected CLI script', 'success', $newId, 'admin', 'user', $newId);
    echo "Created Administrator account #{$newId} ({$email}).\n";
}
