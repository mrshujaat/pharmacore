<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
require_perm('stock.view');
$bid = active_branch_id();
$cur = setting('currency', 'SAR');

$canAdd    = has_perm('stock.add');
$canEdit   = has_perm('stock.edit');
$canDelete = has_perm('stock.delete');
$canBc     = has_perm('stock.barcode');
$canManual = has_perm('stock.manual');

/* Barcode lookup for the "receive by scan" flow */
if (($_GET['api'] ?? '') === 'barcode' && $canBc) {
    $code = trim($_GET['code'] ?? '');
    $row = q('SELECT id, name, stock_pills, pills_per_box FROM medicines
              WHERE branch_id = ? AND barcode = ? AND active = 1 LIMIT 1', [$bid, $code])->fetch();
    json_out($row ?: ['not_found' => true, 'code' => $code]);
}

/* ---------- Actions ---------- */
if (is_post()) {
    csrf_verify();
    $act = $_POST['action'] ?? '';

    if ($act === 'create' && $canAdd) {
        if (!$canManual && empty($_POST['via_barcode'])) {
            flash('error', 'Manual stock entry is disabled for your role.'); redirect('stock.php');
        }
        q('INSERT INTO medicines (branch_id, name, generic_name, category, barcode, pills_per_box,
                                  price_per_pill, cost_per_pill, stock_pills, reorder_level, expiry_date)
           VALUES (?,?,?,?,?,?,?,?,?,?,?)',
          [$bid,
           trim($_POST['name']), trim($_POST['generic_name']) ?: null, trim($_POST['category']) ?: null,
           trim($_POST['barcode']) ?: null, max(1, (int)$_POST['pills_per_box']),
           (float)$_POST['price_per_pill'], (float)$_POST['cost_per_pill'],
           max(0, (int)$_POST['stock_pills']), max(0, (int)$_POST['reorder_level']),
           $_POST['expiry_date'] ?: null]);
        $newId = (int)db()->lastInsertId();
        log_audit('create', 'medicine', $newId, ['name' => $_POST['name'], 'pills' => (int)$_POST['stock_pills']]);
        flash('success', 'Medicine added to stock.');
        redirect('stock.php');
    }

    if ($act === 'receive' && $canAdd) {
        // quick restock (used by barcode receive)
        $id = (int)$_POST['id']; $pills = max(1, (int)$_POST['pills']);
        $med = q('SELECT * FROM medicines WHERE id = ? AND branch_id = ?', [$id, $bid])->fetch();
        if ($med) {
            q('UPDATE medicines SET stock_pills = stock_pills + ? WHERE id = ?', [$pills, $id]);
            log_audit('restock', 'medicine', $id, ['name' => $med['name'], 'added_pills' => $pills]);
            flash('success', "Added $pills pills to {$med['name']}.");
        }
        redirect('stock.php');
    }

    if ($act === 'update' && $canEdit) {
        $id = (int)$_POST['id'];
        $before = q('SELECT * FROM medicines WHERE id = ? AND branch_id = ?', [$id, $bid])->fetch();
        if ($before) {
            q('UPDATE medicines SET name=?, generic_name=?, category=?, barcode=?, pills_per_box=?,
               price_per_pill=?, cost_per_pill=?, stock_pills=?, reorder_level=?, expiry_date=? WHERE id=?',
              [trim($_POST['name']), trim($_POST['generic_name']) ?: null, trim($_POST['category']) ?: null,
               trim($_POST['barcode']) ?: null, max(1, (int)$_POST['pills_per_box']),
               (float)$_POST['price_per_pill'], (float)$_POST['cost_per_pill'],
               max(0, (int)$_POST['stock_pills']), max(0, (int)$_POST['reorder_level']),
               $_POST['expiry_date'] ?: null, $id]);
            log_audit('update', 'medicine', $id, ['name' => $_POST['name'], 'before_stock' => $before['stock_pills'], 'after_stock' => (int)$_POST['stock_pills']]);
            if ($u['role'] === 'stocker') {
                notify($bid, 'manager', "Stocker {$u['full_name']} edited \"{$before['name']}\".", 'logs.php');
            }
            flash('success', 'Medicine updated.');
        }
        redirect('stock.php');
    }

    if ($act === 'delete' && $canDelete) {
        $id = (int)$_POST['id'];
        $med = q('SELECT * FROM medicines WHERE id = ? AND branch_id = ?', [$id, $bid])->fetch();
        if ($med) {
            q('UPDATE medicines SET active = 0 WHERE id = ?', [$id]); // soft delete keeps sales history intact
            log_audit('delete', 'medicine', $id, ['name' => $med['name'], 'stock_at_delete' => $med['stock_pills']]);
            if ($u['role'] === 'stocker') {
                notify($bid, 'manager', "Stocker {$u['full_name']} deleted \"{$med['name']}\" from stock.", 'logs.php');
            }
            flash('success', 'Medicine removed from stock.');
        }
        redirect('stock.php');
    }

    flash('error', 'Action not permitted.');
    redirect('stock.php');
}

/* ---------- Listing ---------- */
$search = trim($_GET['q'] ?? '');
$params = [$bid];
$where = 'branch_id = ? AND active = 1';
if ($search !== '') {
    $where .= ' AND (name LIKE ? OR generic_name LIKE ? OR category LIKE ? OR barcode LIKE ?)';
    array_push($params, "%$search%", "%$search%", "%$search%", "%$search%");
}
$meds = q("SELECT * FROM medicines WHERE $where ORDER BY name LIMIT 500", $params)->fetchAll();

page_header('Stock');
?>
<div class="toolbar">
  <form method="get" style="display:flex;gap:10px">
    <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search stock…">
    <button class="btn ghost sm">Search</button>
  </form>
  <div class="spacer"></div>
  <?php if ($canAdd && $canBc): ?>
    <button class="btn ghost" data-modal="modalScan">⌁ Receive by barcode</button>
  <?php endif; ?>
  <?php if ($canAdd && $canManual): ?>
    <button class="btn" data-modal="modalNew">+ Add medicine</button>
  <?php endif; ?>
</div>

<div class="card">
  <table class="data">
    <thead><tr>
      <th>Medicine</th><th>Category</th><th>Barcode</th>
      <th class="num">Pills/box</th>
      <th class="num"><?= e($cur) ?>/pill</th><th class="num"><?= e($cur) ?>/box</th>
      <th class="num">Stock (pills)</th><th>Expiry</th><th></th>
    </tr></thead>
    <tbody>
    <?php if (!$meds): ?>
      <tr><td colspan="9" class="muted center">No medicines found. Add your first item to start selling.</td></tr>
    <?php endif; foreach ($meds as $m):
      $low = $m['stock_pills'] <= $m['reorder_level'];
      $expSoon = $m['expiry_date'] && strtotime($m['expiry_date']) < strtotime('+90 days'); ?>
      <tr>
        <td><strong><?= e($m['name']) ?></strong><br><small class="muted"><?= e($m['generic_name']) ?></small></td>
        <td><?= e($m['category']) ?></td>
        <td class="mono"><?= e($m['barcode']) ?></td>
        <td class="num"><?= (int)$m['pills_per_box'] ?></td>
        <td class="num"><?= money($m['price_per_pill']) ?></td>
        <td class="num"><?= money($m['price_per_pill'] * $m['pills_per_box']) ?></td>
        <td class="num">
          <span class="badge <?= $m['stock_pills'] == 0 ? 'bad' : ($low ? 'warn' : 'ok') ?>"><?= (int)$m['stock_pills'] ?></span>
        </td>
        <td><?= $m['expiry_date']
              ? '<span class="' . ($expSoon ? 'badge warn' : 'muted') . '">' . date('M Y', strtotime($m['expiry_date'])) . '</span>'
              : '<span class="muted">—</span>' ?></td>
        <td style="white-space:nowrap">
          <?php if ($canEdit): ?>
            <button class="btn ghost sm" data-modal="modalEdit<?= (int)$m['id'] ?>">Edit</button>
          <?php endif; ?>
          <?php if ($canDelete): ?>
            <form method="post" style="display:inline" data-confirm="Delete <?= e($m['name']) ?>? The manager will be notified.">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <button class="btn danger sm">Delete</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php
/* ---------- New medicine modal ---------- */
function medicine_form_fields(array $m = []): void { ?>
  <div class="form-grid">
    <div class="field full"><label>Name *</label>
      <input type="text" name="name" required value="<?= e($m['name'] ?? '') ?>"></div>
    <div class="field"><label>Generic name</label>
      <input type="text" name="generic_name" value="<?= e($m['generic_name'] ?? '') ?>"></div>
    <div class="field"><label>Category</label>
      <input type="text" name="category" value="<?= e($m['category'] ?? '') ?>" list="catlist"></div>
    <div class="field"><label>Barcode</label>
      <input type="text" name="barcode" class="mono" value="<?= e($m['barcode'] ?? '') ?>"></div>
    <div class="field"><label>Pills per box *</label>
      <input type="number" name="pills_per_box" min="1" required value="<?= e($m['pills_per_box'] ?? '1') ?>"></div>
    <div class="field"><label>Price per pill *</label>
      <input type="number" name="price_per_pill" min="0" step="0.01" required value="<?= e($m['price_per_pill'] ?? '') ?>"></div>
    <div class="field"><label>Cost per pill</label>
      <input type="number" name="cost_per_pill" min="0" step="0.01" value="<?= e($m['cost_per_pill'] ?? '0') ?>"></div>
    <div class="field"><label>Stock (pills) *</label>
      <input type="number" name="stock_pills" min="0" required value="<?= e($m['stock_pills'] ?? '0') ?>"></div>
    <div class="field"><label>Reorder level (pills)</label>
      <input type="number" name="reorder_level" min="0" value="<?= e($m['reorder_level'] ?? '50') ?>"></div>
    <div class="field"><label>Expiry date</label>
      <input type="date" name="expiry_date" value="<?= e($m['expiry_date'] ?? '') ?>"></div>
  </div>
<?php } ?>

<datalist id="catlist">
  <?php foreach (q('SELECT DISTINCT category FROM medicines WHERE branch_id = ? AND category IS NOT NULL', [$bid])->fetchAll() as $c): ?>
    <option value="<?= e($c['category']) ?>">
  <?php endforeach; ?>
</datalist>

<?php if ($canAdd && $canManual): ?>
<div class="modal-back" id="modalNew">
  <div class="modal">
    <h2>Add medicine</h2>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <?php medicine_form_fields() ?>
      <div class="actions">
        <button type="button" class="btn ghost" data-close>Cancel</button>
        <button class="btn">Save medicine</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php if ($canAdd && $canBc): ?>
<div class="modal-back" id="modalScan">
  <div class="modal">
    <h2>Receive stock by barcode</h2>
    <p class="muted">Scan a product barcode. If it exists, you can top up its pill count; if not, you'll be taken to the add form with the barcode pre-filled.</p>
    <div class="field"><label>Barcode</label>
      <input type="text" id="stockScanInput" class="mono" placeholder="⌁ Scan and press Enter…" autocomplete="off"></div>
    <div id="stockScanResult"></div>
  </div>
</div>
<script>
(() => {
  const inp = document.getElementById('stockScanInput');
  const out = document.getElementById('stockScanResult');
  const csrf = <?= json_encode(csrf_token()) ?>;
  const canManual = <?= json_encode((bool)$canManual) ?>;
  inp.addEventListener('keydown', async (e) => {
    if (e.key !== 'Enter') return;
    e.preventDefault();
    const code = inp.value.trim(); inp.value = '';
    if (!code) return;
    const r = await (await fetch('stock.php?api=barcode&code=' + encodeURIComponent(code))).json();
    if (r.not_found) {
      out.innerHTML = canManual
        ? `<div class="flash info">No product with this barcode yet.</div>`
        : `<div class="flash error">Unknown barcode, and manual entry is disabled for your role.</div>`;
      if (canManual) {
        document.getElementById('modalScan').classList.remove('open');
        document.getElementById('modalNew').classList.add('open');
        document.querySelector('#modalNew input[name=barcode]').value = code;
        document.querySelector('#modalNew input[name=name]').focus();
      }
      return;
    }
    out.innerHTML = `
      <div class="flash success">${r.name} — ${r.stock_pills} pills currently in stock.</div>
      <form method="post">
        <input type="hidden" name="csrf_token" value="${csrf}">
        <input type="hidden" name="action" value="receive">
        <input type="hidden" name="id" value="${r.id}">
        <div class="field"><label>Pills to add (1 box = ${r.pills_per_box} pills)</label>
          <input type="number" name="pills" min="1" value="${r.pills_per_box}" required></div>
        <button class="btn">Add to stock</button>
      </form>`;
  });
  document.querySelector('[data-modal=modalScan]')?.addEventListener('click', () => setTimeout(() => inp.focus(), 60));
})();
</script>
<?php endif; ?>

<?php if ($canEdit): foreach ($meds as $m): ?>
<div class="modal-back" id="modalEdit<?= (int)$m['id'] ?>">
  <div class="modal">
    <h2>Edit — <?= e($m['name']) ?></h2>
    <?php if ($u['role'] === 'stocker'): ?>
      <p class="muted" style="margin-top:-8px">Edits made by stockers notify the branch manager.</p>
    <?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
      <?php medicine_form_fields($m) ?>
      <div class="actions">
        <button type="button" class="btn ghost" data-close>Cancel</button>
        <button class="btn">Save changes</button>
      </div>
    </form>
  </div>
</div>
<?php endforeach; endif; ?>

<?php page_footer();
