<div class="page-header">
  <div>
    <h1 class="page-title">Medication History</h1>
    <p class="page-subtitle">Centralized audit log of all recorded Taken, Given, Skipped, and Missed doses.</p>
  </div>
</div>

<div class="card" style="margin-bottom:18px;">
  <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
    <input class="form-control" id="hist-search" placeholder="Search medication, patient, recorder, notes..." style="max-width:280px;">
    <select class="form-select" id="hist-status" style="max-width:160px;">
      <option value="">All statuses</option>
      <option value="taken">Taken</option>
      <option value="given">Given</option>
      <option value="skipped">Skipped</option>
      <option value="missed">Missed</option>
    </select>
    <input class="form-control" type="date" id="hist-from" style="max-width:160px;" title="From date">
    <input class="form-control" type="date" id="hist-to" style="max-width:160px;" title="To date">
    <button type="button" class="btn btn-soft btn-sm" id="btn-filter-history">Apply</button>
  </div>
</div>

<div class="card">
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>Date &amp; Time</th>
          <th>Patient</th>
          <th>Medication</th>
          <th>Status</th>
          <th>Recorded By</th>
          <th>Notes</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody id="history-tbody">
        <tr><td colspan="7" style="text-align:center;color:var(--mk-text-secondary);">Loading history...</td></tr>
      </tbody>
    </table>
  </div>
</div>

<div class="modal-backdrop" id="modal-correct-activity">
  <div class="modal-dialog">
    <div class="modal-header">
      <h3 class="modal-title">Correct Activity (Audit Trail)</h3>
      <button type="button" class="modal-close" data-close-modal>&times;</button>
    </div>
    <form id="form-correct-activity">
      <input type="hidden" id="corr-act-id">
      <div class="form-group">
        <label class="form-label" for="corr-status">Updated Status</label>
        <select class="form-select" id="corr-status" required>
          <option value="taken">Taken</option>
          <?php if (($currentUser['tracking_mode'] ?? 'both') !== 'myself'): ?>
            <option value="given">Given</option>
          <?php endif; ?>
          <option value="skipped">Skipped</option>
          <option value="missed">Missed</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label" for="corr-reason">Reason for correction *</label>
        <input class="form-control" id="corr-reason" required placeholder="e.g. Logged wrong status by mistake">
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end;">
        <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
        <button type="submit" class="btn btn-primary">Save correction</button>
      </div>
    </form>
  </div>
</div>
