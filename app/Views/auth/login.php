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
    if (!res.ok || !data.success) {
      throw new Error(data.message || 'Sign in failed.');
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
