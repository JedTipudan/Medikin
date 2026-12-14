<?php use App\Core\Helpers; ?>
<div class="page-header">
  <div>
    <h1 class="page-title">Administrator Profile</h1>
    <p class="page-subtitle">Your authenticated platform administrator identity and MediKin privacy boundary.</p>
  </div>
</div>

<div class="grid-2">
  <section class="card">
    <h2 class="card-title" style="margin-bottom:14px;">Account Details</h2>
    <div style="display:flex;flex-direction:column;gap:10px;font-size:14px;">
      <div><strong>Name:</strong> <?= Helpers::e($currentUser['full_name'] ?? 'Admin') ?></div>
      <div><strong>Email:</strong> <?= Helpers::e($currentUser['email'] ?? '') ?></div>
      <div><strong>Role:</strong> <span class="badge badge-teal">Administrator</span></div>
    </div>
    <div style="margin-top:20px;">
      <button type="button" id="btn-admin-logout-profile" class="btn btn-danger btn-sm">Sign out of Admin Console</button>
    </div>
  </section>

  <section class="card">
    <h2 class="card-title" style="margin-bottom:10px;">Privacy Protection Commitment</h2>
    <p style="font-size:14px;color:var(--mk-text-secondary);margin:0;">
      MediKin administrators manage platform health, user accounts, system settings, and security audit logs.
      By design, administrator endpoints never expose personal medication names, dosages, schedules, private health notes, or individual medication history.
    </p>
  </section>
</div>
