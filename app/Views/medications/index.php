<div class="page-header">
  <div>
    <h1 class="page-title">Medications</h1>
    <p class="page-subtitle">Organize prescribed medications, schedules, reminder modes, and active statuses per profile.</p>
  </div>
  <button type="button" class="btn btn-primary" id="btn-open-med-modal">+ Add medication</button>
</div>

<div class="card" style="margin-bottom:18px;">
  <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
    <input class="form-control" id="med-search" placeholder="Search medication, generic name, or category..." style="max-width:300px;">
    <select class="form-select" id="med-status-filter" style="max-width:170px;">
      <option value="">All statuses</option>
      <option value="active" selected>Active</option>
      <option value="paused">Paused</option>
      <option value="completed">Completed</option>
      <option value="archived">Archived</option>
    </select>
    <select class="form-select" id="med-mode-filter" style="max-width:190px;">
      <option value="">All reminder modes</option>
      <option value="normal">Normal Reminder</option>
      <option value="persistent_alarm">Persistent Alarm</option>
    </select>
  </div>
</div>

<div class="card">
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>Medication</th>
          <th>Patient</th>
          <th>Dosage &amp; Route</th>
          <th>Stock</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="medications-tbody">
        <tr><td colspan="6" style="text-align:center;color:var(--mk-text-secondary);">Loading medications...</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Guided 4-Step Add / Edit Medication Modal -->
<div class="modal-backdrop" id="modal-medication">
  <div class="modal-dialog" style="max-width:640px;">
    <div class="modal-header">
      <div>
        <h3 class="modal-title" id="med-modal-title">Add Medication</h3>
        <div id="med-wizard-step-label" style="font-size:12px;color:var(--mk-teal);font-weight:700;">Step 1 of 4 — Medication Information</div>
      </div>
      <button type="button" class="modal-close" data-close-modal>&times;</button>
    </div>

    <!-- Step Progress Bar -->
    <div style="height:6px;background:var(--mk-border);border-radius:999px;overflow:hidden;margin-bottom:18px;">
      <div id="med-wizard-progress" style="height:100%;width:25%;background:var(--mk-teal);transition:width 0.2s ease;"></div>
    </div>

    <form id="form-medication" novalidate>
      <input type="hidden" id="med-id">

      <!-- SECTION A: Medication Information -->
      <div class="med-wiz-step" data-wiz-step="1">
        <div class="form-row">
          <div class="form-group">
            <label class="form-label" for="med-patient-id">Patient Profile *</label>
            <select class="form-select" id="med-patient-id" required></select>
          </div>
          <div class="form-group">
            <label class="form-label" for="med-status">Status</label>
            <select class="form-select" id="med-status">
              <option value="active">Active</option>
              <option value="paused">Paused</option>
              <option value="completed">Completed</option>
              <option value="archived">Archived</option>
            </select>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label" for="med-name">Medication Name *</label>
            <input class="form-control" id="med-name" required placeholder="e.g. Amlodipine">
          </div>
          <div class="form-group">
            <label class="form-label" for="med-generic">Generic Name (optional)</label>
            <input class="form-control" id="med-generic" placeholder="e.g. Amlodipine Besylate">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label" for="med-strength">Strength</label>
            <input class="form-control" id="med-strength" placeholder="e.g. 5 mg">
          </div>
          <div class="form-group">
            <label class="form-label" for="med-form">Form</label>
            <select class="form-select" id="med-form">
              <option>Tablet</option><option>Capsule</option><option>Softgel</option><option>Liquid / Syrup</option>
              <option>Injection</option><option>Inhaler</option><option>Drops</option><option>Topical</option>
            </select>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label" for="med-dosage">Prescribed Dosage *</label>
            <input class="form-control" type="number" step="0.25" min="0.25" id="med-dosage" value="1" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="med-unit">Dosage Unit *</label>
            <input class="form-control" id="med-unit" value="tablet" required placeholder="tablet, mL, puff...">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label" for="med-route">Route</label>
            <input class="form-control" id="med-route" value="Oral">
          </div>
          <div class="form-group">
            <label class="form-label" for="med-category">Category (optional)</label>
            <input class="form-control" id="med-category" placeholder="e.g. Cardiovascular">
          </div>
        </div>
      </div>

      <!-- SECTION B: Medication Schedule Builder -->
      <div class="med-wiz-step" data-wiz-step="2" style="display:none;">
        <div class="form-row">
          <div class="form-group">
            <label class="form-label" for="med-sched-pattern">Schedule Pattern</label>
            <select class="form-select" id="med-sched-pattern">
              <option value="once_daily">Once daily</option>
              <option value="multiple_daily">Multiple times per day</option>
              <option value="weekdays">Selected weekdays</option>
              <option value="interval_hours">Every N hours</option>
              <option value="prn">As needed (PRN)</option>
              <option value="none">No schedule yet (add later)</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label" for="med-sched-start">Start Date</label>
            <input class="form-control" type="date" id="med-sched-start">
          </div>
        </div>
        <div class="form-group" id="med-weekdays-wrap" style="display:none;">
          <label class="form-label">Select Days of the Week (only these days will be marked on Calendar)</label>
          <div class="weekday-pills" id="med-weekday-pills">
            <button type="button" class="weekday-pill" data-day="0">Sun</button>
            <button type="button" class="weekday-pill active" data-day="1">Mon</button>
            <button type="button" class="weekday-pill active" data-day="2">Tue</button>
            <button type="button" class="weekday-pill active" data-day="3">Wed</button>
            <button type="button" class="weekday-pill active" data-day="4">Thu</button>
            <button type="button" class="weekday-pill active" data-day="5">Fri</button>
            <button type="button" class="weekday-pill" data-day="6">Sat</button>
          </div>
        </div>
        <div class="form-group" id="med-interval-wrap" style="display:none;">
          <label class="form-label" for="med-interval-hours">Repeat Every (Hours)</label>
          <select class="form-select" id="med-interval-hours">
            <option value="4">Every 4 hours</option>
            <option value="6">Every 6 hours</option>
            <option value="8" selected>Every 8 hours</option>
            <option value="12">Every 12 hours</option>
          </select>
        </div>
        <div class="form-group" id="med-sched-times-wrap">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px;">
            <label class="form-label" style="margin:0;" id="med-sched-times-label">Scheduled Time (Digital 12-Hour Picker)</label>
            <span id="dc-editing-hint" style="font-size:11.5px;font-weight:700;color:var(--mk-teal);"></span>
          </div>
          <input type="hidden" id="med-sched-times" value="08:00">

          <!-- Digital 12-Hour Clock Picker (matches Mobile Android AddMedicationActivity) -->
          <div class="digital-clock-box" id="med-digital-clock">
            <div class="dc-col">
              <button type="button" class="dc-step-btn" id="dc-hour-up" aria-label="Increase hour">&#9650;</button>
              <div class="dc-digit" id="dc-hour-val">08</div>
              <button type="button" class="dc-step-btn" id="dc-hour-down" aria-label="Decrease hour">&#9660;</button>
            </div>
            <div class="dc-colon">:</div>
            <div class="dc-col">
              <button type="button" class="dc-step-btn" id="dc-min-up" aria-label="Increase minute">&#9650;</button>
              <div class="dc-digit" id="dc-min-val">00</div>
              <button type="button" class="dc-step-btn" id="dc-min-down" aria-label="Decrease minute">&#9660;</button>
            </div>
            <div class="dc-ampm-col">
              <button type="button" class="dc-ampm-btn active" id="dc-am-btn">AM</button>
              <button type="button" class="dc-ampm-btn" id="dc-pm-btn">PM</button>
            </div>
          </div>

          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-top:8px;">
            <div id="med-time-chips" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;"></div>
            <button type="button" class="btn btn-secondary btn-sm" id="btn-dc-add-time" style="white-space:nowrap;display:none;">+ Add another time</button>
          </div>

          <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:10px;">
            <button type="button" class="btn btn-soft btn-sm med-time-rel" data-add-min="1">In 1 min</button>
            <button type="button" class="btn btn-soft btn-sm med-time-rel" data-add-min="2">In 2 min</button>
            <button type="button" class="btn btn-soft btn-sm med-time-preset" data-times="08:00">Morning (8:00 AM)</button>
            <button type="button" class="btn btn-soft btn-sm med-time-preset med-multi-preset" data-times="08:00, 20:00">Twice Daily (8 AM &amp; 8 PM)</button>
            <button type="button" class="btn btn-soft btn-sm med-time-preset med-multi-preset" data-times="08:00, 14:00, 20:00">3x Daily</button>
          </div>
        </div>
        <div class="card" style="background:var(--mk-teal-soft);border-color:var(--mk-teal-border);padding:12px 14px;margin-top:10px;">
          <div style="font-size:11px;font-weight:800;color:var(--mk-teal);text-transform:uppercase;">Live Schedule Summary</div>
          <div id="med-sched-live-summary" style="font-weight:700;font-size:14px;margin-top:2px;">Every day at 8:00 AM</div>
        </div>
      </div>

      <!-- SECTION C: Reminder Settings -->
      <div class="med-wiz-step" data-wiz-step="3" style="display:none;">
        <input type="hidden" id="med-reminder-mode" value="normal">
        <div class="choice-card selected med-mode-card" data-rem-mode="normal" role="button" tabindex="0">
          <div class="choice-icon">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
          </div>
          <div>
            <div style="font-weight:700;">Normal Reminder</div>
            <div style="font-size:13px;color:var(--mk-text-secondary);">Receive a regular notification when it is time.</div>
          </div>
          <div class="choice-radio">&#10003;</div>
        </div>
        <div class="choice-card med-mode-card" data-rem-mode="persistent_alarm" role="button" tabindex="0">
          <div class="choice-icon" style="background:var(--mk-amber-soft);color:var(--mk-amber);">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2 2M5 3 2 6M22 6l-3-3"/></svg>
          </div>
          <div>
            <div style="font-weight:700;">Persistent Alarm</div>
            <div style="font-size:13px;color:var(--mk-text-secondary);">Keep sounding until you stop or snooze the alarm.</div>
          </div>
          <div class="choice-radio"></div>
        </div>
        <div style="display:flex;gap:10px;align-items:center;margin:12px 0;">
          <button type="button" class="btn btn-soft btn-sm" id="btn-wiz-preview-sound">Preview Alarm Sound</button>
          <span style="font-size:12px;color:var(--mk-text-secondary);">Test how your reminder sounds before saving.</span>
        </div>
        <div class="callout-disclaimer">
          <div>Web persistent alarms loop while MediKin is open in your browser. For full background alarms when closed, use the MediKin Android app.</div>
        </div>
      </div>

      <!-- SECTION D: Additional Info & Medication Preview -->
      <div class="med-wiz-step" data-wiz-step="4" style="display:none;">
        <div class="form-row">
          <div class="form-group">
            <label class="form-label" for="med-doctor">Prescribing Doctor (optional)</label>
            <input class="form-control" id="med-doctor" placeholder="e.g. Dr. Santos">
          </div>
          <div class="form-group">
            <label class="form-label" for="med-initial-qty">Initial Stock Quantity (optional)</label>
            <input class="form-control" type="number" min="0" step="1" id="med-initial-qty" placeholder="e.g. 30">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label" for="med-instructions">Instructions &amp; Notes (optional)</label>
          <textarea class="form-control" id="med-instructions" rows="2" placeholder="Take after breakfast with water"></textarea>
        </div>

        <div class="card" style="background:var(--mk-bg);margin-top:10px;">
          <div style="font-size:11px;font-weight:800;color:var(--mk-teal);text-transform:uppercase;margin-bottom:8px;">Medication Summary Preview</div>
          <div id="med-preview-summary" style="font-size:13.5px;display:flex;flex-direction:column;gap:4px;"></div>
        </div>
      </div>

      <!-- Sticky Wizard Footer -->
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:18px;padding-top:14px;border-top:1px solid var(--mk-border);">
        <button type="button" class="btn btn-secondary" id="btn-wiz-prev" style="display:none;">&lsaquo; Previous</button>
        <div style="display:flex;gap:10px;margin-left:auto;">
          <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
          <button type="button" class="btn btn-primary" id="btn-wiz-next">Next &rsaquo;</button>
          <button type="submit" class="btn btn-primary" id="btn-wiz-save" style="display:none;">Save Medication</button>
        </div>
      </div>
    </form>
  </div>
</div>
