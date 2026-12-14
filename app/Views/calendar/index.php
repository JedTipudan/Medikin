<div class="page-header">
  <div>
    <h1 class="page-title">Calendar</h1>
    <p class="page-subtitle">Track scheduled, taken, given, skipped, and missed doses across days, weeks, and months.</p>
  </div>
  <div style="display:flex;gap:6px;">
    <button type="button" class="btn btn-sm btn-soft cal-view-btn" data-view="month">Month</button>
    <button type="button" class="btn btn-sm btn-secondary cal-view-btn" data-view="week">Week</button>
    <button type="button" class="btn btn-sm btn-secondary cal-view-btn" data-view="day">Day</button>
  </div>
</div>

<div class="grid-main-aside">
  <section class="card">
    <div class="card-header">
      <h2 id="cal-month-title" class="card-title">Month</h2>
      <div style="display:flex;gap:8px;">
        <button type="button" class="btn btn-sm btn-secondary" id="cal-prev" aria-label="Previous">&lsaquo;</button>
        <button type="button" class="btn btn-sm btn-secondary" id="cal-today">Today</button>
        <button type="button" class="btn btn-sm btn-secondary" id="cal-next" aria-label="Next">&rsaquo;</button>
      </div>
    </div>
    <div id="calendar-grid-container"></div>
    <div class="cal-legend">
      <span><i class="cal-dot all_recorded"></i> All recorded</span>
      <span><i class="cal-dot in_progress"></i> In progress</span>
      <span><i class="cal-dot missed"></i> Missed</span>
    </div>
  </section>

  <section class="card">
    <div class="card-header">
      <h2 id="cal-selected-day-title" class="card-title">Selected Day</h2>
    </div>
    <div id="cal-day-doses"></div>
  </section>
</div>
