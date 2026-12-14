<div class="page-header">
  <div>
    <h1 class="page-title">Platform Announcements</h1>
    <p class="page-subtitle">Publish informational updates and maintenance notices. Announcements must never contain medical advice.</p>
  </div>
  <button type="button" class="btn btn-primary" id="btn-open-ann-modal">+ New announcement</button>
</div>

<div id="adm-announcements-list" class="grid-2"></div>

<div class="modal-backdrop" id="modal-announcement">
  <div class="modal-dialog">
    <div class="modal-header">
      <h3 class="modal-title" id="ann-modal-title">Create Announcement</h3>
      <button type="button" class="modal-close" data-close-modal>&times;</button>
    </div>
    <form id="form-announcement">
      <input type="hidden" id="ann-id">
      <div class="form-group">
        <label class="form-label" for="ann-title">Title *</label>
        <input class="form-control" id="ann-title" required placeholder="e.g. Scheduled Maintenance Notice">
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="ann-audience">Audience</label>
          <select class="form-select" id="ann-audience">
            <option value="all">All Users</option>
            <option value="users">Patients / Individuals</option>
            <option value="caregivers">Caregivers</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label" for="ann-status">Status</label>
          <select class="form-select" id="ann-status">
            <option value="draft">Draft</option>
            <option value="published">Published</option>
            <option value="archived">Archived</option>
          </select>
        </div>
      </div>
      <div class="form-group">
        <label class="form-label" for="ann-body">Message *</label>
        <textarea class="form-control" id="ann-body" rows="4" required placeholder="Informational platform notice only (no medical advice)."></textarea>
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end;">
        <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
        <button type="submit" class="btn btn-primary">Save announcement</button>
      </div>
    </form>
  </div>
</div>
