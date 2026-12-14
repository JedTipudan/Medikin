<div class="page-header">
  <div>
    <h1 class="page-title">System Settings</h1>
    <p class="page-subtitle">Configure platform metadata, default reminder settings, session timeout, and maintenance notices. All changes are logged automatically.</p>
  </div>
</div>

<div class="card" style="max-width:760px;">
  <form id="form-adm-settings">
    <div class="form-row">
      <div class="form-group">
        <label class="form-label" for="sys-app-name">Application Name</label>
        <input class="form-control" id="sys-app-name">
      </div>
      <div class="form-group">
        <label class="form-label" for="sys-app-version">Application Version</label>
        <input class="form-control" id="sys-app-version">
      </div>
    </div>
    <div class="form-row">
      <div class="form-group">
        <label class="form-label" for="sys-rem-min">Default Reminder Lead Time (min)</label>
        <input class="form-control" type="number" min="0" id="sys-rem-min">
      </div>
      <div class="form-group">
        <label class="form-label" for="sys-grace-min">Default Grace Period (min)</label>
        <input class="form-control" type="number" min="10" id="sys-grace-min">
      </div>
    </div>
    <div class="form-row">
      <div class="form-group">
        <label class="form-label" for="sys-sess-timeout">Session Timeout (seconds)</label>
        <input class="form-control" type="number" min="600" id="sys-sess-timeout">
      </div>
      <div class="form-group">
        <label class="form-label" for="sys-backup-days">Backup Retention (days)</label>
        <input class="form-control" type="number" min="7" id="sys-backup-days">
      </div>
    </div>
    <div class="form-group">
      <label style="display:inline-flex;align-items:center;gap:8px;font-weight:700;cursor:pointer;">
        <input type="checkbox" id="sys-maint-mode"> Enable Maintenance Banner Mode
      </label>
    </div>
    <div class="form-group">
      <label class="form-label" for="sys-maint-msg">Maintenance Notice</label>
      <textarea class="form-control" id="sys-maint-msg" rows="2"></textarea>
    </div>
    <button type="submit" class="btn btn-primary">Save system settings</button>
  </form>
</div>
