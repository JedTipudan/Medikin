<div class="page-header">
  <div>
    <h1 class="page-title">Security Monitoring</h1>
    <p class="page-subtitle">Real-time visibility into failed logins, unauthorized API access, CSRF failures, and platform status.</p>
  </div>
</div>

<section class="grid-3" style="margin-bottom:20px;">
  <div class="stat-card"><div class="stat-label">Security Warnings</div><div id="sec-warnings" class="stat-value" style="color:var(--mk-amber);">0</div></div>
  <div class="stat-card"><div class="stat-label">Database Status</div><div id="sec-db-status" class="stat-value" style="font-size:20px;">Checking...</div></div>
  <div class="stat-card"><div class="stat-label">PHP Runtime</div><div id="sec-php-ver" class="stat-value" style="font-size:20px;">—</div></div>
</section>

<div class="card">
  <div class="card-header"><h2 class="card-title">Security &amp; Warning Events</h2></div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Timestamp</th><th>Actor</th><th>Action</th><th>Description</th><th>IP</th><th>Status</th></tr></thead>
      <tbody id="adm-sec-tbody"><tr><td colspan="6" style="text-align:center;color:var(--mk-text-secondary);">Loading security events...</td></tr></tbody>
    </table>
  </div>
</div>
