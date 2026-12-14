<?php
use App\Core\Helpers;
$isMyselfOnly = (($currentUser['tracking_mode'] ?? 'both') === 'myself');
$isDark = (($cookiePrefs['theme'] ?? 'light') === 'dark');
?>
<header class="topbar">
  <div class="topbar-left" style="display:flex;align-items:center;gap:10px;">
    <button type="button" id="btn-mobile-menu" class="btn btn-secondary btn-sm mobile-menu-btn" aria-label="Open menu" aria-expanded="false" aria-controls="app-sidebar">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
    </button>
    <span style="font-weight:800;font-size:16px;color:var(--mk-text);"><?= Helpers::e($pageTitle) ?></span>
  </div>
  <div class="topbar-right">
    <button type="button" id="btn-notif-center" class="btn btn-secondary btn-sm" title="Notification Center" aria-label="Open Notification Center" style="position:relative;padding:6px 10px;">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
      <span id="notif-bell-badge" style="display:none;position:absolute;top:-4px;right:-4px;background:var(--mk-red);color:#fff;font-size:10px;font-weight:800;min-width:17px;height:17px;border-radius:999px;align-items:center;justify-content:center;padding:0 4px;">0</span>
    </button>

    <button type="button" id="btn-theme-toggle" class="btn btn-secondary btn-sm theme-toggle-btn" title="Toggle dark mode" aria-label="Toggle dark mode">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
      <span id="theme-toggle-label"><?= $isDark ? 'Light' : 'Dark' ?></span>
    </button>

    <div id="sync-status-badge" class="sync-badge" title="Offline-first sync status">
      <span class="sync-dot"></span>
      <span id="sync-status-text">Online</span>
    </div>

    <?php if ($isMyselfOnly): ?>
      <div class="patient-pill-select" title="Personal mode (Myself only)">
        <span class="patient-pill-icon" aria-hidden="true">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
        </span>
        <span style="font-weight:600;font-size:13px;padding-right:4px;">Myself</span>
      </div>
    <?php else: ?>
      <div class="patient-pill-select" title="Filter by patient profile">
        <span class="patient-pill-icon" aria-hidden="true">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
          </svg>
        </span>
        <select id="global-patient-selector" aria-label="Select patient">
          <option value="">Everyone</option>
        </select>
      </div>
    <?php endif; ?>
  </div>
</header>

<!-- Global Web Notification Center Modal -->
<div class="modal-backdrop" id="modal-notif-center">
  <div class="modal-dialog" style="max-width:560px;">
    <div class="modal-header">
      <div>
        <h3 class="modal-title">Notification Center</h3>
        <div style="font-size:12px;color:var(--mk-text-secondary);">Live upcoming, active, and missed medication reminders</div>
      </div>
      <button type="button" class="modal-close" data-close-modal>&times;</button>
    </div>
    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:14px;">
      <button type="button" class="btn btn-sm btn-soft nc-tab" data-nc-filter="all">All</button>
      <button type="button" class="btn btn-sm btn-secondary nc-tab" data-nc-filter="upcoming">Upcoming</button>
      <button type="button" class="btn btn-sm btn-secondary nc-tab" data-nc-filter="active">Active</button>
      <button type="button" class="btn btn-sm btn-secondary nc-tab" data-nc-filter="missed">Missed</button>
    </div>
    <div id="nc-list" style="max-height:340px;overflow-y:auto;">Loading reminders...</div>
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-top:16px;padding-top:12px;border-top:1px solid var(--mk-border);flex-wrap:wrap;">
      <button type="button" class="btn btn-soft btn-sm" id="btn-nc-test-alarm">Test Persistent Alarm</button>
      <a href="<?= \App\Core\Helpers::e($baseUrl) ?>/settings" class="btn btn-secondary btn-sm">Notification Settings</a>
    </div>
  </div>
</div>
