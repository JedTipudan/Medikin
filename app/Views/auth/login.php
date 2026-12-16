<?php use App\Core\Helpers; ?>
<div class="auth-card">
  <div style="text-align:center;margin-bottom:24px;">
    <img src="<?= Helpers::e($baseUrl) ?>/assets/img/medikin-logo.svg" alt="MediKin" style="width:64px;height:64px;border-radius:16px;margin-bottom:10px;">
    <h1 style="font-size:24px;font-weight:800;margin:0;letter-spacing:-0.02em;">Welcome to MediKin</h1>
    <p style="font-size:13px;color:var(--mk-text-secondary);margin:4px 0 0;">Your medications, organized. Your loved ones, cared for.</p>
  </div>

  <?php if (!empty($flash)): ?>
    <div style="padding:10px 14px;border-radius:10px;background:var(--mk-amber-soft);color:var(--mk-amber);font-size:13px;font-weight:600;margin-bottom:14px;">
      <?= Helpers::e($flash['message'] ?? '') ?>
    </div>
  <?php endif; ?>

  <div id="auth-error" style="display:none;padding:10px 14px;border-radius:10px;background:var(--mk-red-soft);color:var(--mk-red);font-size:13px;font-weight:600;margin-bottom:14px;"></div>

  <form id="login-form" novalidate>
    <div class="form-group">
      <label class="form-label" for="login-email">Email address</label>
      <input class="form-control" type="email" id="login-email" name="email" placeholder="you@example.com" required autocomplete="email">
    </div>
    <div class="form-group">
      <label class="form-label" for="login-password">Password</label>
      <input class="form-control" type="password" id="login-password" name="password" placeholder="Enter your password" required autocomplete="current-password">
    </div>
    <button type="submit" class="btn btn-primary btn-block" id="btn-login" style="margin-top:8px;">Sign in</button>
  </form>

  <div style="display:flex;align-items:center;gap:12px;margin:18px 0 14px;">
    <div style="flex:1;height:1px;background:var(--mk-border);"></div>
    <span style="font-size:12px;font-weight:600;color:var(--mk-text-muted);text-transform:uppercase;letter-spacing:0.05em;">or</span>
    <div style="flex:1;height:1px;background:var(--mk-border);"></div>
  </div>

  <a href="<?= Helpers::e($baseUrl) ?>/auth/google" class="btn btn-secondary btn-block" id="btn-google-login" style="gap:10px;text-decoration:none;">
    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
      <path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.2-2.27H12v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58v3h3.86c2.26-2.09 3.56-5.17 3.56-8.82z"/>
      <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.86-3c-1.08.72-2.45 1.16-4.07 1.16-3.13 0-5.78-2.11-6.73-4.96H1.29v3.09C3.26 21.3 7.31 24 12 24z"/>
      <path fill="#FBBC05" d="M5.27 14.29A7.12 7.12 0 0 1 4.9 12c0-.79.14-1.56.37-2.29V6.62H1.29A11.99 11.99 0 0 0 0 12c0 1.94.46 3.77 1.29 5.38l3.98-3.09z"/>
      <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.98 3.09c.95-2.85 3.6-4.96 6.73-4.96z"/>
    </svg>
    <span>Continue with Google</span>
  </a>

  <p style="text-align:center;font-size:13px;color:var(--mk-text-secondary);margin-top:20px;">
    New to MediKin? <a href="<?= Helpers::e($baseUrl) ?>/register" style="font-weight:700;">Create an account</a>
  </p>

  <div class="callout-disclaimer" style="margin-top:18px;">
    <div>
      <strong style="color:var(--mk-text);">Offline-first &amp; Private</strong><br>
      MediKin helps you organize medications and reminders. It does not diagnose conditions or prescribe dosages.
    </div>
  </div>
</div>

<script>
let rateLimitTimer = null;
function startCooldownTimer(seconds) {
  const errBox = document.getElementById('auth-error');
  const btn = document.getElementById('btn-login');
  let left = Math.max(1, Number(seconds) || 60);
  if (rateLimitTimer) clearInterval(rateLimitTimer);

  function renderTick() {
    const m = String(Math.floor(left / 60)).padStart(2, '0');
    const s = String(left % 60).padStart(2, '0');
    errBox.innerHTML = '<strong>Rate limit active (HTTP 429):</strong> Too many attempts with an unrecognized account. Try again in <code>' + m + ':' + s + '</code> — or sign in with a registered account.';
    errBox.style.display = 'block';
    btn.disabled = true;
    btn.textContent = 'Locked (' + m + ':' + s + ')';
  }
  renderTick();
  rateLimitTimer = setInterval(() => {
    left--;
    if (left <= 0) {
      clearInterval(rateLimitTimer);
      rateLimitTimer = null;
      btn.disabled = false;
      btn.textContent = 'Sign in';
      errBox.style.display = 'none';
    } else {
      renderTick();
    }
  }, 1000);
}

// If the user switches to a different (e.g. registered) email, immediately allow submitting
document.getElementById('login-email').addEventListener('input', () => {
  if (rateLimitTimer) {
    clearInterval(rateLimitTimer);
    rateLimitTimer = null;
    const btn = document.getElementById('btn-login');
    btn.disabled = false;
    btn.textContent = 'Sign in';
  }
});

document.getElementById('login-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const errBox = document.getElementById('auth-error');
  errBox.style.display = 'none';
  const email = document.getElementById('login-email').value.trim();
  const password = document.getElementById('login-password').value;
  if (!email || !password) {
    errBox.textContent = 'Please enter both email and password.';
    errBox.style.display = 'block';
    return;
  }
  const btn = document.getElementById('btn-login');
  btn.disabled = true;
  btn.textContent = 'Signing in...';
  try {
    const res = await fetch(window.MEDIKIN.apiBase + '/auth/login', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-MediKin-Platform': 'web' },
      credentials: 'same-origin',
      body: JSON.stringify({ email, password, platform: 'web' })
    });
    const data = await res.json();
    if (res.status === 429) {
      const rl = (data.errors && data.errors.rate_limit) || {};
      startCooldownTimer(rl.retry_after_seconds || 300);
      return;
    }
    if (!res.ok || !data.success) {
      const rl = (data.errors && data.errors.rate_limit) || null;
      let msg = data.message || 'Sign in failed.';
      if (rl && rl.policy === 'active' && typeof rl.remaining === 'number') {
        msg += ' (' + rl.remaining + ' of ' + rl.limit + ' attempts remaining before temporary cooldown)';
      }
      throw new Error(msg);
    }
    const dest = (data.data && data.data.user && data.data.user.role === 'admin') ? '/admin' : '/dashboard';
    window.location.href = window.MEDIKIN.baseUrl + dest;
  } catch (err) {
    errBox.textContent = err.message;
    errBox.style.display = 'block';
    btn.disabled = false;
    btn.textContent = 'Sign in';
  }
});
</script>
