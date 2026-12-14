<div class="page-header">
  <div>
    <h1 class="page-title">System Logs &amp; Audit Trail</h1>
    <p class="page-subtitle">Automatic, tamper-resistant server-side audit log of account, authentication, admin, and security events (privacy-scrubbed).</p>
  </div>
  <button type="button" class="btn btn-soft btn-sm" id="btn-adm-export-logs">Export Filtered CSV</button>
</div>

<section class="grid-4" style="margin-bottom:18px;">
  <div class="stat-card"><div class="stat-label">Total Events</div><div id="log-stat-total" class="stat-value">0</div></div>
  <div class="stat-card"><div class="stat-label">Successful</div><div id="log-stat-success" class="stat-value" style="color:var(--mk-green);">0</div></div>
  <div class="stat-card"><div class="stat-label">Warnings / Security</div><div id="log-stat-warning" class="stat-value" style="color:var(--mk-amber);">0</div></div>
  <div class="stat-card"><div class="stat-label">Failures</div><div id="log-stat-failure" class="stat-value" style="color:var(--mk-red);">0</div></div>
</section>

<div class="card" style="margin-bottom:18px;">
  <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
    <input class="form-control" id="log-search" placeholder="Search actor, action, description..." style="max-width:260px;">
    <select class="form-select" id="log-category" style="max-width:165px;">
      <option value="">All categories</option>
      <option value="account">Account</option>
      <option value="authentication">Authentication</option>
      <option value="admin">Admin</option>
      <option value="security">Security</option>
      <option value="medication">Medication (Generic)</option>
      <option value="system">System</option>
    </select>
    <select class="form-select" id="log-status" style="max-width:150px;">
      <option value="">All statuses</option>
      <option value="success">Success</option>
      <option value="warning">Warning</option>
      <option value="failure">Failure</option>
    </select>
    <input class="form-control" type="date" id="log-from" style="max-width:155px;" title="From date">
    <input class="form-control" type="date" id="log-to" style="max-width:155px;" title="To date">
    <button type="button" class="btn btn-primary btn-sm" id="btn-log-filter">Filter</button>
  </div>
</div>

<div class="card">
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>Timestamp</th>
          <th>Actor</th>
          <th>Role</th>
          <th>Category</th>
          <th>Activity</th>
          <th>Status</th>
          <th>Detail</th>
        </tr>
      </thead>
      <tbody id="adm-logs-tbody">
        <tr><td colspan="7" style="text-align:center;color:var(--mk-text-secondary);">Loading logs...</td></tr>
      </tbody>
    </table>
  </div>
  <div id="adm-logs-pagination" style="display:flex;justify-content:space-between;align-items:center;padding-top:14px;font-size:13px;color:var(--mk-text-secondary);"></div>
</div>

<div class="modal-backdrop" id="modal-adm-log">
  <div class="modal-dialog">
    <div class="modal-header">
      <h3 class="modal-title">Audit Log Entry</h3>
      <button type="button" class="modal-close" data-close-modal>&times;</button>
    </div>
    <div id="adm-log-detail-body" style="font-size:13.5px;"></div>
  </div>
</div>
