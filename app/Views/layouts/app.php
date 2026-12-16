<?php
use App\Core\Helpers;
$theme = $cookiePrefs['theme'] ?? 'light';
$density = $cookiePrefs['density'] ?? 'comfortable';
$assetVer = static function (string $relPath): string {
    $full = MEDIKIN_ROOT . '/public/' . ltrim($relPath, '/');
    return (string) (@filemtime($full) ?: '2');
};
?>
<!DOCTYPE html>
<html lang="<?= Helpers::e($cookiePrefs['language'] ?? 'en') ?>" data-theme="<?= Helpers::e($theme) ?>" data-density="<?= Helpers::e($density) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#0F766E">
  <title><?= Helpers::e($pageTitle) ?> — MediKin</title>
  <link rel="manifest" href="<?= Helpers::e($baseUrl) ?>/manifest.json">
  <link rel="icon" type="image/svg+xml" href="<?= Helpers::e($baseUrl) ?>/assets/img/medikin-logo.svg">
  <link rel="stylesheet" href="<?= Helpers::e($baseUrl) ?>/assets/css/medikin.css?v=<?= $assetVer('assets/css/medikin.css') ?>">
</head>
<body data-page="<?= Helpers::e($activeNav) ?>">
  <div class="app-shell">
    <?php require MEDIKIN_ROOT . '/app/Views/partials/sidebar.php'; ?>
    <div class="main-wrapper">
      <?php require MEDIKIN_ROOT . '/app/Views/partials/header.php'; ?>
      <main class="page-content">
        <div id="system-announcements-banner" class="announcements-stack" aria-live="polite"></div>
        <?php if (!empty($flash)): ?>
          <div class="card" style="margin-bottom:16px;border-color:var(--mk-teal-border);background:var(--mk-teal-soft);color:var(--mk-teal);font-weight:600;">
            <?= Helpers::e($flash['message'] ?? '') ?>
          </div>
        <?php endif; ?>
        <?= $content ?>
      </main>
    </div>
  </div>
  <div id="toast-container" class="toast-container" aria-live="polite"></div>

  <script>
    window.MEDIKIN = {
      baseUrl: <?= json_encode($baseUrl) ?>,
      apiBase: <?= json_encode($baseUrl . '/api/v1') ?>,
      csrfToken: <?= json_encode($csrfToken) ?>,
      user: <?= json_encode($currentUser) ?>,
      cookies: <?= json_encode($cookiePrefs) ?>
    };
    try {
      if (window.MEDIKIN.user && window.MEDIKIN.user.id) {
        sessionStorage.setItem('medikin_session_active', 'true');
        sessionStorage.setItem('medikin_user_id', String(window.MEDIKIN.user.id));
        sessionStorage.setItem('medikin_user_name', String(window.MEDIKIN.user.full_name || ''));
        sessionStorage.setItem('medikin_user_email', String(window.MEDIKIN.user.email || ''));
        sessionStorage.setItem('medikin_user_role', String(window.MEDIKIN.user.role || 'user'));
        sessionStorage.setItem('medikin_tracking_mode', String(window.MEDIKIN.user.tracking_mode || 'both'));
      }
    } catch (e) {}
  </script>
  <script src="<?= Helpers::e($baseUrl) ?>/assets/js/db.js?v=<?= $assetVer('assets/js/db.js') ?>"></script>
  <script src="<?= Helpers::e($baseUrl) ?>/assets/js/api.js?v=<?= $assetVer('assets/js/api.js') ?>"></script>
  <script src="<?= Helpers::e($baseUrl) ?>/assets/js/notifications.js?v=<?= $assetVer('assets/js/notifications.js') ?>"></script>
  <script src="<?= Helpers::e($baseUrl) ?>/assets/js/app.js?v=<?= $assetVer('assets/js/app.js') ?>"></script>
</body>
</html>
