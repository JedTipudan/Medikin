<div class="page-header">
  <div>
    <div class="page-eyebrow">PLATFORM OVERVIEW</div>
    <h1 class="page-title">Administrator Dashboard</h1>
    <p class="page-subtitle">Aggregate system statistics, platform health, and audit activity. Private user medication details are never exposed.</p>
  </div>
</div>

<section class="grid-4" style="margin-bottom:20px;">
  <div class="stat-card">
    <div class="stat-label">Registered Users</div>
    <div id="adm-total-users" class="stat-value">0</div>
    <div id="adm-active-disabled" class="stat-meta">0 active · 0 disabled</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Total Profiles</div>
    <div id="adm-total-profiles" class="stat-value">0</div>
    <div class="stat-meta">Aggregate count only</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Medication Records</div>
    <div id="adm-total-meds" class="stat-value">0</div>
    <div class="stat-meta">Aggregate count (private details hidden)</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Security Warnings</div>
    <div id="adm-sec-warnings" class="stat-value">0</div>
    <div id="adm-total-logs" class="stat-meta">0 total audit logs</div>
  </div>
</section>

<div class="grid-main-aside" style="margin-bottom:20px;">
  <section class="card">
    <div class="card-header">
      <h2 class="card-title">Recent Registrations</h2>
      <a href="<?= \App\Core\Helpers::e($baseUrl) ?>/admin/users" style="font-size:13px;font-weight:700;">Manage users &rarr;</a>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>User</th><th>Role</th><th>Status</th><th>Registered</th></tr></thead>
        <tbody id="adm-recent-users"><tr><td colspan="4" style="text-align:center;color:var(--mk-text-secondary);">Loading...</td></tr></tbody>
      </table>
    </div>
  </section>

  <section class="card">
    <div class="card-header"><h2 class="card-title">System Health &amp; Backup</h2></div>
    <div id="adm-health-box" style="display:flex;flex-direction:column;gap:10px;font-size:14px;">Loading...</div>
  </section>
</div>

<div class="grid-2">
  <section class="card">
    <div class="card-header">
      <h2 class="card-title">Recent Administrator Activities</h2>
      <a href="<?= \App\Core\Helpers::e($baseUrl) ?>/admin/logs" style="font-size:13px;font-weight:700;">All logs &rarr;</a>
    </div>
    <div id="adm-recent-actions">Loading...</div>
  </section>

  <section class="card">
    <div class="card-header">
      <h2 class="card-title">Recent Security Warnings</h2>
      <a href="<?= \App\Core\Helpers::e($baseUrl) ?>/admin/security" style="font-size:13px;font-weight:700;">Monitor &rarr;</a>
    </div>
    <div id="adm-recent-security">Loading...</div>
  </section>
</div>
