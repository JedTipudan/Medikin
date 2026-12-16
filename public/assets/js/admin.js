/**
 * MediKin Administrator Panel Interactive Controller
 * Connects all Admin Panel views to /api/v1/admin/* with strict CSRF & confirmation dialogs.
 */
(function () {
  const API = window.MediKinAPI;
  const page = document.body.dataset.adminPage || '';
  const state = { usersPage: 1, logsPage: 1 };

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;')
      .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function statusBadge(st) {
    const s = String(st || '').toLowerCase();
    const map = {
      success: 'badge-green', active: 'badge-green', published: 'badge-green', completed: 'badge-green', restored: 'badge-teal',
      warning: 'badge-amber', draft: 'badge-amber',
      failure: 'badge-red', disabled: 'badge-red', failed: 'badge-red', archived: 'badge-slate'
    };
    return `<span class="badge ${map[s] || 'badge-slate'}">${esc(s)}</span>`;
  }

  function openModal(id) { const el = document.getElementById(id); if (el) el.classList.add('open'); }
  function closeModals() { document.querySelectorAll('.modal-backdrop.open').forEach((m) => m.classList.remove('open')); }
  document.addEventListener('click', (e) => {
    if (e.target.matches('[data-close-modal]') || e.target.classList.contains('modal-backdrop')) closeModals();
  });

  // Mobile sidebar drawer
  const btnMenu = document.getElementById('btn-admin-menu');
  const sidebar = document.getElementById('admin-sidebar');
  if (btnMenu && sidebar) {
    btnMenu.onclick = () => sidebar.classList.toggle('open');
  }

  // Theme toggle
  const btnTheme = document.getElementById('btn-theme-toggle');
  if (btnTheme) {
    btnTheme.onclick = () => {
      const cur = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
      const next = cur === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      document.cookie = 'medikin_theme=' + encodeURIComponent(next) + '; path=/; max-age=' + (90 * 86400) + '; SameSite=Lax';
      const lbl = document.getElementById('theme-toggle-label');
      if (lbl) lbl.textContent = next === 'dark' ? 'Light' : 'Dark';
    };
  }

  // Logout
  async function adminLogout() {
    try { await API.post('/auth/logout', {}); } catch {}
    try { sessionStorage.clear(); } catch {}
    window.location.href = window.MEDIKIN.baseUrl + '/login';
  }
  const btnOut = document.getElementById('btn-admin-logout');
  if (btnOut) btnOut.onclick = adminLogout;
  const btnOutProf = document.getElementById('btn-admin-logout-profile');
  if (btnOutProf) btnOutProf.onclick = adminLogout;

  // ==================== ADMIN DASHBOARD ====================
  async function initDashboard() {
    try {
      const res = await API.get('/admin/dashboard');
      const d = res.data;
      const m = d.metrics;
      document.getElementById('adm-total-users').textContent = m.total_users;
      document.getElementById('adm-active-disabled').textContent = `${m.active_users} active · ${m.disabled_users} disabled`;
      document.getElementById('adm-total-profiles').textContent = m.total_profiles;
      document.getElementById('adm-total-meds').textContent = m.aggregate_medications;
      document.getElementById('adm-sec-warnings').textContent = m.security_warnings;
      document.getElementById('adm-total-logs').textContent = `${m.total_logs} total audit logs`;

      document.getElementById('adm-recent-users').innerHTML = (d.recent_registrations || []).map((u) => `
        <tr>
          <td><strong>${esc(u.full_name)}</strong><div style="font-size:12px;color:var(--mk-text-secondary);">${esc(u.email)}</div></td>
          <td><span class="badge badge-teal">${esc(u.role)}</span></td>
          <td>${statusBadge(u.is_active == 1 ? 'active' : 'disabled')}</td>
          <td>${esc(u.created_at)}</td>
        </tr>`).join('') || '<tr><td colspan="4">No users yet.</td></tr>';

      const h = d.system_health;
      document.getElementById('adm-health-box').innerHTML = `
        <div><strong>Database:</strong> <span class="badge badge-green">${esc(h.database)}</span></div>
        <div><strong>PHP Runtime:</strong> ${esc(h.php_version)}</div>
        <div><strong>Last Backup:</strong> ${h.last_backup ? `${esc(h.last_backup.filename)} (${esc(h.last_backup.created_at)})` : 'No backups created yet'}</div>`;

      document.getElementById('adm-recent-actions').innerHTML = (d.recent_admin_actions || []).map((l) => `
        <div style="padding:10px 0;border-bottom:1px solid var(--mk-border);display:flex;justify-content:space-between;gap:10px;">
          <div><strong>${esc(l.description)}</strong><div style="font-size:12px;color:var(--mk-text-secondary);">${esc(l.created_at)} · ${esc(l.actor_name)}</div></div>
          ${statusBadge(l.status)}
        </div>`).join('') || '<p style="color:var(--mk-text-secondary);">No admin actions recorded yet.</p>';

      document.getElementById('adm-recent-security').innerHTML = (d.recent_security || []).map((l) => `
        <div style="padding:10px 0;border-bottom:1px solid var(--mk-border);display:flex;justify-content:space-between;gap:10px;">
          <div><strong>${esc(l.description)}</strong><div style="font-size:12px;color:var(--mk-text-secondary);">${esc(l.created_at)} · IP ${esc(l.ip_address || '—')}</div></div>
          ${statusBadge(l.status)}
        </div>`).join('') || '<p style="color:var(--mk-text-secondary);">No security warnings recorded.</p>';
    } catch (err) {
      API.showToast(err.message, 'error');
    }
  }

  // ==================== USER MANAGEMENT ====================
  async function initUsers() {
    document.getElementById('btn-adm-user-filter').onclick = () => { state.usersPage = 1; loadUsers(); };
    await loadUsers();
  }

  async function loadUsers() {
    const q = new URLSearchParams({ page: state.usersPage, per_page: 12 });
    const s = document.getElementById('adm-user-search').value.trim(); if (s) q.set('search', s);
    const st = document.getElementById('adm-user-status').value; if (st) q.set('status', st);
    const r = document.getElementById('adm-user-role').value; if (r) q.set('role', r);

    const res = await API.get('/admin/users?' + q.toString());
    const items = res.data.items || [];
    const pg = res.data.pagination;

    const currentAdminId = window.MEDIKIN && window.MEDIKIN.user ? Number(window.MEDIKIN.user.id) : 0;
    const tbody = document.getElementById('adm-users-tbody');
    tbody.innerHTML = items.map((u) => `
      <tr>
        <td><strong>${esc(u.full_name)}</strong><div style="font-size:12px;color:var(--mk-text-secondary);">${esc(u.email)}</div></td>
        <td>
          <select class="form-select" style="padding:5px 8px;font-size:12px;width:auto;" data-role-user="${u.id}">
            <option value="user" ${u.role === 'user' ? 'selected' : ''}>user</option>
            <option value="caregiver" ${u.role === 'caregiver' ? 'selected' : ''}>caregiver</option>
            <option value="admin" ${u.role === 'admin' ? 'selected' : ''}>admin</option>
          </select>
        </td>
        <td>${statusBadge(u.is_active == 1 ? 'active' : 'disabled')}</td>
        <td>${esc(u.profile_count)}</td>
        <td>${esc(u.created_at)}</td>
        <td style="display:flex;gap:6px;flex-wrap:wrap;">
          <button class="btn btn-secondary btn-sm" data-view-user="${u.id}">View</button>
          <button class="btn btn-sm ${u.is_active == 1 ? 'btn-danger' : 'btn-soft'}" data-toggle-user="${u.id}" data-active="${u.is_active}">
            ${u.is_active == 1 ? 'Deactivate' : 'Activate'}
          </button>
          <button class="btn btn-secondary btn-sm" data-recover-user="${u.id}">Recovery</button>
          ${Number(u.id) !== currentAdminId ? `<button class="btn btn-danger btn-sm" data-delete-user="${u.id}" data-user-name="${esc(u.full_name)}">Delete</button>` : ''}
        </td>
      </tr>`).join('') || '<tr><td colspan="6" style="text-align:center;">No users matched.</td></tr>';

    tbody.querySelectorAll('[data-view-user]').forEach((b) => {
      b.onclick = async () => {
        const uRes = await API.get('/admin/users/' + b.dataset.viewUser);
        const u = uRes.data;
        document.getElementById('adm-user-detail-body').innerHTML = `
          <div style="display:flex;flex-direction:column;gap:8px;">
            <div><strong>Name:</strong> ${esc(u.full_name)}</div>
            <div><strong>Email:</strong> ${esc(u.email)}</div>
            <div><strong>Role:</strong> ${esc(u.role)}</div>
            <div><strong>Tracking Mode:</strong> ${esc(u.tracking_mode)}</div>
            <div><strong>Status:</strong> ${u.is_active == 1 ? 'Active' : 'Disabled'}</div>
            <div><strong>Profiles (Aggregate):</strong> ${esc(u.profile_count)}</div>
            <div><strong>Medication Records (Aggregate):</strong> ${esc(u.medication_count)}</div>
            <div><strong>Last Login:</strong> ${esc(u.last_login_at || 'Never')}</div>
            <div class="callout-disclaimer" style="margin-top:8px;">Private medication names, dosages, schedules, and health notes are protected and never visible to administrators.</div>
          </div>`;
        openModal('modal-adm-user');
      };
    });

    tbody.querySelectorAll('[data-toggle-user]').forEach((b) => {
      b.onclick = async () => {
        const nextActive = b.dataset.active != '1';
        if (!confirm(`${nextActive ? 'Activate' : 'Deactivate'} this user account?`)) return;
        try {
          await API.put(`/admin/users/${b.dataset.toggleUser}/status`, { is_active: nextActive });
          API.showToast(nextActive ? 'Account activated.' : 'Account deactivated.', 'success');
          loadUsers();
        } catch (err) { API.showToast(err.message, 'error'); }
      };
    });

    tbody.querySelectorAll('[data-role-user]').forEach((sel) => {
      sel.onchange = async () => {
        if (!confirm(`Change role of user #${sel.dataset.roleUser} to "${sel.value}"?`)) { loadUsers(); return; }
        try {
          await API.put(`/admin/users/${sel.dataset.roleUser}/role`, { role: sel.value });
          API.showToast('User role updated.', 'success');
        } catch (err) { API.showToast(err.message, 'error'); loadUsers(); }
      };
    });

    tbody.querySelectorAll('[data-recover-user]').forEach((b) => {
      b.onclick = async () => {
        if (!confirm('Initiate secure account recovery and revoke active mobile tokens for this user?')) return;
        try {
          const r = await API.post(`/admin/users/${b.dataset.recoverUser}/recovery`, {});
          API.showToast(r.message, 'success');
        } catch (err) { API.showToast(err.message, 'error'); }
      };
    });

    tbody.querySelectorAll('[data-delete-user]').forEach((b) => {
      b.onclick = async () => {
        const uname = b.dataset.userName || ('User #' + b.dataset.deleteUser);
        if (!confirm(`Permanently delete member "${uname}" and all of their associated records? This action cannot be undone.`)) return;
        try {
          const r = await API.del(`/admin/users/${b.dataset.deleteUser}`);
          API.showToast((r && r.message) || 'Member account deleted.', 'success');
          loadUsers();
        } catch (err) { API.showToast(err.message, 'error'); }
      };
    });

    document.getElementById('adm-users-pagination').innerHTML = `
      <span>Page ${pg.page} of ${Math.max(1, pg.total_pages)} (${pg.total} accounts)</span>
      <div style="display:flex;gap:6px;">
        <button class="btn btn-secondary btn-sm" id="u-prev" ${pg.page <= 1 ? 'disabled' : ''}>Prev</button>
        <button class="btn btn-secondary btn-sm" id="u-next" ${pg.page >= pg.total_pages ? 'disabled' : ''}>Next</button>
      </div>`;
    document.getElementById('u-prev').onclick = () => { if (state.usersPage > 1) { state.usersPage--; loadUsers(); } };
    document.getElementById('u-next').onclick = () => { if (state.usersPage < pg.total_pages) { state.usersPage++; loadUsers(); } };
  }

  // ==================== SYSTEM LOGS ====================
  function buildLogQuery() {
    const q = new URLSearchParams({ page: state.logsPage, per_page: 20 });
    const s = document.getElementById('log-search').value.trim(); if (s) q.set('search', s);
    const c = document.getElementById('log-category').value; if (c) q.set('category', c);
    const st = document.getElementById('log-status').value; if (st) q.set('status', st);
    const f = document.getElementById('log-from').value; if (f) q.set('from', f);
    const t = document.getElementById('log-to').value; if (t) q.set('to', t);
    return q.toString();
  }

  async function initLogs() {
    document.getElementById('btn-log-filter').onclick = () => { state.logsPage = 1; loadLogs(); };
    document.getElementById('btn-adm-export-logs').onclick = () => {
      window.location.href = window.MEDIKIN.apiBase + '/admin/logs/export?' + buildLogQuery();
    };
    const stRes = await API.get('/admin/logs/statistics');
    const st = stRes.data;
    document.getElementById('log-stat-total').textContent = st.total;
    document.getElementById('log-stat-success').textContent = st.success;
    document.getElementById('log-stat-warning').textContent = st.warning;
    document.getElementById('log-stat-failure').textContent = st.failure;
    await loadLogs();
  }

  async function loadLogs() {
    const res = await API.get('/admin/logs?' + buildLogQuery());
    const items = res.data.items || [];
    const pg = res.data.pagination;

    const tbody = document.getElementById('adm-logs-tbody');
    tbody.innerHTML = items.map((l) => `
      <tr>
        <td style="white-space:nowrap;">${esc(l.created_at)}</td>
        <td>${esc(l.actor_name)}</td>
        <td><span class="badge badge-slate">${esc(l.actor_role)}</span></td>
        <td>${esc(l.category)}</td>
        <td><strong>${esc(l.description)}</strong><div style="font-size:11px;color:var(--mk-text-muted);">${esc(l.action)}</div></td>
        <td>${statusBadge(l.status)}</td>
        <td><button class="btn btn-secondary btn-sm" data-log-id="${l.id}">Inspect</button></td>
      </tr>`).join('') || '<tr><td colspan="7" style="text-align:center;">No logs matched.</td></tr>';

    tbody.querySelectorAll('[data-log-id]').forEach((b) => {
      b.onclick = async () => {
        const dRes = await API.get('/admin/logs/' + b.dataset.logId);
        const l = dRes.data;
        document.getElementById('adm-log-detail-body').innerHTML = `
          <div style="display:flex;flex-direction:column;gap:8px;">
            <div><strong>ID:</strong> #${esc(l.id)}</div>
            <div><strong>Timestamp:</strong> ${esc(l.created_at)}</div>
            <div><strong>Actor:</strong> ${esc(l.actor_name)} (${esc(l.actor_role)})</div>
            <div><strong>Action:</strong> <code>${esc(l.action)}</code></div>
            <div><strong>Category:</strong> ${esc(l.category)} · <strong>Status:</strong> ${esc(l.status)}</div>
            <div><strong>Description:</strong> ${esc(l.description)}</div>
            <div><strong>Target:</strong> ${esc(l.target_type || '—')} #${esc(l.target_id || '—')}</div>
            <div><strong>IP Address:</strong> ${esc(l.ip_address || '—')}</div>
            <div><strong>Metadata:</strong> <pre style="background:var(--mk-bg);padding:8px;border-radius:8px;overflow:auto;">${esc(JSON.stringify(l.metadata || {}, null, 2))}</pre></div>
          </div>`;
        openModal('modal-adm-log');
      };
    });

    document.getElementById('adm-logs-pagination').innerHTML = `
      <span>Page ${pg.page} of ${Math.max(1, pg.total_pages)} (${pg.total} events)</span>
      <div style="display:flex;gap:6px;">
        <button class="btn btn-secondary btn-sm" id="l-prev" ${pg.page <= 1 ? 'disabled' : ''}>Prev</button>
        <button class="btn btn-secondary btn-sm" id="l-next" ${pg.page >= pg.total_pages ? 'disabled' : ''}>Next</button>
      </div>`;
    document.getElementById('l-prev').onclick = () => { if (state.logsPage > 1) { state.logsPage--; loadLogs(); } };
    document.getElementById('l-next').onclick = () => { if (state.logsPage < pg.total_pages) { state.logsPage++; loadLogs(); } };
  }

  // ==================== SECURITY MONITORING ====================
  async function initSecurity() {
    const sysRes = await API.get('/admin/system-status');
    const sys = sysRes.data;
    document.getElementById('sec-warnings').textContent = sys.log_statistics.security_warnings;
    document.getElementById('sec-db-status').textContent = sys.database_connected ? 'Connected' : 'Error';
    document.getElementById('sec-php-ver').textContent = sys.php_version;

    const logsRes = await API.get('/admin/logs?status=warning&per_page=40');
    const rows = logsRes.data.items || [];
    document.getElementById('adm-sec-tbody').innerHTML = rows.map((l) => `
      <tr>
        <td>${esc(l.created_at)}</td><td>${esc(l.actor_name)}</td><td><code>${esc(l.action)}</code></td>
        <td>${esc(l.description)}</td><td>${esc(l.ip_address || '—')}</td><td>${statusBadge(l.status)}</td>
      </tr>`).join('') || '<tr><td colspan="6" style="text-align:center;">No security warnings detected.</td></tr>';
  }

  // ==================== ANNOUNCEMENTS ====================
  async function initAnnouncements() {
    document.getElementById('btn-open-ann-modal').onclick = () => {
      document.getElementById('ann-modal-title').textContent = 'Create Announcement';
      document.getElementById('ann-id').value = '';
      document.getElementById('ann-title').value = '';
      document.getElementById('ann-body').value = '';
      document.getElementById('ann-audience').value = 'all';
      document.getElementById('ann-status').value = 'published';
      openModal('modal-announcement');
    };
    document.getElementById('form-announcement').onsubmit = async (e) => {
      e.preventDefault();
      const id = document.getElementById('ann-id').value;
      const payload = {
        title: document.getElementById('ann-title').value.trim(),
        body: document.getElementById('ann-body').value.trim(),
        audience: document.getElementById('ann-audience').value,
        status: document.getElementById('ann-status').value
      };
      if (id) await API.put('/admin/announcements/' + id, payload);
      else await API.post('/admin/announcements', payload);
      API.showToast('Announcement saved.', 'success');
      closeModals();
      loadAnnouncements();
    };
    await loadAnnouncements();
  }

  async function loadAnnouncements() {
    const res = await API.get('/admin/announcements');
    const list = res.data || [];
    const wrap = document.getElementById('adm-announcements-list');
    wrap.innerHTML = list.map((a) => `
      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
          <strong style="font-size:16px;">${esc(a.title)}</strong>
          ${statusBadge(a.status)}
        </div>
        <p style="font-size:14px;color:var(--mk-text-secondary);margin:0 0 12px;">${esc(a.body)}</p>
        <div style="font-size:12px;color:var(--mk-text-muted);margin-bottom:12px;">Audience: ${esc(a.audience)} · ${esc(a.created_at)}</div>
        <div style="display:flex;gap:8px;">
          <button class="btn btn-soft btn-sm" data-edit-ann='${esc(JSON.stringify(a))}'>Edit</button>
          <button class="btn btn-danger btn-sm" data-del-ann="${a.id}">Delete</button>
        </div>
      </div>`).join('') || '<div class="card" style="grid-column:1/-1;text-align:center;color:var(--mk-text-secondary);">No announcements created yet.</div>';

    wrap.querySelectorAll('[data-edit-ann]').forEach((b) => {
      b.onclick = () => {
        const a = JSON.parse(b.dataset.editAnn);
        document.getElementById('ann-modal-title').textContent = 'Edit Announcement';
        document.getElementById('ann-id').value = a.id;
        document.getElementById('ann-title').value = a.title;
        document.getElementById('ann-body').value = a.body;
        document.getElementById('ann-audience').value = a.audience;
        document.getElementById('ann-status').value = a.status;
        openModal('modal-announcement');
      };
    });
    wrap.querySelectorAll('[data-del-ann]').forEach((b) => {
      b.onclick = async () => {
        if (!confirm('Delete this announcement?')) return;
        await API.del('/admin/announcements/' + b.dataset.delAnn);
        API.showToast('Announcement deleted.', 'success');
        loadAnnouncements();
      };
    });
  }

  // ==================== SYSTEM SETTINGS ====================
  async function initSettings() {
    const res = await API.get('/admin/settings');
    const s = res.data || {};
    document.getElementById('sys-app-name').value = s.app_name || 'MediKin';
    document.getElementById('sys-app-version').value = s.app_version || '1.0.0';
    document.getElementById('sys-rem-min').value = s.default_reminder_minutes_before || '0';
    document.getElementById('sys-grace-min').value = s.default_grace_period_minutes || '60';
    document.getElementById('sys-sess-timeout').value = s.session_timeout_seconds || '7200';
    document.getElementById('sys-backup-days').value = s.backup_retention_days || '30';
    document.getElementById('sys-maint-mode').checked = s.maintenance_mode === '1';
    document.getElementById('sys-maint-msg').value = s.maintenance_message || '';

    document.getElementById('form-adm-settings').onsubmit = async (e) => {
      e.preventDefault();
      await API.put('/admin/settings', {
        app_name: document.getElementById('sys-app-name').value.trim(),
        app_version: document.getElementById('sys-app-version').value.trim(),
        default_reminder_minutes_before: document.getElementById('sys-rem-min').value,
        default_grace_period_minutes: document.getElementById('sys-grace-min').value,
        session_timeout_seconds: document.getElementById('sys-sess-timeout').value,
        backup_retention_days: document.getElementById('sys-backup-days').value,
        maintenance_mode: document.getElementById('sys-maint-mode').checked,
        maintenance_message: document.getElementById('sys-maint-msg').value.trim()
      });
      API.showToast('System settings saved and logged.', 'success');
    };
  }

  // ==================== BACKUP & RESTORE ====================
  async function initBackups() {
    document.getElementById('btn-create-backup').onclick = async () => {
      const notes = prompt('Optional backup note:', 'Scheduled platform configuration backup') || '';
      await API.post('/admin/backups', { notes });
      API.showToast('Protected backup created and checksum verified.', 'success');
      loadBackups();
    };
    await loadBackups();
  }

  async function loadBackups() {
    const res = await API.get('/admin/backups');
    const list = res.data || [];
    const tbody = document.getElementById('adm-backups-tbody');
    tbody.innerHTML = list.map((b) => `
      <tr>
        <td><strong>${esc(b.filename)}</strong><div style="font-size:11px;color:var(--mk-text-muted);">${esc(b.notes || '')}</div></td>
        <td>${esc(b.created_at)}</td>
        <td>${Math.max(1, Math.round((b.size_bytes || 0) / 1024))} KB</td>
        <td><span class="badge ${b.integrity_ok ? 'badge-green' : 'badge-red'}">${b.integrity_ok ? 'Verified' : 'Mismatch'}</span></td>
        <td>${statusBadge(b.status)}</td>
        <td><button class="btn btn-soft btn-sm" data-restore-bkp="${b.id}">Restore</button></td>
      </tr>`).join('') || '<tr><td colspan="6" style="text-align:center;">No backups created yet.</td></tr>';

    tbody.querySelectorAll('[data-restore-bkp]').forEach((b) => {
      b.onclick = async () => {
        if (!confirm('Verify SHA-256 integrity and restore platform settings from this backup?')) return;
        try {
          const r = await API.post(`/admin/backups/${b.dataset.restoreBkp}/restore`, {});
          API.showToast(r.message, 'success');
          loadBackups();
        } catch (err) { API.showToast(err.message, 'error'); }
      };
    });
  }

  switch (page) {
    case 'admin-dashboard':     initDashboard(); break;
    case 'admin-users':         initUsers(); break;
    case 'admin-logs':          initLogs(); break;
    case 'admin-security':      initSecurity(); break;
    case 'admin-announcements': initAnnouncements(); break;
    case 'admin-settings':      initSettings(); break;
    case 'admin-backups':       initBackups(); break;
  }
})();
