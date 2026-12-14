<?php use App\Core\Helpers; ?>
<nav class="bottom-nav" aria-label="Mobile Navigation">
  <a href="<?= Helpers::e($baseUrl) ?>/dashboard" class="bottom-nav-item <?= $activeNav === 'dashboard' ? 'active' : '' ?>">
    <span class="bn-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 10.5L12 3l9 7.5V20a1 1 0 0 1-1 1h-5.5v-6.5h-5V21H4a1 1 0 0 1-1-1z"/></svg></span>
    <span>Today</span>
  </a>
  <a href="<?= Helpers::e($baseUrl) ?>/medications" class="bottom-nav-item <?= $activeNav === 'medications' ? 'active' : '' ?>">
    <span class="bn-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.5 20.5 3.5 13.5a4.95 4.95 0 1 1 7-7l7 7a4.95 4.95 0 1 1-7 7zM8.5 8.5l7 7"/></svg></span>
    <span>Medications</span>
  </a>
  <a href="<?= Helpers::e($baseUrl) ?>/calendar" class="bottom-nav-item <?= $activeNav === 'calendar' ? 'active' : '' ?>">
    <span class="bn-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></span>
    <span>Calendar</span>
  </a>
  <a href="<?= Helpers::e($baseUrl) ?>/history" class="bottom-nav-item <?= $activeNav === 'history' ? 'active' : '' ?>">
    <span class="bn-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l4 2"/></svg></span>
    <span>History</span>
  </a>
  <a href="<?= Helpers::e($baseUrl) ?>/settings" class="bottom-nav-item <?= in_array($activeNav, ['settings','patients','caregivers','inventory','reports','schedules'], true) ? 'active' : '' ?>">
    <span class="bn-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg></span>
    <span>More</span>
  </a>
</nav>
