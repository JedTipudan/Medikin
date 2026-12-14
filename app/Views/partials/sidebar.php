<?php
use App\Core\Helpers;
$isMyselfOnly = (($currentUser['tracking_mode'] ?? 'both') === 'myself');
$navItems = [
    ['id' => 'dashboard',   'href' => '/dashboard',   'label' => 'Today',       'section' => 'Daily Care'],
    ['id' => 'medications', 'href' => '/medications', 'label' => 'Medications', 'section' => 'Daily Care'],
    ['id' => 'schedules',   'href' => '/schedules',   'label' => 'Schedules',   'section' => 'Daily Care'],
    ['id' => 'calendar',    'href' => '/calendar',    'label' => 'Calendar',    'section' => 'Daily Care'],
    ['id' => 'history',     'href' => '/history',     'label' => 'History',     'section' => 'Daily Care'],
];
if (!$isMyselfOnly) {
    $navItems[] = ['id' => 'patients',   'href' => '/patients',   'label' => 'Patients',   'section' => 'Caregiving & Stock'];
    $navItems[] = ['id' => 'caregivers', 'href' => '/caregivers', 'label' => 'Caregivers', 'section' => 'Caregiving & Stock'];
}
$navItems[] = ['id' => 'inventory', 'href' => '/inventory', 'label' => 'Inventory', 'section' => $isMyselfOnly ? 'Stock & Insights' : 'Caregiving & Stock'];
$navItems[] = ['id' => 'reports',   'href' => '/reports',   'label' => 'Reports',   'section' => $isMyselfOnly ? 'Stock & Insights' : 'Insights & App'];
$navItems[] = ['id' => 'settings',  'href' => '/settings',  'label' => 'Settings',  'section' => $isMyselfOnly ? 'Stock & Insights' : 'Insights & App'];
$icons = [
    'dashboard'   => '<path d="M3 10.5L12 3l9 7.5V20a1 1 0 0 1-1 1h-5.5v-6.5h-5V21H4a1 1 0 0 1-1-1z"/>',
    'medications' => '<path d="M10.5 20.5 3.5 13.5a4.95 4.95 0 1 1 7-7l7 7a4.95 4.95 0 1 1-7 7zM8.5 8.5l7 7"/>',
    'schedules'   => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'calendar'    => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    'history'     => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l4 2"/>',
    'patients'    => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
    'caregivers'  => '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>',
    'inventory'   => '<path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5M12 22V12"/>',
    'reports'     => '<path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/>',
    'settings'    => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
];
?>
<aside id="app-sidebar" class="sidebar" aria-label="Primary Navigation">
  <div class="sidebar-brand" style="justify-content:space-between;">
    <a href="<?= Helpers::e($baseUrl) ?>/dashboard" style="display:flex;align-items:center;gap:12px;text-decoration:none;min-width:0;">
      <img src="<?= Helpers::e($baseUrl) ?>/assets/img/medikin-logo.svg" alt="MediKin Logo">
      <div>
        <span class="sidebar-brand-title">MediKin</span>
        <span class="sidebar-brand-sub">Caregiving Platform</span>
      </div>
    </a>
    <button type="button" id="btn-mobile-menu-close" class="mobile-menu-close-btn" aria-label="Close menu">&times;</button>
  </div>

  <nav class="sidebar-nav">
    <?php $lastSection = ''; ?>
    <?php foreach ($navItems as $item): ?>
      <?php if ($item['section'] !== $lastSection): $lastSection = $item['section']; ?>
        <div class="nav-section-label"><?= Helpers::e($lastSection) ?></div>
      <?php endif; ?>
      <a href="<?= Helpers::e($baseUrl . $item['href']) ?>"
         class="nav-item <?= $activeNav === $item['id'] ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <?= $icons[$item['id']] ?>
        </svg>
        <span><?= Helpers::e($item['label']) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>

  <div class="sidebar-footer">
    <div style="padding:6px 10px 10px;">
      <div style="font-size:13px;font-weight:700;color:var(--mk-text);"><?= Helpers::e($currentUser['full_name'] ?? 'User') ?></div>
      <div style="font-size:12px;color:var(--mk-text-secondary);overflow:hidden;text-overflow:ellipsis;"><?= Helpers::e($currentUser['email'] ?? '') ?></div>
    </div>
    <button type="button" id="btn-logout-sidebar" class="btn btn-secondary btn-sm btn-block">Sign out</button>
  </div>
</aside>
<div id="mobile-sidebar-backdrop" class="mobile-sidebar-backdrop" aria-hidden="true"></div>
