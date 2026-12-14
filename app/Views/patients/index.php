<div class="page-header">
  <div>
    <h1 class="page-title">Patient Profiles</h1>
    <p class="page-subtitle">Manage your own medication profile and those of family members you care for.</p>
  </div>
  <div style="display:flex;gap:10px;align-items:center;">
    <label style="font-size:13px;display:inline-flex;align-items:center;gap:6px;cursor:pointer;">
      <input type="checkbox" id="toggle-archived-patients"> Show archived
    </label>
    <button type="button" class="btn btn-primary" id="btn-open-patient-modal">+ Add patient</button>
  </div>
</div>

<div id="patients-grid" class="grid-3"></div>

<div class="modal-backdrop" id="modal-patient">
  <div class="modal-dialog">
    <div class="modal-header">
      <h3 class="modal-title" id="patient-modal-title">Add Patient Profile</h3>
      <button type="button" class="modal-close" data-close-modal>&times;</button>
    </div>
    <form id="form-patient">
      <input type="hidden" id="patient-id">
      <div class="form-group">
        <label class="form-label" for="patient-name">Full name *</label>
        <input class="form-control" id="patient-name" required placeholder="e.g. Elena Rivera">
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="patient-relationship">Relationship</label>
          <input class="form-control" id="patient-relationship" value="Self" placeholder="Self, Mother, Father...">
        </div>
        <div class="form-group">
          <label class="form-label" for="patient-dob">Date of birth</label>
          <input class="form-control" type="date" id="patient-dob">
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="patient-gender">Gender (optional)</label>
          <select class="form-select" id="patient-gender">
            <option value="">Prefer not to say</option>
            <option value="female">Female</option>
            <option value="male">Male</option>
            <option value="non_binary">Non-binary</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label" for="patient-color">Avatar color</label>
          <input class="form-control" type="color" id="patient-color" value="#0F766E" style="height:44px;padding:4px;">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label" for="patient-emergency">Emergency contact</label>
        <input class="form-control" id="patient-emergency" placeholder="Name &amp; phone number">
      </div>
      <div class="form-group">
        <label class="form-label" for="patient-notes">Notes</label>
        <textarea class="form-control" id="patient-notes" rows="2" placeholder="Allergies, preferred schedule times, doctor notes"></textarea>
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end;">
        <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
        <button type="submit" class="btn btn-primary">Save profile</button>
      </div>
    </form>
  </div>
</div>
