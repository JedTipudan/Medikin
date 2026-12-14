<?php use App\Core\Helpers; ?>
<div class="page-header">
  <div>
    <div id="dash-date" class="page-eyebrow"><?= Helpers::e(date('l, F j')) ?></div>
    <h1 id="dash-greeting" class="page-title"><?= Helpers::e(Helpers::greetingForHour((int)date('G')) . ', ' . ($currentUser['full_name'] ?? 'there')) ?></h1>
  </div>
  <div style="display:flex;gap:10px;flex-wrap:wrap;">
    <a href="<?= Helpers::e($baseUrl) ?>/medications" class="btn btn-primary">+ Add medication</a>
    <button type="button" id="btn-sync-now" class="btn btn-secondary">Sync now</button>
  </div>
</div>

<!-- KPI Summary Grid -->
<section class="grid-4" style="margin-bottom:20px;" aria-label="Daily Statistics">
  <div class="stat-card">
    <div class="stat-label">Today's Adherence</div>
    <div id="kpi-adherence" class="stat-value">0%</div>
    <div id="kpi-taken-given" class="stat-meta">0 of 0 scheduled doses</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Pending / Skipped / Missed</div>
    <div id="kpi-pending" class="stat-value">0</div>
    <div id="kpi-skip-miss" class="stat-meta">0 skipped · 0 missed</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Active Medications</div>
    <div id="kpi-active-meds" class="stat-value">0</div>
    <div id="kpi-patients" class="stat-meta">0 patient profiles</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Low-Stock Alerts</div>
    <div id="kpi-low-stock" class="stat-value">0</div>
    <div class="stat-meta"><a href="<?= Helpers::e($baseUrl) ?>/inventory">View inventory &rarr;</a></div>
  </div>
</section>

<!-- Featured Next Medication Reminder Card (Populated dynamically from real occurrences) -->
<section id="dash-next-reminder" class="card" style="display:none;margin-bottom:20px;border-color:var(--mk-teal);background:var(--mk-teal-soft);"></section>

<div class="grid-main-aside">
  <!-- Today's Scheduled Doses (Morning / Afternoon / Evening / Night Timeline) -->
  <section class="card">
    <div class="card-header">
      <h2 class="card-title">Today's Medication Timeline</h2>
      <a href="<?= Helpers::e($baseUrl) ?>/calendar" style="font-size:13px;font-weight:700;">Calendar &rarr;</a>
    </div>
    <div id="today-doses-list">
      <div class="empty-state">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">
          <path d="M10.5 20.5 3.5 13.5a4.95 4.95 0 1 1 7-7l7 7a4.95 4.95 0 1 1-7 7z"/><path d="M8.5 8.5l7 7" stroke="var(--mk-teal)"/>
        </svg>
        <h3>Add your first medication</h3>
        <p>Set up a medication and its schedule. MediKin will remind you when each dose is due.</p>
        <a href="<?= Helpers::e($baseUrl) ?>/medications" class="btn btn-primary">Add medication</a>
      </div>
    </div>
  </section>

  <!-- Right Column: Low Stock + Upcoming Reminders + Recent Activities -->
  <div style="display:flex;flex-direction:column;gap:18px;">
    <section class="card">
      <div class="card-header">
        <h2 class="card-title">Low-Stock Alerts</h2>
        <a href="<?= Helpers::e($baseUrl) ?>/inventory" style="font-size:13px;font-weight:700;">Manage</a>
      </div>
      <div id="dash-low-stock-list" style="font-size:14px;color:var(--mk-text-secondary);">Checking inventory...</div>
    </section>

    <section class="card">
      <div class="card-header">
        <h2 class="card-title">Recent Activities</h2>
        <a href="<?= Helpers::e($baseUrl) ?>/history" style="font-size:13px;font-weight:700;">History</a>
      </div>
      <div id="dash-recent-list" style="font-size:14px;color:var(--mk-text-secondary);">Loading activity...</div>
    </section>
  </div>
</div>

<!-- Quick Record Activity Modal (Taken / Given / Skipped) -->
<div class="modal-backdrop" id="modal-record-activity">
  <div class="modal-dialog">
    <div class="modal-header">
      <h3 class="modal-title" id="act-modal-title">Record Medication Activity</h3>
      <button type="button" class="modal-close" data-close-modal>&times;</button>
    </div>
    <form id="form-record-activity">
      <input type="hidden" id="act-occ-id">
      <input type="hidden" id="act-med-id">
      <input type="hidden" id="act-patient-id">
      <div class="form-group">
        <label class="form-label" for="act-status">Activity Status</label>
        <select class="form-select" id="act-status" required>
          <option value="taken">Taken (Patient took dose)</option>
          <?php if (($currentUser['tracking_mode'] ?? 'both') !== 'myself'): ?>
            <option value="given" <?= ($currentUser['tracking_mode'] ?? '') === 'someone' ? 'selected' : '' ?>>Given (Caregiver administered dose)</option>
          <?php endif; ?>
          <option value="skipped">Skipped (Intentionally not taken)</option>
          <option value="missed">Missed (Not taken within window)</option>
        </select>
      </div>
      <div class="form-group" id="act-caregiver-wrap" style="display:none;">
        <label class="form-label" for="act-caregiver-id">Administered by Caregiver</label>
        <select class="form-select" id="act-caregiver-id">
          <option value="">Select caregiver (optional)</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label" for="act-notes">Notes (optional)</label>
        <textarea class="form-control" id="act-notes" rows="2" placeholder="e.g. Taken with breakfast"></textarea>
      </div>
      <div class="callout-disclaimer" style="margin-bottom:14px;">
        <div>MediKin never recommends doubling or taking extra doses to compensate for a missed or skipped dose. Consult a doctor or pharmacist if unsure.</div>
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end;">
        <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
        <button type="submit" class="btn btn-primary">Save activity</button>
      </div>
    </form>
  </div>
</div>
