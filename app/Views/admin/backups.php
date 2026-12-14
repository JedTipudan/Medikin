<div class="page-header">
  <div>
    <h1 class="page-title">Backup &amp; Restore</h1>
    <p class="page-subtitle">Protected platform configuration backups stored outside the public web root (<code>storage/backups/</code>) with SHA-256 integrity verification.</p>
  </div>
  <button type="button" class="btn btn-primary" id="btn-create-backup">+ Create Backup Now</button>
</div>

<div class="card">
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>Filename</th>
          <th>Created</th>
          <th>Size</th>
          <th>Integrity (SHA-256)</th>
          <th>Status</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody id="adm-backups-tbody">
        <tr><td colspan="6" style="text-align:center;color:var(--mk-text-secondary);">Loading backup history...</td></tr>
      </tbody>
    </table>
  </div>
</div>
