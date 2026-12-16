<?php
use App\Core\Helpers;
$theme = $cookiePrefs['theme'] ?? 'light';
$assetVer = static function (string $relPath): string {
    $full = MEDIKIN_ROOT . '/public/' . ltrim($relPath, '/');
    return (string) (@filemtime($full) ?: '2');
};
$adminNav = [
    ['id' => 'admin-dashboard',     'href' => '/admin',               'label' => 'Dashboard',           'icon' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>'],
    ['id' => 'admin-users',         'href' => '/admin/users',         'label' => 'User Management',     'icon' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>'],
    ['id' => 'admin-logs',          'href' => '/admin/logs',          'label' => 'System Logs',         'icon' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/>'],
    ['id' => 'admin-security',      'href' => '/admin/security',      'label' => 'Security Monitoring', 'icon' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>'],
    ['id' => 'admin-announcements', 'href' => '/admin/announcements', 'label' => 'Announcements',       'icon' => '<path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>'],
    ['id' => 'admin-settings',      'href' => '/admin/settings',      'label' => 'System Settings',     'icon' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>'],
    ['id' => 'admin-backups',       'href' => '/admin/backups',       'label' => 'Backup & Restore',    'icon' => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14a9 3 0 0 0 18 0V5"/><path d="M3 12a9 3 0 0 0 18 0"/>'],
    ['id' => 'admin-profile',       'href' => '/admin/profile',       'label' => 'Admin Profile',       'icon' => '<circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/>'],
];
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= Helpers::e($theme) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= Helpers::e($pageTitle) ?> — MediKin Admin</title>
  <link rel="icon" type="image/svg+xml" href="<?= Helpers::e($baseUrl) ?>/assets/img/medikin-logo.svg">
  <link rel="stylesheet" href="<?= Helpers::e($baseUrl) ?>/assets/css/medikin.css?v=<?= $assetVer('assets/css/medikin.css') ?>">
</head>
<body data-admin-page="<?= Helpers::e($activeNav) ?>">
  <div class="app-shell">
    <aside class="sidebar admin-sidebar" id="admin-sidebar" aria-label="Administrator Navigation">
      <a href="<?= Helpers::e($baseUrl) ?>/admin" class="sidebar-brand" style="text-decoration:none;">
        <img src="<?= Helpers::e($baseUrl) ?>/assets/img/medikin-logo.svg" alt="MediKin">
        <div>
          <span class="sidebar-brand-title">MediKin</span>
          <span class="sidebar-brand-sub" style="color:var(--mk-teal);font-weight:700;">Admin Console</span>
        </div>
      </a>
      <nav class="sidebar-nav">
        <div class="nav-section-label">Platform Administration</div>
        <?php foreach ($adminNav as $item): ?>
          <a href="<?= Helpers::e($baseUrl . $item['href']) ?>" class="nav-item <?= $activeNav === $item['id'] ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $item['icon'] ?></svg>
            <span><?= Helpers::e($item['label']) ?></span>
          </a>
        <?php endforeach; ?>
      </nav>
      <div class="sidebar-footer">
        <div style="padding:6px 10px 10px;">
          <span class="badge badge-teal" style="margin-bottom:6px;">Administrator</span>
          <div style="font-size:13px;font-weight:700;"><?= Helpers::e($currentUser['full_name'] ?? 'Admin') ?></div>
          <div style="font-size:12px;color:var(--mk-text-secondary);overflow:hidden;text-overflow:ellipsis;"><?= Helpers::e($currentUser['email'] ?? '') ?></div>
        </div>
        <button type="button" id="btn-admin-logout" class="btn btn-secondary btn-sm btn-block">Logout</button>
      </div>
    </aside>

    <div class="main-wrapper">
      <header class="topbar">
        <div class="topbar-left">
          <button type="button" id="btn-admin-menu" class="btn btn-secondary btn-sm admin-mobile-menu-btn" aria-label="Toggle admin menu">&#9776;</button>
          <span style="font-weight:800;font-size:16px;"><?= Helpers::e($pageTitle) ?></span>
        </div>
        <div class="topbar-right">
          <span class="badge badge-teal" title="Administrators cannot access private medication records">Privacy-Protected Mode</span>
          <button type="button" id="btn-theme-toggle" class="btn btn-secondary btn-sm theme-toggle-btn">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
            <span id="theme-toggle-label"><?= $theme === 'dark' ? 'Light' : 'Dark' ?></span>
          </button>
        </div>
      </header>
      <main class="page-content">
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
      user: <?= json_encode($currentUser) ?>
    };
    try {
      if (window.MEDIKIN.user && window.MEDIKIN.user.id) {
        sessionStorage.setItem('medikin_session_active', 'true');
        sessionStorage.setItem('medikin_user_id', String(window.MEDIKIN.user.id));
        sessionStorage.setItem('medikin_user_name', String(window.MEDIKIN.user.full_name || ''));
        sessionStorage.setItem('medikin_user_email', String(window.MEDIKIN.user.email || ''));
        sessionStorage.setItem('medikin_user_role', String(window.MEDIKIN.user.role || 'admin'));
      }
    } catch (e) {}
  </script>
  <script src="<?= Helpers::e($baseUrl) ?>/assets/js/api.js?v=<?= $assetVer('assets/js/api.js') ?>"></script>
  <script src="<?= Helpers::e($baseUrl) ?>/assets/js/admin.js?v=<?= $assetVer('assets/js/admin.js') ?>"></script>
</body>
</html>
