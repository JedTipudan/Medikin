<div class="page-header">
  <div>
    <h1 class="page-title">Medication Inventory</h1>
    <p class="page-subtitle">Monitor remaining supplies, refills, and automatic deductions triggered by InventoryObserver.</p>
  </div>
  <button type="button" class="btn btn-primary" id="btn-open-inv-modal">+ Track stock</button>
</div>

<div class="card" style="margin-bottom:20px;">
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>Medication</th>
          <th>Patient</th>
          <th>Available</th>
          <th>Low-Stock Threshold</th>
          <th>Est. Days Left</th>
          <th>Refill Source</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="inventory-tbody">
        <tr><td colspan="7" style="text-align:center;color:var(--mk-text-secondary);">Loading inventory...</td></tr>
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <div class="card-header"><h2 class="card-title">Recent Inventory Transactions</h2></div>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr><th>Date</th><th>Medication</th><th>Type</th><th>Change</th><th>Balance</th><th>Notes</th></tr>
      </thead>
      <tbody id="inv-tx-tbody"></tbody>
    </table>
  </div>
</div>

<div class="modal-backdrop" id="modal-inventory">
  <div class="modal-dialog">
    <div class="modal-header">
      <h3 class="modal-title">Track Medication Stock</h3>
      <button type="button" class="modal-close" data-close-modal>&times;</button>
    </div>
    <form id="form-inventory">
      <div class="form-group">
        <label class="form-label" for="inv-med-id">Medication *</label>
        <select class="form-select" id="inv-med-id" required></select>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="inv-qty">Available quantity *</label>
          <input class="form-control" type="number" step="0.5" min="0" id="inv-qty" required value="30">
        </div>
        <div class="form-group">
          <label class="form-label" for="inv-threshold">Low-stock threshold</label>
          <input class="form-control" type="number" step="0.5" min="0" id="inv-threshold" value="10">
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="inv-unit">Unit</label>
          <input class="form-control" id="inv-unit" value="tablet">
        </div>
        <div class="form-group">
          <label class="form-label" for="inv-refill-date">Next refill date</label>
          <input class="form-control" type="date" id="inv-refill-date">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label" for="inv-source">Pharmacy / Refill source</label>
        <input class="form-control" id="inv-source" placeholder="e.g. Community Care Pharmacy">
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end;">
        <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
        <button type="submit" class="btn btn-primary">Save inventory</button>
      </div>
    </form>
  </div>
</div>
