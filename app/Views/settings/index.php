<?php use App\Core\Helpers; ?>
<div class="page-header">
  <div>
    <h1 class="page-title">Settings &amp; About</h1>
    <p class="page-subtitle">Personalize MediKin, manage PHP Cookie UI preferences, notifications, and local backups.</p>
  </div>
</div>

<div class="grid-2">
  <!-- Preferences Form (Saves to MySQL user_settings AND PHP Cookies) -->
  <section class="card">
    <div class="card-header"><h2 class="card-title">Interface &amp; Notification Preferences</h2></div>
    <form id="form-settings">
      <?php $mode = $currentUser['tracking_mode'] ?? 'both'; ?>
      <div class="form-group">
        <label class="form-label" for="set-tracking-mode">Account Tracking Mode</label>
        <select class="form-select" id="set-tracking-mode">
          <option value="myself" <?= $mode === 'myself' ? 'selected' : '' ?>>Myself only (hides multi-patient &amp; caregiver tools)</option>
          <option value="someone" <?= $mode === 'someone' ? 'selected' : '' ?>>Someone I care for (caregiving focus)</option>
          <option value="both" <?= $mode === 'both' ? 'selected' : '' ?>>Both (myself and loved ones)</option>
        </select>
        <div class="form-hint">Switch modes anytime — your existing data is preserved.</div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="set-theme">Theme (stored in PHP Cookie)</label>
          <select class="form-select" id="set-theme">
            <option value="light" <?= ($cookiePrefs['theme'] ?? 'light') === 'light' ? 'selected' : '' ?>>Light</option>
            <option value="dark" <?= ($cookiePrefs['theme'] ?? '') === 'dark' ? 'selected' : '' ?>>Dark</option>
            <option value="system" <?= ($cookiePrefs['theme'] ?? '') === 'system' ? 'selected' : '' ?>>System</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label" for="set-lang">Language (stored in PHP Cookie)</label>
          <select class="form-select" id="set-lang">
            <option value="en" <?= ($cookiePrefs['language'] ?? 'en') === 'en' ? 'selected' : '' ?>>English</option>
            <option value="fil" <?= ($cookiePrefs['language'] ?? '') === 'fil' ? 'selected' : '' ?>>Filipino</option>
            <option value="es" <?= ($cookiePrefs['language'] ?? '') === 'es' ? 'selected' : '' ?>>Español</option>
          </select>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="set-time-fmt">Time format</label>
          <select class="form-select" id="set-time-fmt">
            <option value="12h" <?= ($cookiePrefs['time_format'] ?? '12h') === '12h' ? 'selected' : '' ?>>12-hour (8:00 AM)</option>
            <option value="24h" <?= ($cookiePrefs['time_format'] ?? '') === '24h' ? 'selected' : '' ?>>24-hour (08:00)</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label" for="set-density">Layout density</label>
          <select class="form-select" id="set-density">
            <option value="comfortable" <?= ($cookiePrefs['density'] ?? 'comfortable') === 'comfortable' ? 'selected' : '' ?>>Comfortable</option>
            <option value="compact" <?= ($cookiePrefs['density'] ?? '') === 'compact' ? 'selected' : '' ?>>Compact</option>
          </select>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="set-default-rem-mode">Default Reminder Mode</label>
          <select class="form-select" id="set-default-rem-mode">
            <option value="normal">Normal Reminder</option>
            <option value="persistent_alarm">Persistent Alarm</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label" for="set-snooze">Alarm Snooze Duration</label>
          <select class="form-select" id="set-snooze">
            <option value="5">5 minutes</option>
            <option value="10">10 minutes</option>
            <option value="15">15 minutes</option>
            <option value="30">30 minutes</option>
          </select>
        </div>
      </div>
      <div class="form-group" style="display:flex;flex-direction:column;gap:8px;margin:14px 0;">
        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
          <input type="checkbox" id="set-notif-enabled" checked> Enable medication reminders
        </label>
        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
          <input type="checkbox" id="set-notif-sound" checked> Play alarm / reminder sound where supported
        </label>
        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
          <input type="checkbox" id="set-alarm-vibration" checked> Enable vibration on supported devices
        </label>
        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
          <input type="checkbox" id="set-lockscreen-privacy"> Lock-screen privacy (hide medication name on notifications)
        </label>
        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
          <input type="checkbox" id="set-app-lock"> Enable local App Lock PIN
        </label>
      </div>
      <div class="form-group" id="set-pin-wrap" style="display:none;">
        <label class="form-label" for="set-pin">4-6 Digit App Lock PIN</label>
        <input class="form-control" type="password" inputmode="numeric" id="set-pin" maxlength="6" placeholder="Enter 4-6 digits">
      </div>

      <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;">
        <button type="submit" class="btn btn-primary">Save preferences</button>
        <button type="button" class="btn btn-soft" id="btn-request-notif-perm">Enable browser notifications</button>
        <button type="button" class="btn btn-secondary" id="btn-preview-alarm-sound">Preview alarm sound</button>
        <button type="button" class="btn btn-secondary" id="btn-reset-cookies">Reset cookies</button>
      </div>
      <div class="callout-disclaimer" style="margin-top:14px;">
        <div>
          <strong style="color:var(--mk-text);">Web vs. Android Alarm Capabilities:</strong>
          While MediKin is open in your browser, Persistent Alarms loop an audible chime with Stop &amp; Snooze controls. Because browsers cannot guarantee continuous audio when completely closed, use the <strong>MediKin Android APK</strong> for full native background alarms.
        </div>
      </div>
    </form>

    <hr style="border:none;border-top:1px solid var(--mk-border);margin:22px 0;">
    <h3 class="card-title" style="margin-bottom:10px;">Backup &amp; Restore</h3>
    <p style="font-size:13px;color:var(--mk-text-secondary);margin:0 0 12px;">
      Export your patients, medications, schedules, and activity history as a JSON file, or restore from a previous backup.
    </p>
    <div style="display:flex;gap:10px;flex-wrap:wrap;">
      <button type="button" class="btn btn-secondary btn-sm" id="btn-export-backup">Download JSON backup</button>
      <label class="btn btn-secondary btn-sm" style="cursor:pointer;">
        Restore JSON backup
        <input type="file" id="input-restore-backup" accept="application/json" style="display:none;">
      </label>
    </div>
  </section>

  <!-- About MediKin (Faithfully matching Screenshot 4) -->
  <section style="display:flex;flex-direction:column;gap:16px;">
    <div class="card" style="text-align:center;padding:28px 22px;">
      <img src="<?= Helpers::e($baseUrl) ?>/assets/img/medikin-logo.svg" alt="MediKin" style="width:68px;height:68px;border-radius:18px;margin-bottom:10px;">
      <h2 style="font-size:22px;font-weight:800;margin:0;">MediKin</h2>
      <div style="font-size:13px;color:var(--mk-text-secondary);margin-top:4px;">Version 1.0.0 · Web &amp; Native Android</div>
      <div style="font-size:13px;color:var(--mk-text-muted);margin-top:2px;">Your medications, organized. Your loved ones, cared for.</div>
    </div>

    <div style="font-size:11px;font-weight:700;letter-spacing:0.06em;color:var(--mk-text-muted);padding-left:6px;">PRIVACY</div>
    <div class="privacy-list">
      <div class="privacy-row">
        <div class="privacy-icon" style="background:var(--mk-green-soft);color:var(--mk-green);">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        </div>
        <div>
          <div style="font-weight:700;font-size:14px;">Works offline-first</div>
          <div style="font-size:13px;color:var(--mk-text-secondary);">Daily medication management works offline via IndexedDB (web) and SQLite (Android).</div>
        </div>
      </div>
      <div class="privacy-row">
        <div class="privacy-icon" style="background:var(--mk-blue-soft);color:var(--mk-blue);">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14a9 3 0 0 0 18 0V5"/><path d="M3 12a9 3 0 0 0 18 0"/></svg>
        </div>
        <div>
          <div style="font-weight:700;font-size:14px;">Your data stays private</div>
          <div style="font-size:13px;color:var(--mk-text-secondary);">Stored locally on your device and synced only to your authenticated MediKin account.</div>
        </div>
      </div>
      <div class="privacy-row">
        <div class="privacy-icon" style="background:var(--mk-purple-soft);color:var(--mk-purple);">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
        </div>
        <div>
          <div style="font-weight:700;font-size:14px;">No tracking</div>
          <div style="font-size:13px;color:var(--mk-text-secondary);">No advertising trackers, analytics beacons, or third-party data brokers.</div>
        </div>
      </div>
    </div>

    <div class="callout-disclaimer">
      <div>
        <strong style="color:var(--mk-text);">Not medical advice</strong><br>
        MediKin helps you organize medications and reminders. Always follow the instructions of your doctor or pharmacist.
      </div>
    </div>

    <!-- Quick links for mobile "More" navigation -->
    <div class="card">
      <h3 class="card-title" style="margin-bottom:10px;">More Modules</h3>
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <?php if (($currentUser['tracking_mode'] ?? 'both') !== 'myself'): ?>
          <a href="<?= Helpers::e($baseUrl) ?>/patients" class="btn btn-soft btn-sm">Patients</a>
          <a href="<?= Helpers::e($baseUrl) ?>/caregivers" class="btn btn-soft btn-sm">Caregivers</a>
        <?php endif; ?>
        <a href="<?= Helpers::e($baseUrl) ?>/schedules" class="btn btn-soft btn-sm">Schedules</a>
        <a href="<?= Helpers::e($baseUrl) ?>/inventory" class="btn btn-soft btn-sm">Inventory</a>
        <a href="<?= Helpers::e($baseUrl) ?>/reports" class="btn btn-soft btn-sm">Reports</a>
        <button type="button" id="btn-logout-settings" class="btn btn-danger btn-sm">Sign out</button>
      </div>
    </div>
  </section>
</div>
