<?php use App\Core\Helpers; ?>
<div class="auth-card" style="max-width:480px;">
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:18px;">
    <a href="<?= Helpers::e($baseUrl) ?>/login" style="font-weight:700;font-size:14px;">&lsaquo; Back</a>
    <div style="display:flex;gap:6px;align-items:center;">
      <span style="width:6px;height:6px;border-radius:50%;background:var(--mk-border);"></span>
      <span style="width:20px;height:6px;border-radius:999px;background:var(--mk-teal);"></span>
      <span style="width:6px;height:6px;border-radius:50%;background:var(--mk-border);"></span>
    </div>
    <span style="width:42px;"></span>
  </div>

  <h1 style="font-size:24px;font-weight:800;margin:0 0 16px;letter-spacing:-0.02em;line-height:1.25;">
    Who will you track medications for?
  </h1>

  <div id="reg-error" style="display:none;padding:10px 14px;border-radius:10px;background:var(--mk-red-soft);color:var(--mk-red);font-size:13px;font-weight:600;margin-bottom:14px;"></div>

  <form id="register-form" novalidate>
    <input type="hidden" id="reg-tracking-mode" name="tracking_mode" value="myself">

    <div class="choice-card selected" data-mode="myself" role="button" tabindex="0">
      <div class="choice-icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
      </div>
      <div>
        <div style="font-weight:700;font-size:15px;">Myself</div>
        <div style="font-size:13px;color:var(--mk-text-secondary);">Track my own medications</div>
      </div>
      <div class="choice-radio">&#10003;</div>
    </div>

    <div class="choice-card" data-mode="someone" role="button" tabindex="0">
      <div class="choice-icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>
      </div>
      <div>
        <div style="font-weight:700;font-size:15px;">Someone I care for</div>
        <div style="font-size:13px;color:var(--mk-text-secondary);">A family member or patient</div>
      </div>
      <div class="choice-radio"></div>
    </div>

    <div class="choice-card" data-mode="both" role="button" tabindex="0">
      <div class="choice-icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      </div>
      <div>
        <div style="font-weight:700;font-size:15px;">Both</div>
        <div style="font-size:13px;color:var(--mk-text-secondary);">Myself and others</div>
      </div>
      <div class="choice-radio"></div>
    </div>

    <div class="form-group" style="margin-top:16px;">
      <label class="form-label" for="reg-name">Full name *</label>
      <input class="form-control" type="text" id="reg-name" name="full_name" placeholder="e.g. Alex Rivera" required>
    </div>
    <div class="form-row">
      <div class="form-group">
        <label class="form-label" for="reg-username">Username *</label>
        <input class="form-control" type="text" id="reg-username" name="username" placeholder="e.g. alexrivera" required autocomplete="username">
      </div>
      <div class="form-group">
        <label class="form-label" for="reg-email">Email address *</label>
        <input class="form-control" type="email" id="reg-email" name="email" placeholder="alex@example.com" required autocomplete="email">
      </div>
    </div>
    <div class="form-group">
      <div style="display:flex;justify-content:space-between;align-items:center;">
        <label class="form-label" for="reg-password">Password *</label>
        <button type="button" id="btn-toggle-pw" style="background:none;border:none;color:var(--mk-teal);font-size:12px;font-weight:700;cursor:pointer;">Show</button>
      </div>
      <input class="form-control" type="password" id="reg-password" name="password" placeholder="At least 8 characters with letters &amp; numbers" required minlength="8" autocomplete="new-password">
    </div>
    <div class="form-group">
      <label class="form-label" for="reg-password-confirm">Confirm password *</label>
      <input class="form-control" type="password" id="reg-password-confirm" name="password_confirmation" placeholder="Re-enter your password" required minlength="8" autocomplete="new-password">
    </div>

    <button type="submit" class="btn btn-primary btn-block" id="btn-register" style="margin-top:8px;">Continue</button>
  </form>

  <div style="display:flex;align-items:center;gap:12px;margin:16px 0 12px;">
    <div style="flex:1;height:1px;background:var(--mk-border);"></div>
    <span style="font-size:12px;font-weight:600;color:var(--mk-text-muted);text-transform:uppercase;letter-spacing:0.05em;">or</span>
    <div style="flex:1;height:1px;background:var(--mk-border);"></div>
  </div>

  <a href="<?= Helpers::e($baseUrl) ?>/auth/google?mode=myself" class="btn btn-secondary btn-block" id="btn-google-register" style="gap:10px;text-decoration:none;">
    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
      <path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.2-2.27H12v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58v3h3.86c2.26-2.09 3.56-5.17 3.56-8.82z"/>
      <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.86-3c-1.08.72-2.45 1.16-4.07 1.16-3.13 0-5.78-2.11-6.73-4.96H1.29v3.09C3.26 21.3 7.31 24 12 24z"/>
      <path fill="#FBBC05" d="M5.27 14.29A7.12 7.12 0 0 1 4.9 12c0-.79.14-1.56.37-2.29V6.62H1.29A11.99 11.99 0 0 0 0 12c0 1.94.46 3.77 1.29 5.38l3.98-3.09z"/>
      <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.98 3.09c.95-2.85 3.6-4.96 6.73-4.96z"/>
    </svg>
    <span>Sign up with Google</span>
  </a>
</div>

<script>
function selectTrackingMode(mode) {
  const valid = ['myself', 'someone', 'both'].includes(mode) ? mode : 'myself';
  document.querySelectorAll('.choice-card').forEach((c) => {
    const active = c.dataset.mode === valid;
    c.classList.toggle('selected', active);
    c.querySelector('.choice-radio').innerHTML = active ? '&#10003;' : '';
  });
  document.getElementById('reg-tracking-mode').value = valid;
  const gBtn = document.getElementById('btn-google-register');
  if (gBtn) gBtn.href = window.MEDIKIN.baseUrl + '/auth/google?mode=' + encodeURIComponent(valid);
}

document.querySelectorAll('.choice-card').forEach((card) => {
  card.addEventListener('click', () => selectTrackingMode(card.dataset.mode));
});

// Honor ?mode=myself|someone|both when coming from the landing page
const urlMode = new URLSearchParams(window.location.search).get('mode');
if (urlMode) selectTrackingMode(urlMode);

document.getElementById('btn-toggle-pw').addEventListener('click', (e) => {
  const pw = document.getElementById('reg-password');
  const pwc = document.getElementById('reg-password-confirm');
  const show = pw.type === 'password';
  pw.type = show ? 'text' : 'password';
  pwc.type = show ? 'text' : 'password';
  e.target.textContent = show ? 'Hide' : 'Show';
});

document.getElementById('register-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const errBox = document.getElementById('reg-error');
  errBox.style.display = 'none';
  const payload = {
    full_name: document.getElementById('reg-name').value.trim(),
    username: document.getElementById('reg-username').value.trim(),
    email: document.getElementById('reg-email').value.trim(),
    password: document.getElementById('reg-password').value,
    password_confirmation: document.getElementById('reg-password-confirm').value,
    tracking_mode: document.getElementById('reg-tracking-mode').value,
    platform: 'web'
  };
  if (payload.full_name.length < 2) {
    errBox.textContent = 'Please enter your full name (at least 2 characters).';
    errBox.style.display = 'block';
    return;
  }
  if (!/^[A-Za-z0-9._-]{3,40}$/.test(payload.username)) {
    errBox.textContent = 'Username must be 3-40 characters using letters, numbers, dots, underscores, or hyphens.';
    errBox.style.display = 'block';
    return;
  }
  if (!payload.email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(payload.email)) {
    errBox.textContent = 'Please enter a valid email address.';
    errBox.style.display = 'block';
    return;
  }
  if (payload.password.length < 8) {
    errBox.textContent = `Your password is too short (${payload.password.length} characters). Please use at least 8 characters.`;
    errBox.style.display = 'block';
    return;
  }
  if (!/[A-Za-z]/.test(payload.password) || !/\d/.test(payload.password)) {
    errBox.textContent = 'Your password must contain at least one letter and one number.';
    errBox.style.display = 'block';
    return;
  }
  if (payload.password !== payload.password_confirmation) {
    errBox.textContent = 'Passwords do not match. Please re-enter your confirmation password.';
    errBox.style.display = 'block';
    return;
  }
  const btn = document.getElementById('btn-register');
  btn.disabled = true;
  btn.textContent = 'Creating account...';
  try {
    const res = await fetch(window.MEDIKIN.apiBase + '/auth/register', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-MediKin-Platform': 'web' },
      credentials: 'same-origin',
      body: JSON.stringify(payload)
    });
    const data = await res.json();
    if (!res.ok || !data.success) {
      const fieldErrors = data.errors ? Object.values(data.errors).join(' ') : '';
      throw new Error(fieldErrors || data.message || 'Registration failed.');
    }
    window.location.href = window.MEDIKIN.baseUrl + '/dashboard';
  } catch (err) {
    errBox.textContent = err.message;
    errBox.style.display = 'block';
    btn.disabled = false;
    btn.textContent = 'Continue';
  }
});
</script>
