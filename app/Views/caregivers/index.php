<div class="page-header">
  <div>
    <h1 class="page-title">Caregivers</h1>
    <p class="page-subtitle">Manage family members and caregivers who administer medications and record Given activities.</p>
  </div>
  <button type="button" class="btn btn-primary" id="btn-open-caregiver-modal">+ Add caregiver</button>
</div>

<div id="caregivers-grid" class="grid-3"></div>

<div class="modal-backdrop" id="modal-caregiver">
  <div class="modal-dialog">
    <div class="modal-header">
      <h3 class="modal-title" id="cg-modal-title">Add Caregiver</h3>
      <button type="button" class="modal-close" data-close-modal>&times;</button>
    </div>
    <form id="form-caregiver">
      <input type="hidden" id="cg-id">
      <div class="form-group">
        <label class="form-label" for="cg-name">Full name *</label>
        <input class="form-control" id="cg-name" required placeholder="e.g. Clara Rivera">
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="cg-relationship">Relationship</label>
          <input class="form-control" id="cg-relationship" value="Family" placeholder="Daughter, Nurse, Spouse...">
        </div>
        <div class="form-group">
          <label class="form-label" for="cg-status">Status</label>
          <select class="form-select" id="cg-status">
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
          </select>
        </div>
      </div>
      <div class="form-group">
        <label class="form-label" for="cg-contact">Contact information</label>
        <input class="form-control" id="cg-contact" placeholder="Phone number or email">
      </div>
      <div class="form-group">
        <label class="form-label">Assigned patients</label>
        <div id="cg-patients-checkboxes" style="display:flex;flex-wrap:wrap;gap:10px;"></div>
      </div>
      <div class="form-group">
        <label class="form-label" for="cg-notes">Notes</label>
        <textarea class="form-control" id="cg-notes" rows="2"></textarea>
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end;">
        <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
        <button type="submit" class="btn btn-primary">Save caregiver</button>
      </div>
    </form>
  </div>
</div>
