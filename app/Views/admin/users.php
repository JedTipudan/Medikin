<div class="page-header">
  <div>
    <h1 class="page-title">User Management</h1>
    <p class="page-subtitle">Manage registered accounts, roles, activation status, and secure account recovery. Passwords and personal medication data are never accessible.</p>
  </div>
</div>

<div class="card" style="margin-bottom:18px;">
  <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
    <input class="form-control" id="adm-user-search" placeholder="Search name or email..." style="max-width:280px;">
    <select class="form-select" id="adm-user-status" style="max-width:160px;">
      <option value="">All statuses</option>
      <option value="active">Active</option>
      <option value="disabled">Disabled</option>
    </select>
    <select class="form-select" id="adm-user-role" style="max-width:160px;">
      <option value="">All roles</option>
      <option value="user">User</option>
      <option value="caregiver">Caregiver</option>
      <option value="admin">Admin</option>
    </select>
    <button type="button" class="btn btn-soft btn-sm" id="btn-adm-user-filter">Apply</button>
  </div>
</div>

<div class="card">
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>Account</th>
          <th>Role</th>
          <th>Status</th>
          <th>Profiles</th>
          <th>Registered</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="adm-users-tbody">
        <tr><td colspan="6" style="text-align:center;color:var(--mk-text-secondary);">Loading users...</td></tr>
      </tbody>
    </table>
  </div>
  <div id="adm-users-pagination" style="display:flex;justify-content:space-between;align-items:center;padding-top:14px;font-size:13px;color:var(--mk-text-secondary);"></div>
</div>

<!-- User Detail Modal -->
<div class="modal-backdrop" id="modal-adm-user">
  <div class="modal-dialog">
    <div class="modal-header">
      <h3 class="modal-title">Account Details</h3>
      <button type="button" class="modal-close" data-close-modal>&times;</button>
    </div>
    <div id="adm-user-detail-body" style="font-size:14px;"></div>
  </div>
</div>
