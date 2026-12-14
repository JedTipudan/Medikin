<div class="page-header">
  <div>
    <h1 class="page-title">Reports &amp; Adherence Insights</h1>
    <p class="page-subtitle">Real adherence statistics calculated from your recorded medication activities.</p>
  </div>
  <div class="no-print" style="display:flex;gap:8px;flex-wrap:wrap;">
    <select class="form-select" id="report-period" style="width:auto;">
      <option value="daily">Daily (Today)</option>
      <option value="weekly" selected>Weekly (Last 7 days)</option>
      <option value="monthly">Monthly (Last 30 days)</option>
    </select>
    <button type="button" class="btn btn-soft btn-sm" id="btn-export-csv">Export CSV</button>
    <button type="button" class="btn btn-secondary btn-sm" onclick="window.print()">Print / PDF</button>
  </div>
</div>

<section class="grid-4" style="margin-bottom:20px;">
  <div class="stat-card">
    <div class="stat-label">Adherence Estimate</div>
    <div id="rep-adherence" class="stat-value">0%</div>
    <div class="stat-meta">Taken + Given / Scheduled</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Scheduled Doses</div>
    <div id="rep-scheduled" class="stat-value">0</div>
    <div id="rep-completed" class="stat-meta">0 completed</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Skipped Doses</div>
    <div id="rep-skipped" class="stat-value">0</div>
    <div class="stat-meta">Intentionally skipped</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Missed Doses</div>
    <div id="rep-missed" class="stat-value">0</div>
    <div class="stat-meta">Past grace period</div>
  </div>
</section>

<div class="grid-2" style="margin-bottom:20px;">
  <section class="card">
    <div class="card-header"><h2 class="card-title">Daily Adherence Trend</h2></div>
    <div id="report-chart-bars" style="display:flex;align-items:flex-end;gap:10px;height:180px;padding:12px 4px 0;"></div>
  </section>

  <section class="card">
    <div class="card-header"><h2 class="card-title">Adherence by Patient</h2></div>
    <div id="report-by-patient"></div>
  </section>
</div>

<section class="card" style="margin-bottom:18px;">
  <div class="card-header"><h2 class="card-title">Medication Breakdown</h2></div>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr><th>Patient</th><th>Medication</th><th>Scheduled</th><th>Taken/Given</th><th>Skipped</th><th>Missed</th><th>Adherence</th></tr>
      </thead>
      <tbody id="report-med-tbody"></tbody>
    </table>
  </div>
</section>

<div class="callout-disclaimer">
  <div>
    <strong style="color:var(--mk-text);">Not medical advice:</strong>
    Adherence percentages reflect recorded doses in MediKin and are not medical outcomes or clinical advice. Always consult your physician or pharmacist before making any changes to a prescription.
  </div>
</div>
