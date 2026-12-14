<div class="page-header">
  <div>
    <h1 class="page-title">Schedules &amp; Reminders</h1>
    <p class="page-subtitle">Configure flexible medication schedules and local reminders (powered by Factory Method &amp; Adapter).</p>
  </div>
  <div style="display:flex;gap:10px;flex-wrap:wrap;">
    <button type="button" class="btn btn-soft" id="btn-test-reminder">Test reminder</button>
    <button type="button" class="btn btn-primary" id="btn-open-schedule-modal">+ Add schedule</button>
  </div>
</div>

<div class="callout-disclaimer" style="margin-bottom:18px;">
  <div>
    <strong style="color:var(--mk-text);">Browser Notification Notice:</strong>
    Web reminders use your browser's Notification API when permission is granted and the browser is running. For reliable background alarms when closed, install the native MediKin Android APK.
  </div>
</div>

<div id="schedules-list" class="grid-2"></div>

<div class="modal-backdrop" id="modal-schedule">
  <div class="modal-dialog">
    <div class="modal-header">
      <h3 class="modal-title">Create Medication Schedule</h3>
      <button type="button" class="modal-close" data-close-modal>&times;</button>
    </div>
    <form id="form-schedule">
      <div class="form-group">
        <label class="form-label" for="sched-med-id">Medication *</label>
        <select class="form-select" id="sched-med-id" required></select>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="sched-pattern">Repeat pattern *</label>
          <select class="form-select" id="sched-pattern" required>
            <option value="once_daily">Once daily</option>
            <option value="multiple_daily">Multiple times daily</option>
            <option value="weekdays">Selected weekdays</option>
            <option value="custom_times">Custom times</option>
            <option value="interval_hours">Every N hours</option>
            <option value="specific_dates">Specific dates</option>
            <option value="prn">As needed (PRN — never marked missed)</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label" for="sched-start-date">Start date *</label>
          <input class="form-control" type="date" id="sched-start-date" required>
        </div>
      </div>
      <div class="form-group" id="sched-times-wrap">
        <label class="form-label" for="sched-times">Scheduled times (comma-separated 24h HH:MM)</label>
        <input class="form-control" id="sched-times" value="08:00" placeholder="08:00, 20:00">
      </div>
      <div class="form-group" id="sched-interval-wrap" style="display:none;">
        <label class="form-label" for="sched-interval">Interval (hours)</label>
        <input class="form-control" type="number" min="1" max="24" id="sched-interval" value="8">
      </div>
      <div class="form-group" id="sched-weekdays-wrap" style="display:none;">
        <label class="form-label">Weekdays</label>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <label><input type="checkbox" class="sched-wd" value="0"> Sun</label>
          <label><input type="checkbox" class="sched-wd" value="1" checked> Mon</label>
          <label><input type="checkbox" class="sched-wd" value="2"> Tue</label>
          <label><input type="checkbox" class="sched-wd" value="3" checked> Wed</label>
          <label><input type="checkbox" class="sched-wd" value="4"> Thu</label>
          <label><input type="checkbox" class="sched-wd" value="5" checked> Fri</label>
          <label><input type="checkbox" class="sched-wd" value="6"> Sat</label>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="sched-grace">Grace period (minutes)</label>
          <input class="form-control" type="number" min="10" max="720" id="sched-grace" value="60">
        </div>
        <div class="form-group" style="display:flex;align-items:center;padding-top:24px;">
          <label style="display:inline-flex;align-items:center;gap:8px;font-weight:600;cursor:pointer;">
            <input type="checkbox" id="sched-reminder" checked> Enable local reminder
          </label>
        </div>
      </div>
      <div class="form-group">
        <label class="form-label" for="sched-instructions">Schedule instructions</label>
        <input class="form-control" id="sched-instructions" placeholder="e.g. With breakfast">
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end;">
        <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
        <button type="submit" class="btn btn-primary">Create schedule</button>
      </div>
    </form>
  </div>
</div>
