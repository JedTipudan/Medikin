/**
 * MediKin Fetch API Client with CSRF Protection, Offline Fallback, and Sync Queue Drain.
 */
(function (global) {
  function showToast(message, type = 'default') {
    const container = document.getElementById('toast-container');
    if (!container) return;
    const el = document.createElement('div');
    el.className = 'toast' + (type === 'error' ? ' error' : type === 'success' ? ' success' : '');
    el.textContent = message;
    container.appendChild(el);
    setTimeout(() => el.remove(), 3800);
  }

  function updateOnlineBadge(pendingCount = 0, serverReachable = true) {
    const badge = document.getElementById('sync-status-badge');
    const text = document.getElementById('sync-status-text');
    if (!badge || !text) return;
    if (!navigator.onLine) {
      badge.classList.add('offline');
      text.textContent = pendingCount > 0 ? `Offline (${pendingCount} queued)` : 'Offline mode';
    } else if (!serverReachable) {
      badge.classList.add('offline');
      text.textContent = pendingCount > 0 ? `Local only (${pendingCount} pending)` : 'Server unreachable';
    } else if (pendingCount > 0) {
      badge.classList.add('offline');
      text.textContent = `Syncing (${pendingCount})...`;
    } else {
      badge.classList.remove('offline');
      text.textContent = 'Online · Synced';
    }
  }

  async function checkBackendReachable() {
    if (!navigator.onLine) return false;
    try {
      const url = (global.MEDIKIN ? global.MEDIKIN.apiBase : '/api/v1') + '/health';
      const ctrl = new AbortController();
      const timer = setTimeout(() => ctrl.abort(), 4500);
      const res = await fetch(url, { method: 'GET', cache: 'no-store', signal: ctrl.signal });
      clearTimeout(timer);
      return res.ok;
    } catch {
      return false;
    }
  }

  async function request(method, endpoint, body = null, options = {}) {
    const url = (global.MEDIKIN ? global.MEDIKIN.apiBase : '/api/v1') + endpoint;
    const headers = {
      'Accept': 'application/json',
      'X-MediKin-Platform': 'web'
    };
    if (body !== null) {
      headers['Content-Type'] = 'application/json';
    }
    if (global.MEDIKIN && global.MEDIKIN.csrfToken && method !== 'GET') {
      headers['X-CSRF-Token'] = global.MEDIKIN.csrfToken;
    }

    try {
      const res = await fetch(url, {
        method,
        headers,
        credentials: 'same-origin',
        body: body !== null ? JSON.stringify(body) : undefined
      });
      const data = await res.json().catch(() => ({ success: false, message: 'Invalid server response' }));
      if (res.status === 401 && !options.skipAuthRedirect) {
        global.location.href = (global.MEDIKIN ? global.MEDIKIN.baseUrl : '') + '/login';
        throw new Error('Session expired');
      }
      if (!res.ok || !data.success) {
        const details = data.errors ? Object.values(data.errors).join(' ') : '';
        throw new Error(details || data.message || `Request failed (${res.status})`);
      }
      return data;
    } catch (err) {
      if (!navigator.onLine || err.name === 'TypeError') {
        err.isOffline = true;
      }
      throw err;
    }
  }

  async function syncPendingOperations() {
    const queue = global.MediKinDB ? await global.MediKinDB.getAll('syncQueue') : [];
    const reachable = await checkBackendReachable();
    if (!reachable || !global.MediKinDB) {
      updateOnlineBadge(queue.length, false);
      return { synced: 0 };
    }
    if (queue.length === 0) {
      updateOnlineBadge(0, true);
      return { synced: 0 };
    }
    updateOnlineBadge(queue.length, true);
    try {
      const res = await request('POST', '/sync', { operations: queue });
      const results = (res.data && res.data.results) || [];
      let synced = 0;
      for (const r of results) {
        if (r.status === 'synced' || r.status === 'duplicate_skipped') {
          await global.MediKinDB.removeSyncOp(r.operation_id);
          synced++;
        }
      }
      const remaining = await global.MediKinDB.getAll('syncQueue');
      updateOnlineBadge(remaining.length, true);
      if (synced > 0) {
        showToast(`Automatically synced ${synced} offline record(s).`, 'success');
      }
      return { synced };
    } catch {
      updateOnlineBadge(queue.length, false);
      return { synced: 0 };
    }
  }

  global.addEventListener('online', () => {
    syncPendingOperations();
  });
  global.addEventListener('offline', () => {
    updateOnlineBadge(0, false);
  });
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') {
      syncPendingOperations();
    }
  });

  global.MediKinAPI = {
    get: (ep) => request('GET', ep),
    post: (ep, body) => request('POST', ep, body),
    put: (ep, body) => request('PUT', ep, body),
    del: (ep) => request('DELETE', ep),
    syncPendingOperations,
    updateOnlineBadge,
    showToast
  };
})(window);
