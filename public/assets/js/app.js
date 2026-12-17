/**
 * MediKin Web Application Interactive Controller
 * Connects every MVC view to the PHP REST API and IndexedDB offline store.
 */
(function () {
  const API = window.MediKinAPI;
  const DB = window.MediKinDB;
  const Notif = window.MediKinNotifications;
  const page = document.body.dataset.page || '';

  const state = {
    patientId: sessionStorage.getItem('medikin_selected_patient') || '',
    patients: [],
    medications: [],
    caregivers: [],
    calView: 'month',
    calDate: new Date().toISOString().slice(0, 10),
    calSelectedDate: new Date().toISOString().slice(0, 10)
  };

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;')
      .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function statusBadge(status) {
    const s = (status || 'scheduled').toLowerCase();
    const label = s.charAt(0).toUpperCase() + s.slice(1);
    return `<span class="badge badge-${esc(s)}">${esc(label)}</span>`;
  }

  function formatTime(timeStr) {
    if (!timeStr) return '';
    const parts = String(timeStr).split(':');
    const h = parseInt(parts[0], 10);
    const m = parts[1] || '00';
    if (window.MEDIKIN && window.MEDIKIN.cookies && window.MEDIKIN.cookies.time_format === '24h') {
      return `${String(h).padStart(2, '0')}:${m}`;
    }
    const suffix = h >= 12 ? 'PM' : 'AM';
    const h12 = h % 12 || 12;
    return `${h12}:${m} ${suffix}`;
  }

  function openModal(id) {
    const el = document.getElementById(id);
    if (el) el.classList.add('open');
  }
  function closeAllModals() {
    document.querySelectorAll('.modal-backdrop.open').forEach((m) => m.classList.remove('open'));
  }
  document.addEventListener('click', (e) => {
    if (e.target.matches('[data-close-modal]') || e.target.classList.contains('modal-backdrop')) {
      closeAllModals();
    }
  });

  // Mobile Web Hamburger Sidebar Drawer (☰)
  const btnMobileMenu = document.getElementById('btn-mobile-menu');
  const btnMobileMenuClose = document.getElementById('btn-mobile-menu-close');
  const appSidebar = document.getElementById('app-sidebar');
  const mobileBackdrop = document.getElementById('mobile-sidebar-backdrop');
  function closeMobileDrawer() {
    if (appSidebar) appSidebar.classList.remove('mobile-open');
    if (mobileBackdrop) mobileBackdrop.classList.remove('open');
    if (btnMobileMenu) btnMobileMenu.setAttribute('aria-expanded', 'false');
  }
  function openMobileDrawer() {
    if (appSidebar) appSidebar.classList.add('mobile-open');
    if (mobileBackdrop) mobileBackdrop.classList.add('open');
    if (btnMobileMenu) btnMobileMenu.setAttribute('aria-expanded', 'true');
  }
  if (btnMobileMenu && appSidebar) {
    btnMobileMenu.addEventListener('click', () => {
      if (appSidebar.classList.contains('mobile-open')) closeMobileDrawer();
      else openMobileDrawer();
    });
  }
  if (btnMobileMenuClose) btnMobileMenuClose.addEventListener('click', closeMobileDrawer);
  if (mobileBackdrop) mobileBackdrop.addEventListener('click', closeMobileDrawer);
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeMobileDrawer();
  });

  // Topbar Instant Dark/Light Mode Toggle (synced with PHP Cookie & Settings)
  function applyThemeUI(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    try { localStorage.setItem('medikin_theme', theme); } catch {}
    document.cookie = 'medikin_theme=' + encodeURIComponent(theme) + '; path=/; max-age=' + (90 * 86400) + '; SameSite=Lax';
    const lbl = document.getElementById('theme-toggle-label');
    if (lbl) lbl.textContent = theme === 'dark' ? 'Light' : 'Dark';
    const sel = document.getElementById('set-theme');
    if (sel && (theme === 'dark' || theme === 'light')) sel.value = theme;
  }
  const btnThemeToggle = document.getElementById('btn-theme-toggle');
  if (btnThemeToggle) {
    btnThemeToggle.addEventListener('click', async () => {
      const cur = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
      const next = cur === 'dark' ? 'light' : 'dark';
      applyThemeUI(next);
      try { await API.put('/settings', { theme: next }); } catch {}
    });
  }

  // Logout handlers with confirmation dialog (works online & offline)
  function confirmAndLogout() {
    const existing = document.getElementById('modal-confirm-logout');
    if (existing) existing.remove();
    const modal = document.createElement('div');
    modal.id = 'modal-confirm-logout';
    modal.className = 'modal-backdrop open';
    modal.innerHTML = `
      <div class="modal-dialog" style="max-width:400px;">
        <div class="modal-header">
          <h3 class="modal-title">Sign Out?</h3>
          <button type="button" class="modal-close" id="btn-logout-x">&times;</button>
        </div>
        <p style="margin:0 0 18px;color:var(--mk-text-secondary);font-size:14px;">
          Are you sure you want to sign out of your MediKin account? Any unsynced offline records remain safely stored for your account.
        </p>
        <div style="display:flex;gap:10px;justify-content:flex-end;">
          <button type="button" class="btn btn-secondary" id="btn-logout-cancel">Cancel</button>
          <button type="button" class="btn btn-danger" id="btn-logout-confirm">Sign Out</button>
        </div>
      </div>`;
    document.body.appendChild(modal);
    const close = () => modal.remove();
    document.getElementById('btn-logout-x').onclick = close;
    document.getElementById('btn-logout-cancel').onclick = close;
    document.getElementById('btn-logout-confirm').onclick = async () => {
      try { await API.post('/auth/logout', {}); } catch { /* allow offline sign out */ }
      sessionStorage.clear();
      window.location.replace(window.MEDIKIN.baseUrl + '/login');
    };
  }
  const btnLogoutSide = document.getElementById('btn-logout-sidebar');
  if (btnLogoutSide) btnLogoutSide.addEventListener('click', confirmAndLogout);
  const btnLogoutSet = document.getElementById('btn-logout-settings');
  if (btnLogoutSet) btnLogoutSet.addEventListener('click', confirmAndLogout);

  // ==================== NOTIFICATION CENTER ====================
  let ncDoses = [];
  let ncFilter = 'all';

  async function refreshNotificationBell() {
    try {
      const res = await API.get('/dashboard' + patientQueryParam('?'));
      ncDoses = (res.data && res.data.today_doses) || [];
    } catch {
      ncDoses = await DB.getAll('occurrences');
    }
    const attention = ncDoses.filter((d) => d.status === 'scheduled' || d.status === 'missed').length;
    const badge = document.getElementById('notif-bell-badge');
    if (badge) {
      badge.textContent = String(attention);
      badge.style.display = attention > 0 ? 'inline-flex' : 'none';
    }
  }

  function renderNotificationCenter() {
    const listEl = document.getElementById('nc-list');
    if (!listEl) return;
    const nowHHMM = new Date().toTimeString().slice(0, 5);
    const filtered = ncDoses.filter((d) => {
      const t = String(d.scheduled_time || '').slice(0, 5);
      if (ncFilter === 'upcoming') return d.status === 'scheduled' && t >= nowHHMM;
      if (ncFilter === 'active') return d.status === 'scheduled' && t <= nowHHMM;
      if (ncFilter === 'missed') return d.status === 'missed';
      return true;
    });
    if (filtered.length === 0) {
      listEl.innerHTML = '<div class="empty-state" style="padding:24px 12px;"><h3>You\'re all caught up</h3><p>No reminders match this filter right now.</p></div>';
      return;
    }
    listEl.innerHTML = filtered.map((d) => `
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:12px 0;border-bottom:1px solid var(--mk-border);">
        <div>
          <strong>${esc(d.medication_name)}</strong>
          <span class="badge ${d.reminder_mode === 'persistent_alarm' ? 'badge-amber' : 'badge-slate'}" style="font-size:10px;margin-left:4px;">${d.reminder_mode === 'persistent_alarm' ? 'Alarm' : 'Normal'}</span>
          <div style="font-size:12px;color:var(--mk-text-secondary);">${esc(formatTime(d.scheduled_time))} · ${esc(d.patient_name)} · ${esc(d.prescribed_dosage)} ${esc(d.unit)}</div>
        </div>
        ${statusBadge(d.status)}
      </div>`).join('');
  }

  const btnNotifCenter = document.getElementById('btn-notif-center');
  if (btnNotifCenter) {
    btnNotifCenter.addEventListener('click', async () => {
      await refreshNotificationBell();
      renderNotificationCenter();
      openModal('modal-notif-center');
    });
  }
  document.querySelectorAll('.nc-tab').forEach((tab) => {
    tab.addEventListener('click', () => {
      ncFilter = tab.dataset.ncFilter;
      document.querySelectorAll('.nc-tab').forEach((t) => {
        t.className = 'btn btn-sm nc-tab ' + (t === tab ? 'btn-soft' : 'btn-secondary');
      });
      renderNotificationCenter();
    });
  });
  const btnNcTest = document.getElementById('btn-nc-test-alarm');
  if (btnNcTest) {
    btnNcTest.addEventListener('click', () => {
      closeAllModals();
      Notif.startPersistentAlarm({
        key: 'nc-preview-' + Date.now(),
        title: 'MediKin Persistent Alarm Preview',
        body: 'Looping alarm sound active. Tap Stop or Snooze to test.',
        snoozeMinutes: 5
      });
    });
  }

  // Global Patient Selector
  async function loadGlobalPatients() {
    try {
      const res = await API.get('/patients');
      state.patients = res.data || [];
      await DB.replaceAll('patients', state.patients);
    } catch {
      state.patients = await DB.getAll('patients');
    }
    const sel = document.getElementById('global-patient-selector');
    if (sel) {
      sel.innerHTML = '<option value="">Everyone</option>' +
        state.patients.map((p) => `<option value="${p.id}" ${String(p.id) === String(state.patientId) ? 'selected' : ''}>${esc(p.full_name)}</option>`).join('');
      sel.onchange = () => {
        state.patientId = sel.value;
        sessionStorage.setItem('medikin_selected_patient', state.patientId);
        initCurrentPage();
      };
    }
  }

  function patientQueryParam(prefix = '?') {
    return state.patientId ? `${prefix}patient_id=${encodeURIComponent(state.patientId)}` : '';
  }

  // ==================== DASHBOARD ====================
  async function initDashboard() {
    const btnSync = document.getElementById('btn-sync-now');
    if (btnSync) {
      btnSync.onclick = async () => {
        const res = await API.syncPendingOperations();
        API.showToast(res.synced > 0 ? `Synced ${res.synced} items.` : 'All records are up to date.', 'success');
        initDashboard();
      };
    }

    // Load caregivers for the Given dropdown (only when caregiving is enabled)
    const trackingMode = (window.MEDIKIN.user && window.MEDIKIN.user.tracking_mode) || 'both';
    if (trackingMode !== 'myself') {
      try {
        const cgRes = await API.get('/caregivers');
        state.caregivers = cgRes.data || [];
        await DB.replaceAll('caregivers', state.caregivers);
      } catch {
        state.caregivers = await DB.getAll('caregivers');
      }
    } else {
      state.caregivers = [];
    }

    let data;
    try {
      const res = await API.get('/dashboard' + patientQueryParam('?'));
      data = res.data;
      if (data.today_doses) await DB.replaceAll('occurrences', data.today_doses);
    } catch {
      const cachedOcc = await DB.getAll('occurrences');
      const cachedMeds = await DB.getAll('medications');
      const comp = cachedOcc.filter((o) => o.status === 'taken' || o.status === 'given').length;
      data = {
        date_label: new Date().toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric' }),
        greeting: 'Offline Mode',
        user_name: (window.MEDIKIN.user && window.MEDIKIN.user.full_name) || '',
        total_patients: state.patients.length,
        active_medications: cachedMeds.length,
        today_summary: {
          scheduled: cachedOcc.length,
          taken_and_given: comp,
          skipped: cachedOcc.filter((o) => o.status === 'skipped').length,
          missed: cachedOcc.filter((o) => o.status === 'missed').length,
          pending: cachedOcc.filter((o) => o.status === 'scheduled').length,
          adherence_percent: cachedOcc.length ? Math.round((comp / cachedOcc.length) * 100) : 0
        },
        today_doses: cachedOcc,
        recent_activities: [],
        low_stock_alerts: []
      };
    }

    const s = data.today_summary || {};
    document.getElementById('dash-date').textContent = data.date_label || '';
    document.getElementById('dash-greeting').textContent = `${data.greeting}, ${data.user_name}`;
    document.getElementById('kpi-adherence').textContent = `${s.adherence_percent ?? 0}%`;
    document.getElementById('kpi-taken-given').textContent = `${s.taken_and_given ?? 0} of ${s.scheduled ?? 0} scheduled doses`;
    document.getElementById('kpi-pending').textContent = `${s.pending ?? 0}`;
    document.getElementById('kpi-skip-miss').textContent = `${s.skipped ?? 0} skipped · ${s.missed ?? 0} missed`;
    document.getElementById('kpi-active-meds').textContent = `${data.active_medications ?? 0}`;
    document.getElementById('kpi-patients').textContent = `${data.total_patients ?? 0} patient profile(s)`;
    document.getElementById('kpi-low-stock').textContent = `${(data.low_stock_alerts || []).length}`;

    const dosesEl = document.getElementById('today-doses-list');
    const doses = data.today_doses || [];
    ncDoses = doses;
    refreshNotificationBell();

    // Featured Next Medication Reminder Card
    const nextBox = document.getElementById('dash-next-reminder');
    const nextDose = doses.find((d) => d.status === 'scheduled');
    if (nextBox) {
      if (nextDose) {
        nextBox.style.display = 'block';
        const isAlarm = nextDose.reminder_mode === 'persistent_alarm';
        nextBox.innerHTML = `
          <div style="display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;">
            <div>
              <div style="font-size:11px;font-weight:800;letter-spacing:0.06em;color:var(--mk-teal);text-transform:uppercase;">
                NEXT MEDICATION REMINDER · ${isAlarm ? 'PERSISTENT ALARM' : 'NORMAL REMINDER'}
              </div>
              <div style="font-size:20px;font-weight:800;margin-top:2px;">${esc(nextDose.medication_name)} ${esc(nextDose.strength || '')}</div>
              <div style="font-size:13.5px;color:var(--mk-text-secondary);">${esc(formatTime(nextDose.scheduled_time))} · ${esc(nextDose.patient_name)} · ${esc(nextDose.prescribed_dosage)} ${esc(nextDose.unit)}</div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
              <button type="button" class="btn btn-primary btn-sm" id="btn-next-record">Record Dose</button>
              <a href="${window.MEDIKIN.baseUrl}/schedules" class="btn btn-secondary btn-sm">View Schedule</a>
            </div>
          </div>`;
        document.getElementById('btn-next-record').onclick = () => openRecordActivityModal(nextDose);
      } else {
        nextBox.style.display = 'none';
      }
    }

    if (doses.length === 0) {
      dosesEl.innerHTML = `
        <div class="empty-state">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M10.5 20.5 3.5 13.5a4.95 4.95 0 1 1 7-7l7 7a4.95 4.95 0 1 1-7 7z"/><path d="M8.5 8.5l7 7" stroke="var(--mk-teal)"/></svg>
          <h3>You're all caught up</h3>
          <p>No doses scheduled today. Add a medication and schedule to activate reminders and timeline tracking.</p>
          <a href="${window.MEDIKIN.baseUrl}/medications" class="btn btn-primary">Add medication</a>
        </div>`;
    } else {
      // Group into Morning / Afternoon / Evening / Night Timeline
      const groups = { Morning: [], Afternoon: [], Evening: [], Night: [] };
      doses.forEach((d) => {
        const h = parseInt(String(d.scheduled_time || '08:00').split(':')[0], 10);
        if (h >= 5 && h < 12) groups.Morning.push(d);
        else if (h >= 12 && h < 17) groups.Afternoon.push(d);
        else if (h >= 17 && h < 21) groups.Evening.push(d);
        else groups.Night.push(d);
      });

      dosesEl.innerHTML = Object.entries(groups).filter(([, arr]) => arr.length > 0).map(([label, arr]) => `
        <div style="margin-bottom:14px;">
          <div style="font-size:11.5px;font-weight:800;letter-spacing:0.06em;text-transform:uppercase;color:var(--mk-teal);padding:6px 0 4px;">${label}</div>
          ${arr.map((d) => `
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 0;border-bottom:1px solid var(--mk-border);flex-wrap:wrap;">
              <div>
                <div style="font-weight:700;font-size:15px;">
                  ${esc(d.medication_name)} <span style="font-weight:500;color:var(--mk-text-secondary);">${esc(d.strength || '')}</span>
                  <span class="badge ${d.reminder_mode === 'persistent_alarm' ? 'badge-amber' : 'badge-slate'}" style="font-size:10px;padding:2px 7px;margin-left:4px;">${d.reminder_mode === 'persistent_alarm' ? 'Alarm' : 'Normal'}</span>
                </div>
                <div style="font-size:13px;color:var(--mk-text-secondary);">
                  ${esc(formatTime(d.scheduled_time))} · ${esc(d.patient_name)} · ${esc(d.prescribed_dosage)} ${esc(d.unit)}
                </div>
              </div>
              <div style="display:flex;align-items:center;gap:8px;">
                ${statusBadge(d.status)}
                ${d.status === 'scheduled' ? `<button class="btn btn-primary btn-sm" data-record-occ='${esc(JSON.stringify(d))}'>Record</button>` : ''}
              </div>
            </div>`).join('')}
        </div>`).join('');

      dosesEl.querySelectorAll('[data-record-occ]').forEach((btn) => {
        btn.addEventListener('click', () => openRecordActivityModal(JSON.parse(btn.dataset.recordOcc)));
      });

      // Check due occurrences immediately & every 30s while tab stays open
      Notif.checkDueOccurrences(doses, 5, (occ) => openRecordActivityModal(occ));
      if (!window.__mkAlarmInterval) {
        window.__mkAlarmInterval = setInterval(() => {
          Notif.checkDueOccurrences(ncDoses, 5, (occ) => openRecordActivityModal(occ));
        }, 30000);
      }
    }

    const lowEl = document.getElementById('dash-low-stock-list');
    const lows = data.low_stock_alerts || [];
    lowEl.innerHTML = lows.length === 0
      ? '<p style="margin:0;color:var(--mk-text-secondary);">All tracked medications have sufficient stock.</p>'
      : lows.map((i) => `
        <div style="display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--mk-border);">
          <div><strong>${esc(i.medication_name)}</strong><div style="font-size:12px;">${esc(i.patient_name)}</div></div>
          <span class="badge badge-red">${esc(i.available_quantity)} ${esc(i.unit)} left</span>
        </div>`).join('');

    const recEl = document.getElementById('dash-recent-list');
    const recs = data.recent_activities || [];
    recEl.innerHTML = recs.length === 0
      ? '<p style="margin:0;color:var(--mk-text-secondary);">No recorded activities yet.</p>'
      : recs.slice(0, 6).map((a) => `
        <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--mk-border);">
          <div>
            <strong>${esc(a.medication_name)}</strong>
            <div style="font-size:12px;color:var(--mk-text-secondary);">${esc(a.patient_name)} · by ${esc(a.recorded_by)}</div>
          </div>
          ${statusBadge(a.status)}
        </div>`).join('');
  }

  function openRecordActivityModal(occ) {
    document.getElementById('act-modal-title').textContent = `Record: ${occ.medication_name}`;
    document.getElementById('act-occ-id').value = occ.id;
    document.getElementById('act-med-id').value = occ.medication_id;
    document.getElementById('act-patient-id').value = occ.patient_id;
    document.getElementById('act-status').value = 'taken';
    document.getElementById('act-notes').value = '';
    document.getElementById('act-caregiver-wrap').style.display = 'none';

    const cgSel = document.getElementById('act-caregiver-id');
    cgSel.innerHTML = '<option value="">Select caregiver (optional)</option>' +
      state.caregivers.map((c) => `<option value="${c.id}">${esc(c.full_name)} (${esc(c.relationship)})</option>`).join('');

    document.getElementById('act-status').onchange = (e) => {
      document.getElementById('act-caregiver-wrap').style.display = e.target.value === 'given' ? 'block' : 'none';
    };

    const form = document.getElementById('form-record-activity');
    form.onsubmit = async (e) => {
      e.preventDefault();
      const payload = {
        occurrence_id: parseInt(document.getElementById('act-occ-id').value, 10),
        medication_id: parseInt(document.getElementById('act-med-id').value, 10),
        patient_id: parseInt(document.getElementById('act-patient-id').value, 10),
        status: document.getElementById('act-status').value,
        caregiver_id: document.getElementById('act-caregiver-id').value || null,
        notes: document.getElementById('act-notes').value.trim(),
        operation_id: (crypto && crypto.randomUUID) ? crypto.randomUUID() : 'op-' + Date.now()
      };
      try {
        await API.post('/activities', payload);
        API.showToast('Activity recorded! Inventory & dashboard updated.', 'success');
      } catch (err) {
        if (err.isOffline) {
          await DB.enqueueSync('activity', 'create', payload);
          API.updateOnlineBadge((await DB.getAll('syncQueue')).length);
          API.showToast('Saved offline. Will sync automatically when online.', 'default');
        } else {
          API.showToast(err.message, 'error');
          return;
        }
      }
      closeAllModals();
      initCurrentPage();
    };
    openModal('modal-record-activity');
  }

  // ==================== PATIENTS ====================
  async function initPatients() {
    const showArchived = document.getElementById('toggle-archived-patients').checked;
    document.getElementById('toggle-archived-patients').onchange = initPatients;

    let list = [];
    try {
      const res = await API.get('/patients' + (showArchived ? '?include_archived=1' : ''));
      list = res.data || [];
      if (!showArchived) await DB.replaceAll('patients', list);
    } catch {
      list = await DB.getAll('patients');
    }

    const grid = document.getElementById('patients-grid');
    if (list.length === 0) {
      grid.innerHTML = '<div class="card empty-state" style="grid-column:1/-1;"><h3>No patient profiles yet</h3><p>Add yourself or a loved one to begin organizing medications.</p></div>';
    } else {
      grid.innerHTML = list.map((p) => `
        <div class="card">
          <div style="display:flex;align-items:center;gap:12px;margin-bottom:12px;">
            <div style="width:44px;height:44px;border-radius:14px;background:${esc(p.avatar_color || '#0F766E')};color:#fff;display:grid;place-items:center;font-weight:800;font-size:18px;">
              ${esc((p.full_name || 'P').charAt(0).toUpperCase())}
            </div>
            <div>
              <div style="font-weight:800;font-size:16px;">${esc(p.full_name)}</div>
              <div style="font-size:13px;color:var(--mk-text-secondary);">${esc(p.relationship || 'Self')} ${p.is_archived == 1 ? '· Archived' : ''}</div>
            </div>
          </div>
          <div style="font-size:13px;color:var(--mk-text-secondary);margin-bottom:14px;">
            <div><strong>Active medications:</strong> ${esc(p.active_medications_count ?? 0)}</div>
            ${p.date_of_birth ? `<div><strong>DOB:</strong> ${esc(p.date_of_birth)}</div>` : ''}
            ${p.emergency_contact ? `<div><strong>Emergency:</strong> ${esc(p.emergency_contact)}</div>` : ''}
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button class="btn btn-soft btn-sm" data-edit-patient='${esc(JSON.stringify(p))}'>Edit</button>
            ${p.is_archived == 1
              ? `<button class="btn btn-secondary btn-sm" data-restore-patient="${p.id}">Restore</button>`
              : `<button class="btn btn-danger btn-sm" data-archive-patient="${p.id}">Archive</button>`}
          </div>
        </div>`).join('');

      grid.querySelectorAll('[data-edit-patient]').forEach((b) => {
        b.onclick = () => openPatientModal(JSON.parse(b.dataset.editPatient));
      });
      grid.querySelectorAll('[data-archive-patient]').forEach((b) => {
        b.onclick = async () => {
          await API.del('/patients/' + b.dataset.archivePatient);
          API.showToast('Patient archived.', 'success');
          loadGlobalPatients();
          initPatients();
        };
      });
      grid.querySelectorAll('[data-restore-patient]').forEach((b) => {
        b.onclick = async () => {
          await API.put('/patients/' + b.dataset.restorePatient, { is_archived: 0 });
          API.showToast('Patient restored.', 'success');
          loadGlobalPatients();
          initPatients();
        };
      });
    }

    document.getElementById('btn-open-patient-modal').onclick = () => openPatientModal(null);
    document.getElementById('form-patient').onsubmit = async (e) => {
      e.preventDefault();
      const id = document.getElementById('patient-id').value;
      const payload = {
        full_name: document.getElementById('patient-name').value.trim(),
        relationship: document.getElementById('patient-relationship').value.trim() || 'Self',
        date_of_birth: document.getElementById('patient-dob').value || null,
        gender: document.getElementById('patient-gender').value,
        avatar_color: document.getElementById('patient-color').value,
        emergency_contact: document.getElementById('patient-emergency').value.trim(),
        notes: document.getElementById('patient-notes').value.trim()
      };
      try {
        if (id) await API.put('/patients/' + id, payload);
        else await API.post('/patients', payload);
        API.showToast(id ? 'Patient updated.' : 'Patient profile created.', 'success');
      } catch (err) {
        if (err.isOffline && !id) {
          await DB.enqueueSync('patient', 'create', payload);
          API.showToast('Patient saved offline. Will sync when online.', 'default');
        } else {
          API.showToast(err.message, 'error');
          return;
        }
      }
      closeAllModals();
      await loadGlobalPatients();
      initPatients();
    };
  }

  function openPatientModal(p) {
    document.getElementById('patient-modal-title').textContent = p ? 'Edit Patient Profile' : 'Add Patient Profile';
    document.getElementById('patient-id').value = p ? p.id : '';
    document.getElementById('patient-name').value = p ? p.full_name : '';
    document.getElementById('patient-relationship').value = p ? (p.relationship || 'Self') : 'Self';
    document.getElementById('patient-dob').value = p ? (p.date_of_birth || '') : '';
    document.getElementById('patient-gender').value = p ? (p.gender || '') : '';
    document.getElementById('patient-color').value = p ? (p.avatar_color || '#0F766E') : '#0F766E';
    document.getElementById('patient-emergency').value = p ? (p.emergency_contact || '') : '';
    document.getElementById('patient-notes').value = p ? (p.notes || '') : '';
    openModal('modal-patient');
  }

  // ==================== MEDICATIONS (GUIDED 4-STEP WIZARD) ====================
  let wizStep = 1;
  const wizTitles = [
    '',
    'Step 1 of 4 — Medication Information',
    'Step 2 of 4 — Medication Schedule',
    'Step 3 of 4 — Reminder Settings',
    'Step 4 of 4 — Additional Info & Preview'
  ];

  const DAY_NAMES = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  function getSelectedWeekdays() {
    const days = [];
    document.querySelectorAll('#med-weekday-pills .weekday-pill.active').forEach((b) => {
      days.push(parseInt(b.dataset.day, 10));
    });
    return days.sort((a, b) => a - b);
  }

  function updateWizardLiveSchedule() {
    const pat = document.getElementById('med-sched-pattern').value;
    const timesWrap = document.getElementById('med-sched-times-wrap');
    const wkWrap = document.getElementById('med-weekdays-wrap');
    const intWrap = document.getElementById('med-interval-wrap');
    const addBtn = document.getElementById('btn-dc-add-time');
    const summary = document.getElementById('med-sched-live-summary');

    if (timesWrap) timesWrap.style.display = (pat === 'prn' || pat === 'none') ? 'none' : 'block';
    if (wkWrap) wkWrap.style.display = pat === 'weekdays' ? 'block' : 'none';
    if (intWrap) intWrap.style.display = pat === 'interval_hours' ? 'block' : 'none';
    // Only allow adding multiple times when pattern is multiple_daily or weekdays
    const allowMulti = (pat === 'multiple_daily' || pat === 'weekdays');
    if (addBtn) addBtn.style.display = allowMulti ? 'inline-flex' : 'none';

    const rawTimes = (document.getElementById('med-sched-times').value || '').split(',').map((t) => t.trim()).filter(Boolean);
    const fmtTimes = rawTimes.map(formatTime).join(' and ');

    if (pat === 'prn') {
      summary.textContent = 'As needed (PRN — never marked missed)';
    } else if (pat === 'none') {
      summary.textContent = 'No schedule configured yet';
    } else if (pat === 'weekdays') {
      const days = getSelectedWeekdays();
      const dayLbl = days.length ? days.map((d) => DAY_NAMES[d]).join(', ') : 'Mon–Fri';
      summary.textContent = `${dayLbl} at ${fmtTimes || '8:00 AM'}`;
    } else if (pat === 'interval_hours') {
      const hrs = document.getElementById('med-interval-hours') ? document.getElementById('med-interval-hours').value : '8';
      summary.textContent = `Every ${hrs} hours starting at ${fmtTimes || '8:00 AM'}`;
    } else if (pat === 'once_daily') {
      summary.textContent = `Once daily at ${fmtTimes || '8:00 AM'}`;
    } else {
      summary.textContent = `Every day (${rawTimes.length}x daily) at ${fmtTimes || '8:00 AM'}`;
    }
  }

  function renderWizardStep() {
    document.querySelectorAll('.med-wiz-step').forEach((s) => {
      s.style.display = Number(s.dataset.wizStep) === wizStep ? 'block' : 'none';
    });
    document.getElementById('med-wizard-step-label').textContent = wizTitles[wizStep];
    document.getElementById('med-wizard-progress').style.width = `${wizStep * 25}%`;
    document.getElementById('btn-wiz-prev').style.display = wizStep > 1 ? 'inline-flex' : 'none';
    document.getElementById('btn-wiz-next').style.display = wizStep < 4 ? 'inline-flex' : 'none';
    document.getElementById('btn-wiz-save').style.display = wizStep === 4 ? 'inline-flex' : 'none';

    if (wizStep === 4) {
      const patSel = document.getElementById('med-patient-id');
      const patName = patSel.options[patSel.selectedIndex] ? patSel.options[patSel.selectedIndex].text : 'Self';
      const modeVal = document.getElementById('med-reminder-mode').value;
      const schedTxt = document.getElementById('med-sched-live-summary').textContent;
      document.getElementById('med-preview-summary').innerHTML = `
        <div><strong>Medication:</strong> ${esc(document.getElementById('med-name').value.trim())} ${esc(document.getElementById('med-strength').value.trim())}</div>
        <div><strong>Dosage:</strong> ${esc(document.getElementById('med-dosage').value)} ${esc(document.getElementById('med-unit').value)} (${esc(document.getElementById('med-form').value)})</div>
        <div><strong>Schedule:</strong> ${esc(schedTxt)}</div>
        <div><strong>Reminder:</strong> ${modeVal === 'persistent_alarm' ? 'Persistent Alarm' : 'Normal Reminder'}</div>
        <div><strong>Profile:</strong> ${esc(patName)}</div>`;
    }
  }

  async function initMedications() {
    const searchEl = document.getElementById('med-search');
    const statusEl = document.getElementById('med-status-filter');
    const modeEl = document.getElementById('med-mode-filter');
    searchEl.oninput = () => loadMedsTable();
    statusEl.onchange = () => loadMedsTable();
    if (modeEl) modeEl.onchange = () => loadMedsTable();
    document.getElementById('btn-open-med-modal').onclick = () => openMedModal(null);

    // Digital 12-Hour Time Picker Controller (supports clickable editable chips + pattern rules)
    let dcHour24 = 8;
    let dcMin = 0;
    let dcTimes = ['08:00'];
    let dcActiveIdx = 0;

    function dcFormat24(h, m) {
      return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0');
    }
    function dcSelectIndex(idx) {
      dcActiveIdx = Math.max(0, Math.min(idx, dcTimes.length - 1));
      const parts = (dcTimes[dcActiveIdx] || '08:00').split(':');
      dcHour24 = parseInt(parts[0], 10);
      if (Number.isNaN(dcHour24)) dcHour24 = 8;
      dcMin = parseInt(parts[1], 10) || 0;
      dcSyncUI();
    }
    function dcSyncUI() {
      const pat = document.getElementById('med-sched-pattern').value;
      const allowMulti = (pat === 'multiple_daily' || pat === 'weekdays');
      if (!allowMulti && dcTimes.length > 1) {
        dcTimes = [dcTimes[0]];
        dcActiveIdx = 0;
      }
      if (dcActiveIdx >= dcTimes.length) dcActiveIdx = dcTimes.length - 1;
      if (dcActiveIdx < 0) dcActiveIdx = 0;

      const cur24 = dcFormat24(dcHour24, dcMin);
      dcTimes[dcActiveIdx] = cur24;

      const h12 = dcHour24 === 0 ? 12 : (dcHour24 > 12 ? dcHour24 - 12 : dcHour24);
      const isAm = dcHour24 < 12;
      const hEl = document.getElementById('dc-hour-val');
      const mEl = document.getElementById('dc-min-val');
      const amEl = document.getElementById('dc-am-btn');
      const pmEl = document.getElementById('dc-pm-btn');
      const hintEl = document.getElementById('dc-editing-hint');
      if (hEl) hEl.textContent = String(h12).padStart(2, '0');
      if (mEl) mEl.textContent = String(dcMin).padStart(2, '0');
      if (amEl) amEl.classList.toggle('active', isAm);
      if (pmEl) pmEl.classList.toggle('active', !isAm);
      if (hintEl) {
        hintEl.textContent = dcTimes.length > 1
          ? `Editing Dose #${dcActiveIdx + 1} (tap any chip to edit)`
          : (pat === 'once_daily' ? '1 time only (Once daily)' : '');
      }

      document.getElementById('med-sched-times').value = dcTimes.join(', ');

      const chipsEl = document.getElementById('med-time-chips');
      if (chipsEl) {
        chipsEl.innerHTML = dcTimes.map((t, idx) => `
          <span class="dc-time-chip ${idx === dcActiveIdx ? 'active' : ''}" data-edit-time="${idx}" title="Click to edit this time">
            <span>#${idx + 1} ${esc(formatTime(t))}</span>
            ${dcTimes.length > 1 ? `<button type="button" data-rm-time="${idx}" aria-label="Remove time">&times;</button>` : ''}
          </span>`).join('');
        chipsEl.querySelectorAll('[data-edit-time]').forEach((chip) => {
          chip.onclick = (ev) => {
            if (ev.target.matches('[data-rm-time]')) return;
            dcSelectIndex(Number(chip.dataset.editTime));
          };
        });
        chipsEl.querySelectorAll('[data-rm-time]').forEach((rb) => {
          rb.onclick = (ev) => {
            ev.stopPropagation();
            const i = Number(rb.dataset.rmTime);
            dcTimes.splice(i, 1);
            if (dcTimes.length === 0) dcTimes = ['08:00'];
            dcSelectIndex(Math.min(i, dcTimes.length - 1));
          };
        });
      }
      updateWizardLiveSchedule();
    }

    function dcLoadTimes(list) {
      const clean = list.map((t) => t.trim()).filter(Boolean);
      dcTimes = clean.length ? clean : ['08:00'];
      dcSelectIndex(dcTimes.length - 1);
    }

    const dcHourUp = document.getElementById('dc-hour-up');
    const dcHourDown = document.getElementById('dc-hour-down');
    const dcMinUp = document.getElementById('dc-min-up');
    const dcMinDown = document.getElementById('dc-min-down');
    const dcAmBtn = document.getElementById('dc-am-btn');
    const dcPmBtn = document.getElementById('dc-pm-btn');
    const dcAddTimeBtn = document.getElementById('btn-dc-add-time');

    if (dcHourUp) dcHourUp.onclick = () => {
      const base = dcHour24 < 12 ? 0 : 12;
      dcHour24 = base + ((dcHour24 - base + 1) % 12);
      dcSyncUI();
    };
    if (dcHourDown) dcHourDown.onclick = () => {
      const base = dcHour24 < 12 ? 0 : 12;
      dcHour24 = base + ((dcHour24 - base + 11) % 12);
      dcSyncUI();
    };
    if (dcMinUp) dcMinUp.onclick = () => { dcMin = (dcMin + 1) % 60; dcSyncUI(); };
    if (dcMinDown) dcMinDown.onclick = () => { dcMin = (dcMin + 59) % 60; dcSyncUI(); };
    if (dcAmBtn) dcAmBtn.onclick = () => { if (dcHour24 >= 12) { dcHour24 -= 12; dcSyncUI(); } };
    if (dcPmBtn) dcPmBtn.onclick = () => { if (dcHour24 < 12) { dcHour24 += 12; dcSyncUI(); } };
    if (dcAddTimeBtn) dcAddTimeBtn.onclick = () => {
      const pat = document.getElementById('med-sched-pattern').value;
      if (pat !== 'multiple_daily' && pat !== 'weekdays') {
        API.showToast('Switch Schedule Pattern to "Multiple times per day" to add more times.', 'info');
        return;
      }
      const nextH = (dcHour24 + 4) % 24;
      dcTimes.push(dcFormat24(nextH, dcMin));
      dcSelectIndex(dcTimes.length - 1);
    };

    document.getElementById('med-sched-pattern').onchange = () => {
      const pat = document.getElementById('med-sched-pattern').value;
      if (pat === 'once_daily' || pat === 'interval_hours') {
        dcTimes = [dcTimes[0] || '08:00'];
        dcSelectIndex(0);
      } else if (pat === 'multiple_daily' && dcTimes.length < 2) {
        dcTimes = [dcTimes[0] || '08:00', '20:00'];
        dcSelectIndex(1);
      } else {
        dcSyncUI();
      }
    };
    const intSel = document.getElementById('med-interval-hours');
    if (intSel) intSel.onchange = updateWizardLiveSchedule;

    document.querySelectorAll('#med-weekday-pills .weekday-pill').forEach((btn) => {
      btn.onclick = () => {
        btn.classList.toggle('active');
        if (getSelectedWeekdays().length === 0) {
          btn.classList.add('active');
          API.showToast('Please keep at least one weekday selected.', 'info');
        }
        updateWizardLiveSchedule();
      };
    });

    document.querySelectorAll('.med-time-preset').forEach((b) => {
      b.onclick = () => {
        const list = b.dataset.times.split(',');
        const curPat = document.getElementById('med-sched-pattern').value;
        if (list.length > 1 && curPat !== 'weekdays') {
          document.getElementById('med-sched-pattern').value = 'multiple_daily';
        } else if (list.length === 1 && curPat !== 'weekdays' && curPat !== 'interval_hours') {
          document.getElementById('med-sched-pattern').value = 'once_daily';
        }
        dcLoadTimes(list);
      };
    });
    document.querySelectorAll('.med-time-rel').forEach((b) => {
      b.onclick = () => {
        const addMin = parseInt(b.dataset.addMin, 10) || 1;
        const d = new Date(Date.now() + addMin * 60000);
        dcHour24 = d.getHours();
        dcMin = d.getMinutes();
        dcSyncUI();
      };
    });
    dcSyncUI();
    document.querySelectorAll('.med-mode-card').forEach((card) => {
      card.onclick = () => {
        document.querySelectorAll('.med-mode-card').forEach((c) => {
          const active = c === card;
          c.classList.toggle('selected', active);
          c.querySelector('.choice-radio').innerHTML = active ? '&#10003;' : '';
        });
        document.getElementById('med-reminder-mode').value = card.dataset.remMode;
      };
    });
    const btnWizPrevSound = document.getElementById('btn-wiz-preview-sound');
    if (btnWizPrevSound) btnWizPrevSound.onclick = () => Notif.previewAlarmSound();

    document.getElementById('btn-wiz-prev').onclick = () => { if (wizStep > 1) { wizStep--; renderWizardStep(); } };
    document.getElementById('btn-wiz-next').onclick = () => {
      if (wizStep === 1) {
        if (!document.getElementById('med-name').value.trim()) {
          API.showToast('Please enter the medication name.', 'error');
          document.getElementById('med-name').focus();
          return;
        }
        if (!(parseFloat(document.getElementById('med-dosage').value) > 0)) {
          API.showToast('Prescribed dosage must be greater than zero.', 'error');
          return;
        }
      }
      if (wizStep < 4) { wizStep++; renderWizardStep(); }
    };

    let savingMed = false;
    document.getElementById('form-medication').onsubmit = async (e) => {
      e.preventDefault();
      if (savingMed) return;
      savingMed = true;
      const saveBtn = document.getElementById('btn-wiz-save');
      saveBtn.disabled = true;
      saveBtn.textContent = 'Saving...';

      const id = document.getElementById('med-id').value;
      const payload = {
        patient_id: parseInt(document.getElementById('med-patient-id').value, 10),
        name: document.getElementById('med-name').value.trim(),
        generic_name: document.getElementById('med-generic').value.trim(),
        strength: document.getElementById('med-strength').value.trim(),
        form: document.getElementById('med-form').value,
        prescribed_dosage: parseFloat(document.getElementById('med-dosage').value) || 1,
        unit: document.getElementById('med-unit').value.trim() || 'tablet',
        route: document.getElementById('med-route').value.trim() || 'Oral',
        category: document.getElementById('med-category').value.trim(),
        prescribing_doctor: document.getElementById('med-doctor').value.trim(),
        instructions: document.getElementById('med-instructions').value.trim(),
        status: document.getElementById('med-status').value,
        reminder_mode: document.getElementById('med-reminder-mode').value
      };
      const initQty = document.getElementById('med-initial-qty').value;
      if (!id && initQty !== '') payload.initial_quantity = parseFloat(initQty);

      try {
        let savedMed;
        if (id) {
          const r = await API.put('/medications/' + id, payload);
          savedMed = r.data;
        } else {
          const r = await API.post('/medications', payload);
          savedMed = r.data;
          // Create schedule automatically if configured in Step 2
          const schedPat = document.getElementById('med-sched-pattern').value;
          if (savedMed && savedMed.id && schedPat !== 'none') {
            let times = schedPat === 'prn' ? [] : document.getElementById('med-sched-times').value.split(',').map((t) => t.trim()).filter(Boolean);
            if (schedPat === 'once_daily' && times.length > 1) times = [times[0]];
            const schedBody = {
              medication_id: savedMed.id,
              repeat_pattern: schedPat,
              scheduled_times: times,
              start_date: document.getElementById('med-sched-start').value || new Date().toISOString().slice(0, 10),
              reminder_enabled: true
            };
            if (schedPat === 'weekdays') {
              const wk = getSelectedWeekdays();
              schedBody.selected_weekdays = wk.length ? wk : [1, 2, 3, 4, 5];
            }
            if (schedPat === 'interval_hours') {
              schedBody.interval_hours = parseInt(document.getElementById('med-interval-hours').value, 10) || 8;
            }
            await API.post('/schedules', schedBody);
          }
        }
        API.showToast(id ? 'Medication updated.' : 'Medication added successfully. Your reminder schedule is ready.', 'success');
      } catch (err) {
        if (err.isOffline && !id) {
          const schedPat = document.getElementById('med-sched-pattern').value;
          let times = schedPat === 'prn' ? [] : document.getElementById('med-sched-times').value.split(',').map((t) => t.trim()).filter(Boolean);
          if (schedPat === 'once_daily' && times.length > 1) times = [times[0]];
          const offlinePayload = Object.assign({}, payload, {
            schedule_time: times.join(','),
            repeat_pattern: schedPat,
            selected_weekdays: schedPat === 'weekdays' ? getSelectedWeekdays() : null,
            interval_hours: schedPat === 'interval_hours' ? (parseInt(document.getElementById('med-interval-hours').value, 10) || 8) : null
          });
          await DB.enqueueSync('medication', 'create', offlinePayload);
          const existingMeds = await DB.getAll('medications');
          existingMeds.unshift(Object.assign({ id: 'offline-' + Date.now(), patient_name: 'Offline' }, offlinePayload));
          await DB.replaceAll('medications', existingMeds);
          API.showToast('Medication saved offline. Will sync automatically.', 'default');
        } else {
          API.showToast(err.message, 'error');
          savingMed = false;
          saveBtn.disabled = false;
          saveBtn.textContent = 'Save Medication';
          return;
        }
      }
      savingMed = false;
      saveBtn.disabled = false;
      saveBtn.textContent = 'Save Medication';
      closeAllModals();
      loadMedsTable();
      refreshNotificationBell();
    };

    await loadMedsTable();
  }

  async function loadMedsTable() {
    const q = new URLSearchParams();
    if (state.patientId) q.set('patient_id', state.patientId);
    const st = document.getElementById('med-status-filter').value;
    if (st) q.set('status', st);
    const rm = document.getElementById('med-mode-filter') ? document.getElementById('med-mode-filter').value : '';
    if (rm) q.set('reminder_mode', rm);
    const search = document.getElementById('med-search').value.trim();
    if (search) q.set('search', search);

    let meds = [];
    try {
      // Flush any pending offline deletes/creates BEFORE pulling fresh medications from server
      if (navigator.onLine && API.syncPendingOperations) {
        await API.syncPendingOperations();
      }
      const res = await API.get('/medications?' + q.toString());
      meds = res.data || [];
      // Never resurrect a medication still queued for offline deletion
      const pendingOps = (await DB.getAll('syncQueue')) || [];
      const pendingDelNames = new Set(
        pendingOps
          .filter((op) => op.entity === 'medication' && op.action === 'delete')
          .map((op) => String((op.payload && (op.payload.medication_name || op.payload.name)) || '').trim().toLowerCase())
          .filter(Boolean)
      );
      if (pendingDelNames.size > 0) {
        meds = meds.filter((m) => !pendingDelNames.has(String(m.name || '').trim().toLowerCase()));
      }
      await DB.replaceAll('medications', meds);
    } catch {
      meds = await DB.getAll('medications');
    }
    state.medications = meds;

    const tbody = document.getElementById('medications-tbody');
    if (meds.length === 0) {
      tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:28px;color:var(--mk-text-secondary);">No medications found.</td></tr>';
      return;
    }
    tbody.innerHTML = meds.map((m) => `
      <tr>
        <td>
          <strong>${esc(m.name)}</strong> ${m.strength ? `<span style="color:var(--mk-text-secondary);">${esc(m.strength)}</span>` : ''}
          <div style="font-size:12px;color:var(--mk-text-secondary);">
            ${esc(m.generic_name || m.form)} ·
            <span class="badge ${m.reminder_mode === 'persistent_alarm' ? 'badge-amber' : 'badge-slate'}" style="font-size:10.5px;padding:2px 7px;">
              ${m.reminder_mode === 'persistent_alarm' ? 'Persistent Alarm' : 'Normal Reminder'}
            </span>
          </div>
        </td>
        <td>${esc(m.patient_name)}</td>
        <td>${esc(m.prescribed_dosage)} ${esc(m.unit)} · ${esc(m.route)}</td>
        <td>${m.available_quantity != null ? `${esc(m.available_quantity)} ${esc(m.inventory_unit || m.unit)}` : '<span style="color:var(--mk-text-muted);">—</span>'}</td>
        <td>${statusBadge(m.status)}</td>
        <td>
          <button class="btn btn-soft btn-sm" data-edit-med='${esc(JSON.stringify(m))}'>Edit</button>
          <button class="btn btn-danger btn-sm" data-del-med="${m.id}">Delete</button>
        </td>
      </tr>`).join('');

    tbody.querySelectorAll('[data-edit-med]').forEach((b) => {
      b.onclick = () => openMedModal(JSON.parse(b.dataset.editMed));
    });
    tbody.querySelectorAll('[data-del-med]').forEach((b) => {
      b.onclick = async () => {
        if (!confirm('Delete this medication and its schedules?')) return;
        const medId = b.dataset.delMed;
        const targetMed = state.medications.find((m) => String(m.id) === String(medId));
        try {
          await API.del('/medications/' + medId);
          API.showToast('Medication deleted.', 'success');
        } catch {
          // Offline fallback: remove locally & queue delete sync op so it stays deleted when back online
          const remaining = (await DB.getAll('medications')).filter((m) => String(m.id) !== String(medId));
          await DB.replaceAll('medications', remaining);
          await DB.enqueueSync('medication', 'delete', {
            medication_id: Number(medId) || medId,
            medication_name: targetMed ? targetMed.name : ''
          });
          if (API.updateSyncBadge) API.updateSyncBadge();
          API.showToast('Deleted offline — will sync when internet returns.', 'info');
        }
        loadMedsTable();
      };
    });
  }

  function openMedModal(m) {
    const patSel = document.getElementById('med-patient-id');
    patSel.innerHTML = state.patients.map((p) => `<option value="${p.id}">${esc(p.full_name)}</option>`).join('');
    document.getElementById('med-modal-title').textContent = m ? 'Edit Medication' : 'Add Medication';
    document.getElementById('med-id').value = m ? m.id : '';
    if (m) patSel.value = m.patient_id;
    document.getElementById('med-name').value = m ? m.name : '';
    document.getElementById('med-generic').value = m ? (m.generic_name || '') : '';
    document.getElementById('med-strength').value = m ? (m.strength || '') : '';
    document.getElementById('med-form').value = m ? (m.form || 'Tablet') : 'Tablet';
    document.getElementById('med-dosage').value = m ? m.prescribed_dosage : '1';
    document.getElementById('med-unit').value = m ? m.unit : 'tablet';
    document.getElementById('med-route').value = m ? (m.route || 'Oral') : 'Oral';
    document.getElementById('med-category').value = m ? (m.category || '') : '';
    document.getElementById('med-doctor').value = m ? (m.prescribing_doctor || '') : '';
    document.getElementById('med-instructions').value = m ? (m.instructions || '') : '';
    document.getElementById('med-status').value = m ? m.status : 'active';
    const remMode = (m && m.reminder_mode) ? m.reminder_mode : 'normal';
    document.getElementById('med-reminder-mode').value = remMode;
    document.querySelectorAll('.med-mode-card').forEach((c) => {
      const active = c.dataset.remMode === remMode;
      c.classList.toggle('selected', active);
      c.querySelector('.choice-radio').innerHTML = active ? '&#10003;' : '';
    });
    document.getElementById('med-sched-start').value = new Date().toISOString().slice(0, 10);
    document.getElementById('med-sched-pattern').value = m ? 'none' : 'once_daily';
    document.getElementById('med-sched-times').value = '08:00';
    document.getElementById('med-initial-qty').value = '';
    updateWizardLiveSchedule();
    wizStep = 1;
    renderWizardStep();
    openModal('modal-medication');
  }

  // ==================== SCHEDULES ====================
  async function initSchedules() {
    document.getElementById('btn-test-reminder').onclick = async () => {
      try {
        const res = await API.post('/notifications/test', { platform: 'web' });
        await Notif.showLocalReminder('MediKin Test Reminder', 'Factory Method + Adapter dispatched this local reminder.');
        API.showToast(res.message || 'Test reminder sent.', 'success');
      } catch (err) {
        API.showToast(err.message, 'error');
      }
    };

    const patSel = document.getElementById('sched-pattern');
    patSel.onchange = () => {
      const v = patSel.value;
      document.getElementById('sched-times-wrap').style.display = v === 'prn' ? 'none' : 'block';
      document.getElementById('sched-interval-wrap').style.display = v === 'interval_hours' ? 'block' : 'none';
      document.getElementById('sched-weekdays-wrap').style.display = v === 'weekdays' ? 'block' : 'none';
    };

    document.getElementById('btn-open-schedule-modal').onclick = async () => {
      const mRes = await API.get('/medications?status=active');
      const medSel = document.getElementById('sched-med-id');
      medSel.innerHTML = (mRes.data || []).map((m) => `<option value="${m.id}">${esc(m.name)} (${esc(m.patient_name)})</option>`).join('');
      document.getElementById('sched-start-date').value = new Date().toISOString().slice(0, 10);
      openModal('modal-schedule');
    };

    document.getElementById('form-schedule').onsubmit = async (e) => {
      e.preventDefault();
      const pattern = document.getElementById('sched-pattern').value;
      const times = pattern === 'prn' ? [] : document.getElementById('sched-times').value.split(',').map((t) => t.trim()).filter(Boolean);
      const weekdays = Array.from(document.querySelectorAll('.sched-wd:checked')).map((c) => parseInt(c.value, 10));
      try {
        const res = await API.post('/schedules', {
          medication_id: parseInt(document.getElementById('sched-med-id').value, 10),
          repeat_pattern: pattern,
          scheduled_times: times,
          selected_weekdays: pattern === 'weekdays' ? weekdays : null,
          interval_hours: pattern === 'interval_hours' ? parseInt(document.getElementById('sched-interval').value, 10) : null,
          start_date: document.getElementById('sched-start-date').value,
          grace_period_minutes: parseInt(document.getElementById('sched-grace').value, 10) || 60,
          reminder_enabled: document.getElementById('sched-reminder').checked,
          instructions: document.getElementById('sched-instructions').value.trim()
        });
        API.showToast(`Schedule created (${res.data.occurrences_created || 0} doses generated).`, 'success');
        closeAllModals();
        initSchedules();
      } catch (err) {
        API.showToast(err.message, 'error');
      }
    };

    let list = [];
    try {
      const res = await API.get('/schedules' + patientQueryParam('?'));
      list = res.data || [];
      await DB.replaceAll('schedules', list);
    } catch {
      list = await DB.getAll('schedules');
    }

    const wrap = document.getElementById('schedules-list');
    if (list.length === 0) {
      wrap.innerHTML = '<div class="card empty-state" style="grid-column:1/-1;"><h3>No schedules configured</h3><p>Create a daily, interval, weekday, or PRN schedule for your medications.</p></div>';
      return;
    }
    wrap.innerHTML = list.map((s) => `
      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:8px;">
          <div>
            <div style="font-weight:800;font-size:16px;">${esc(s.medication_name)}</div>
            <div style="font-size:13px;color:var(--mk-text-secondary);">${esc(s.patient_name)} · ${esc(s.prescribed_dosage)} ${esc(s.unit)}</div>
          </div>
          <span class="badge badge-teal">${esc(s.repeat_pattern.replace('_', ' '))}</span>
        </div>
        <div style="font-size:13px;color:var(--mk-text-secondary);margin-bottom:12px;">
          <div><strong>Times:</strong> ${(s.scheduled_times || []).length ? s.scheduled_times.map(formatTime).join(', ') : 'As needed (PRN)'}</div>
          <div><strong>Starts:</strong> ${esc(s.start_date)} · <strong>Reminders:</strong> ${s.reminder_enabled == 1 ? 'On' : 'Off'}</div>
        </div>
        <button class="btn btn-danger btn-sm" data-del-sched="${s.id}">Delete schedule</button>
      </div>`).join('');

    wrap.querySelectorAll('[data-del-sched]').forEach((b) => {
      b.onclick = async () => {
        if (!confirm('Delete this schedule?')) return;
        await API.del('/schedules/' + b.dataset.delSched);
        API.showToast('Schedule deleted.', 'success');
        initSchedules();
      };
    });
  }

  // ==================== CALENDAR ====================
  async function initCalendar() {
    document.querySelectorAll('.cal-view-btn').forEach((btn) => {
      btn.onclick = () => {
        state.calView = btn.dataset.view;
        document.querySelectorAll('.cal-view-btn').forEach((b) => {
          b.className = 'btn btn-sm cal-view-btn ' + (b.dataset.view === state.calView ? 'btn-soft' : 'btn-secondary');
        });
        renderCalendar();
      };
    });
    document.getElementById('cal-prev').onclick = () => shiftCal(-1);
    document.getElementById('cal-next').onclick = () => shiftCal(1);
    document.getElementById('cal-today').onclick = () => {
      state.calDate = new Date().toISOString().slice(0, 10);
      state.calSelectedDate = state.calDate;
      renderCalendar();
    };
    renderCalendar();
  }

  function shiftCal(dir) {
    const d = new Date(state.calDate + 'T12:00:00');
    if (state.calView === 'month') d.setMonth(d.getMonth() + dir);
    else if (state.calView === 'week') d.setDate(d.getDate() + (7 * dir));
    else d.setDate(d.getDate() + dir);
    state.calDate = d.toISOString().slice(0, 10);
    state.calSelectedDate = state.calDate;
    renderCalendar();
  }

  async function renderCalendar() {
    const q = `?view=${state.calView}&date=${state.calDate}${patientQueryParam('&')}`;
    let payload = { day_summary: {}, occurrences: [] };
    try {
      const res = await API.get('/calendar' + q);
      payload = res.data || payload;
    } catch {
      payload.occurrences = await DB.getAll('occurrences');
    }

    const ref = new Date(state.calDate + 'T12:00:00');
    document.getElementById('cal-month-title').textContent = ref.toLocaleDateString(undefined, { month: 'long', year: 'numeric' });

    const gridWrap = document.getElementById('calendar-grid-container');
    const year = ref.getFullYear(), month = ref.getMonth();
    const firstDow = new Date(year, month, 1).getDay();
    const daysInMonth = new Date(year, month + 1, 0).getDate();
    const todayIso = new Date().toISOString().slice(0, 10);

    let html = '<div class="cal-grid">' + ['SU','MO','TU','WE','TH','FR','SA'].map((w) => `<div class="cal-weekday">${w}</div>`).join('');
    for (let i = 0; i < firstDow; i++) html += '<div></div>';
    for (let day = 1; day <= daysInMonth; day++) {
      const iso = `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
      const info = payload.day_summary[iso];
      const cls = ['cal-day'];
      if (iso === state.calSelectedDate) cls.push('selected');
      if (iso === todayIso) cls.push('today');
      html += `<button type="button" class="${cls.join(' ')}" data-cal-day="${iso}">
        <span>${day}</span>
        ${info ? `<span class="cal-dot ${info.state}"></span>` : '<span style="height:6px;"></span>'}
      </button>`;
    }
    html += '</div>';
    gridWrap.innerHTML = html;

    gridWrap.querySelectorAll('[data-cal-day]').forEach((b) => {
      b.onclick = () => {
        state.calSelectedDate = b.dataset.calDay;
        gridWrap.querySelectorAll('.cal-day').forEach((x) => x.classList.remove('selected'));
        b.classList.add('selected');
        renderSelectedDayDoses(payload.occurrences);
      };
    });

    renderSelectedDayDoses(payload.occurrences);
  }

  function renderSelectedDayDoses(allOccurrences) {
    document.getElementById('cal-selected-day-title').textContent = state.calSelectedDate;
    const dayItems = (allOccurrences || []).filter((o) => o.scheduled_date === state.calSelectedDate);
    const el = document.getElementById('cal-day-doses');
    if (dayItems.length === 0) {
      el.innerHTML = `<div class="empty-state" style="padding:28px 12px;">
        <h3>No doses</h3><p>Nothing is scheduled on this day.</p>
      </div>`;
      return;
    }
    el.innerHTML = dayItems.map((d) => `
      <div style="padding:12px 0;border-bottom:1px solid var(--mk-border);display:flex;justify-content:space-between;align-items:center;gap:10px;">
        <div>
          <div style="font-weight:700;">${esc(d.medication_name)}</div>
          <div style="font-size:12px;color:var(--mk-text-secondary);">${esc(formatTime(d.scheduled_time))} · ${esc(d.patient_name)}</div>
        </div>
        ${statusBadge(d.status)}
      </div>`).join('');
  }

  // ==================== HISTORY ====================
  async function initHistory() {
    document.getElementById('btn-filter-history').onclick = loadHistoryTable;
    document.getElementById('form-correct-activity').onsubmit = async (e) => {
      e.preventDefault();
      const id = document.getElementById('corr-act-id').value;
      try {
        await API.put('/activities/' + id, {
          status: document.getElementById('corr-status').value,
          correction_reason: document.getElementById('corr-reason').value.trim()
        });
        API.showToast('Activity corrected and logged in audit trail.', 'success');
        closeAllModals();
        loadHistoryTable();
      } catch (err) {
        API.showToast(err.message, 'error');
      }
    };
    await loadHistoryTable();
  }

  async function loadHistoryTable() {
    const q = new URLSearchParams();
    if (state.patientId) q.set('patient_id', state.patientId);
    const s = document.getElementById('hist-search').value.trim(); if (s) q.set('search', s);
    const st = document.getElementById('hist-status').value; if (st) q.set('status', st);
    const f = document.getElementById('hist-from').value; if (f) q.set('from', f);
    const t = document.getElementById('hist-to').value; if (t) q.set('to', t);

    let rows = [];
    try {
      const res = await API.get('/history?' + q.toString());
      rows = res.data || [];
      await DB.replaceAll('activities', rows);
    } catch {
      rows = await DB.getAll('activities');
    }

    const tbody = document.getElementById('history-tbody');
    if (rows.length === 0) {
      tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:28px;color:var(--mk-text-secondary);">No medication history records found.</td></tr>';
      return;
    }
    tbody.innerHTML = rows.map((a) => `
      <tr>
        <td>${esc(a.actual_at)}</td>
        <td>${esc(a.patient_name)}</td>
        <td><strong>${esc(a.medication_name)}</strong> ${esc(a.strength || '')}</td>
        <td>${statusBadge(a.status)} ${a.corrections_count > 0 ? '<span style="font-size:11px;color:var(--mk-text-muted);">(edited)</span>' : ''}</td>
        <td>${esc(a.recorded_by)}</td>
        <td style="max-width:220px;">${esc(a.notes || '—')}</td>
        <td><button class="btn btn-soft btn-sm" data-correct='${esc(JSON.stringify(a))}'>Correct</button></td>
      </tr>`).join('');

    tbody.querySelectorAll('[data-correct]').forEach((b) => {
      b.onclick = () => {
        const act = JSON.parse(b.dataset.correct);
        document.getElementById('corr-act-id').value = act.id;
        document.getElementById('corr-status').value = act.status;
        document.getElementById('corr-reason').value = '';
        openModal('modal-correct-activity');
      };
    });
  }

  // ==================== CAREGIVERS ====================
  async function initCaregivers() {
    let list = [];
    try {
      const res = await API.get('/caregivers');
      list = res.data || [];
      await DB.replaceAll('caregivers', list);
    } catch {
      list = await DB.getAll('caregivers');
    }
    const grid = document.getElementById('caregivers-grid');
    if (list.length === 0) {
      grid.innerHTML = '<div class="card empty-state" style="grid-column:1/-1;"><h3>No caregivers added</h3><p>Add family members or caregivers who help administer medications.</p></div>';
    } else {
      grid.innerHTML = list.map((c) => `
        <div class="card">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
            <strong style="font-size:16px;">${esc(c.full_name)}</strong>
            ${statusBadge(c.status)}
          </div>
          <div style="font-size:13px;color:var(--mk-text-secondary);margin-bottom:14px;">
            <div><strong>Relationship:</strong> ${esc(c.relationship)}</div>
            <div><strong>Contact:</strong> ${esc(c.contact_info || '—')}</div>
            <div><strong>Assigned:</strong> ${esc(c.assigned_patient_names || 'None')}</div>
          </div>
          <div style="display:flex;gap:8px;">
            <button class="btn btn-soft btn-sm" data-edit-cg='${esc(JSON.stringify(c))}'>Edit</button>
            <button class="btn btn-danger btn-sm" data-del-cg="${c.id}">Delete</button>
          </div>
        </div>`).join('');

      grid.querySelectorAll('[data-edit-cg]').forEach((b) => {
        b.onclick = () => openCaregiverModal(JSON.parse(b.dataset.editCg));
      });
      grid.querySelectorAll('[data-del-cg]').forEach((b) => {
        b.onclick = async () => {
          if (!confirm('Delete this caregiver?')) return;
          await API.del('/caregivers/' + b.dataset.delCg);
          API.showToast('Caregiver deleted.', 'success');
          initCaregivers();
        };
      });
    }

    document.getElementById('btn-open-caregiver-modal').onclick = () => openCaregiverModal(null);
    document.getElementById('form-caregiver').onsubmit = async (e) => {
      e.preventDefault();
      const id = document.getElementById('cg-id').value;
      const assigned = Array.from(document.querySelectorAll('.cg-pat-cb:checked')).map((c) => parseInt(c.value, 10));
      const payload = {
        full_name: document.getElementById('cg-name').value.trim(),
        relationship: document.getElementById('cg-relationship').value.trim() || 'Family',
        status: document.getElementById('cg-status').value,
        contact_info: document.getElementById('cg-contact').value.trim(),
        notes: document.getElementById('cg-notes').value.trim(),
        assigned_patient_ids: assigned
      };
      try {
        if (id) await API.put('/caregivers/' + id, payload);
        else await API.post('/caregivers', payload);
        API.showToast('Caregiver saved.', 'success');
        closeAllModals();
        initCaregivers();
      } catch (err) {
        API.showToast(err.message, 'error');
      }
    };
  }

  function openCaregiverModal(c) {
    document.getElementById('cg-modal-title').textContent = c ? 'Edit Caregiver' : 'Add Caregiver';
    document.getElementById('cg-id').value = c ? c.id : '';
    document.getElementById('cg-name').value = c ? c.full_name : '';
    document.getElementById('cg-relationship').value = c ? c.relationship : 'Family';
    document.getElementById('cg-status').value = c ? c.status : 'active';
    document.getElementById('cg-contact').value = c ? (c.contact_info || '') : '';
    document.getElementById('cg-notes').value = c ? (c.notes || '') : '';
    const assignedIds = (c && c.assigned_patient_ids) || [];
    document.getElementById('cg-patients-checkboxes').innerHTML = state.patients.map((p) =>
      `<label style="display:inline-flex;align-items:center;gap:6px;font-size:13px;">
         <input type="checkbox" class="cg-pat-cb" value="${p.id}" ${assignedIds.includes(Number(p.id)) ? 'checked' : ''}> ${esc(p.full_name)}
       </label>`
    ).join('');
    openModal('modal-caregiver');
  }

  // ==================== INVENTORY ====================
  async function initInventory() {
    document.getElementById('btn-open-inv-modal').onclick = async () => {
      const mRes = await API.get('/medications');
      document.getElementById('inv-med-id').innerHTML = (mRes.data || []).map((m) => `<option value="${m.id}">${esc(m.name)} (${esc(m.patient_name)})</option>`).join('');
      openModal('modal-inventory');
    };
    document.getElementById('form-inventory').onsubmit = async (e) => {
      e.preventDefault();
      try {
        await API.post('/inventory', {
          medication_id: parseInt(document.getElementById('inv-med-id').value, 10),
          available_quantity: parseFloat(document.getElementById('inv-qty').value),
          low_stock_threshold: parseFloat(document.getElementById('inv-threshold').value),
          unit: document.getElementById('inv-unit').value.trim() || 'tablet',
          refill_source: document.getElementById('inv-source').value.trim(),
          next_refill_date: document.getElementById('inv-refill-date').value || null
        });
        API.showToast('Inventory saved.', 'success');
        closeAllModals();
        initInventory();
      } catch (err) {
        API.showToast(err.message, 'error');
      }
    };

    let data = { items: [], transactions: [] };
    try {
      const res = await API.get('/inventory' + patientQueryParam('?'));
      data = res.data || data;
      await DB.replaceAll('inventory', data.items);
    } catch {
      data.items = await DB.getAll('inventory');
    }

    const tbody = document.getElementById('inventory-tbody');
    tbody.innerHTML = data.items.length === 0
      ? '<tr><td colspan="7" style="text-align:center;padding:24px;color:var(--mk-text-secondary);">No inventory tracked yet.</td></tr>'
      : data.items.map((i) => `
        <tr>
          <td><strong>${esc(i.medication_name)}</strong> ${esc(i.strength || '')}</td>
          <td>${esc(i.patient_name)}</td>
          <td><span class="badge ${i.is_low_stock ? 'badge-red' : 'badge-green'}">${esc(i.available_quantity)} ${esc(i.unit)}</span></td>
          <td>${esc(i.low_stock_threshold)} ${esc(i.unit)}</td>
          <td>${i.estimated_days_remaining != null ? `~${i.estimated_days_remaining} days` : '—'}</td>
          <td>${esc(i.refill_source || '—')}</td>
          <td>
            <button class="btn btn-soft btn-sm" data-refill="${i.id}">+ Refill 30</button>
          </td>
        </tr>`).join('');

    tbody.querySelectorAll('[data-refill]').forEach((b) => {
      b.onclick = async () => {
        const qtyStr = prompt('Enter refill quantity to add:', '30');
        const qty = parseFloat(qtyStr);
        if (!qty || qty <= 0) return;
        await API.put('/inventory/' + b.dataset.refill, { quantity_delta: qty, transaction_type: 'refill', notes: 'Manual refill' });
        API.showToast(`Added ${qty} to stock.`, 'success');
        initInventory();
      };
    });

    const txBody = document.getElementById('inv-tx-tbody');
    txBody.innerHTML = (data.transactions || []).slice(0, 20).map((t) => `
      <tr>
        <td>${esc(t.created_at)}</td>
        <td>${esc(t.medication_name)}</td>
        <td>${esc(t.transaction_type)}</td>
        <td style="font-weight:700;color:${Number(t.quantity_delta) < 0 ? 'var(--mk-red)' : 'var(--mk-green)'};">${Number(t.quantity_delta) > 0 ? '+' : ''}${esc(t.quantity_delta)}</td>
        <td>${esc(t.balance_after)}</td>
        <td>${esc(t.notes || '—')}</td>
      </tr>`).join('') || '<tr><td colspan="6" style="text-align:center;color:var(--mk-text-secondary);">No transactions yet.</td></tr>';
  }

  // ==================== REPORTS ====================
  async function initReports() {
    const periodEl = document.getElementById('report-period');
    periodEl.onchange = loadReports;
    document.getElementById('btn-export-csv').onclick = () => {
      window.location.href = `${window.MEDIKIN.apiBase}/reports?period=${periodEl.value}&format=csv${patientQueryParam('&')}`;
    };
    await loadReports();
  }

  async function loadReports() {
    const period = document.getElementById('report-period').value;
    try {
      const res = await API.get(`/reports?period=${period}${patientQueryParam('&')}`);
      const r = res.data;
      document.getElementById('rep-adherence').textContent = `${r.totals.adherence_percent}%`;
      document.getElementById('rep-scheduled').textContent = r.totals.scheduled;
      document.getElementById('rep-completed').textContent = `${r.totals.completed} taken/given`;
      document.getElementById('rep-skipped').textContent = r.totals.skipped;
      document.getElementById('rep-missed').textContent = r.totals.missed;

      const bars = document.getElementById('report-chart-bars');
      bars.innerHTML = (r.daily || []).length === 0
        ? '<p style="color:var(--mk-text-secondary);margin:auto;">No scheduled doses in this period.</p>'
        : r.daily.map((d) => `
          <div style="flex:1;display:flex;flex-direction:column;align-items:center;height:100%;justify-content:flex-end;gap:6px;">
            <div style="font-size:11px;font-weight:700;">${d.adherence_percent}%</div>
            <div style="width:100%;max-width:34px;height:${Math.max(8, d.adherence_percent)}%;background:var(--mk-teal);border-radius:8px 8px 4px 4px;"></div>
            <div style="font-size:10px;color:var(--mk-text-secondary);">${esc(d.date.slice(5))}</div>
          </div>`).join('');

      document.getElementById('report-by-patient').innerHTML = (r.by_patient || []).map((p) => `
        <div style="margin-bottom:12px;">
          <div style="display:flex;justify-content:space-between;font-size:13px;font-weight:600;margin-bottom:4px;">
            <span>${esc(p.patient_name)}</span><span>${p.adherence_percent}%</span>
          </div>
          <div style="height:8px;background:var(--mk-surface-muted);border-radius:999px;overflow:hidden;">
            <div style="height:100%;width:${p.adherence_percent}%;background:var(--mk-teal);"></div>
          </div>
        </div>`).join('') || '<p style="color:var(--mk-text-secondary);">No patient data in this period.</p>';

      document.getElementById('report-med-tbody').innerHTML = (r.by_medication || []).map((m) => `
        <tr>
          <td>${esc(m.patient_name)}</td><td><strong>${esc(m.medication_name)}</strong></td>
          <td>${m.scheduled}</td><td>${m.completed}</td><td>${m.skipped}</td><td>${m.missed}</td>
          <td><span class="badge badge-teal">${m.adherence_percent}%</span></td>
        </tr>`).join('') || '<tr><td colspan="7" style="text-align:center;color:var(--mk-text-secondary);">No medication breakdown available.</td></tr>';
    } catch (err) {
      API.showToast(err.message, 'error');
    }
  }

  // ==================== SETTINGS ====================
  async function initSettings() {
    document.getElementById('set-app-lock').onchange = (e) => {
      document.getElementById('set-pin-wrap').style.display = e.target.checked ? 'block' : 'none';
    };
    document.getElementById('btn-request-notif-perm').onclick = () => Notif.requestPermission();
    const btnPreviewSound = document.getElementById('btn-preview-alarm-sound');
    if (btnPreviewSound) btnPreviewSound.onclick = () => Notif.previewAlarmSound();
    document.getElementById('btn-reset-cookies').onclick = async () => {
      await API.put('/settings', { reset_cookies: true, theme: 'light', language: 'en', time_format: '12h', density: 'comfortable' });
      API.showToast('Preference cookies reset.', 'success');
      window.location.reload();
    };
    document.getElementById('form-settings').onsubmit = async (e) => {
      e.preventDefault();
      const prevMode = (window.MEDIKIN.user && window.MEDIKIN.user.tracking_mode) || 'both';
      const newMode = document.getElementById('set-tracking-mode') ? document.getElementById('set-tracking-mode').value : prevMode;
      const payload = {
        tracking_mode: newMode,
        theme: document.getElementById('set-theme').value,
        language: document.getElementById('set-lang').value,
        time_format: document.getElementById('set-time-fmt').value,
        density: document.getElementById('set-density').value,
        notifications_enabled: document.getElementById('set-notif-enabled').checked,
        notification_sound: document.getElementById('set-notif-sound').checked,
        default_reminder_mode: document.getElementById('set-default-rem-mode') ? document.getElementById('set-default-rem-mode').value : 'normal',
        snooze_minutes: document.getElementById('set-snooze') ? parseInt(document.getElementById('set-snooze').value, 10) : 5,
        alarm_vibration: document.getElementById('set-alarm-vibration') ? document.getElementById('set-alarm-vibration').checked : true,
        lockscreen_privacy: document.getElementById('set-lockscreen-privacy') ? document.getElementById('set-lockscreen-privacy').checked : false,
        app_lock_enabled: document.getElementById('set-app-lock').checked,
        app_lock_pin: document.getElementById('set-pin').value.trim() || undefined
      };
      try {
        await API.put('/settings', payload);
        applyThemeUI(payload.theme);
        document.documentElement.setAttribute('data-density', payload.density);
        API.showToast('Preferences & PHP Cookies updated.', 'success');
        if (newMode !== prevMode) {
          setTimeout(() => window.location.reload(), 450);
        }
      } catch (err) {
        API.showToast(err.message, 'error');
      }
    };

    document.getElementById('btn-export-backup').onclick = async () => {
      const res = await API.get('/backup');
      const blob = new Blob([JSON.stringify(res.data, null, 2)], { type: 'application/json' });
      const a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = `medikin-backup-${new Date().toISOString().slice(0, 10)}.json`;
      a.click();
      API.showToast('Backup downloaded.', 'success');
    };

    document.getElementById('input-restore-backup').onchange = async (e) => {
      const file = e.target.files[0];
      if (!file) return;
      try {
        const parsed = JSON.parse(await file.text());
        const res = await API.post('/restore', parsed);
        API.showToast(`Restored ${res.data.patients_restored} patient(s) and ${res.data.medications_restored} medication(s).`, 'success');
      } catch (err) {
        API.showToast('Restore failed: ' + err.message, 'error');
      }
    };
  }

  function initCurrentPage() {
    switch (page) {
      case 'dashboard':   return initDashboard();
      case 'patients':    return initPatients();
      case 'medications': return initMedications();
      case 'schedules':   return initSchedules();
      case 'calendar':    return initCalendar();
      case 'history':     return initHistory();
      case 'caregivers':  return initCaregivers();
      case 'inventory':   return initInventory();
      case 'reports':     return initReports();
      case 'settings':    return initSettings();
    }
  }

  // ==================== SYSTEM ANNOUNCEMENTS & MAINTENANCE BANNER ====================
  async function loadActiveAnnouncements() {
    const host = document.getElementById('system-announcements-banner');
    if (!host) return;
    let payload = null;
    try {
      const res = await API.get('/announcements/active');
      if (res && res.data) {
        payload = res.data;
        try { localStorage.setItem('medikin_cached_announcements', JSON.stringify(payload)); } catch {}
      }
    } catch {
      try {
        const cached = localStorage.getItem('medikin_cached_announcements');
        if (cached) payload = JSON.parse(cached);
      } catch {}
    }
    if (!payload) return;

    let dismissed = [];
    try { dismissed = JSON.parse(localStorage.getItem('medikin_dismissed_ann') || '[]'); } catch { dismissed = []; }

    const blocks = [];
    if (payload.maintenance_mode) {
      const msg = payload.maintenance_message || 'Scheduled maintenance is currently in progress. Offline tracking remains available.';
      blocks.push(`
        <div class="announcement-banner announcement-maintenance" role="alert">
          <div class="announcement-body">
            <div class="announcement-badge">MAINTENANCE NOTICE</div>
            <div class="announcement-text">${esc(msg)}</div>
          </div>
        </div>`);
    }

    const list = Array.isArray(payload.announcements) ? payload.announcements : [];
    for (const a of list) {
      if (dismissed.includes(Number(a.id))) continue;
      const when = a.published_at || a.created_at || '';
      blocks.push(`
        <div class="announcement-banner" data-ann-id="${esc(a.id)}">
          <div class="announcement-body">
            <div class="announcement-head">
              <span class="announcement-badge">ANNOUNCEMENT</span>
              ${when ? `<span class="announcement-date">${esc(String(when).slice(0, 16))}</span>` : ''}
            </div>
            <div class="announcement-title">${esc(a.title)}</div>
            <div class="announcement-text">${esc(a.body)}</div>
          </div>
          <button type="button" class="announcement-dismiss" data-dismiss-ann="${esc(a.id)}" aria-label="Dismiss announcement">&times;</button>
        </div>`);
    }

    host.innerHTML = blocks.join('');
    host.querySelectorAll('[data-dismiss-ann]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const id = Number(btn.getAttribute('data-dismiss-ann'));
        if (!dismissed.includes(id)) dismissed.push(id);
        try { localStorage.setItem('medikin_dismissed_ann', JSON.stringify(dismissed)); } catch {}
        const card = btn.closest('.announcement-banner');
        if (card) card.remove();
      });
    });
  }

  // Bootstrap authenticated app
  (async function boot() {
    if (!page || page === 'login' || page === 'register') return;
    loadActiveAnnouncements();
    await loadGlobalPatients();
    await API.syncPendingOperations();
    initCurrentPage();
  })();
})();
