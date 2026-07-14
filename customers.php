<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
require_perm('customers.manage');
$bid = active_branch_id();

if (is_post()) {
    csrf_verify();
    $act = $_POST['action'] ?? '';
    if ($act === 'create') {
        q('INSERT INTO customers (branch_id, name, phone, notes) VALUES (?,?,?,?)',
          [$bid, trim($_POST['name']), trim($_POST['phone']) ?: null, trim($_POST['notes']) ?: null]);
        log_audit('create', 'customer', (int)db()->lastInsertId(), ['name' => $_POST['name']]);
        flash('success', 'Customer added.');
    } elseif ($act === 'update') {
        $id = (int)$_POST['id'];
        q('UPDATE customers SET name=?, phone=?, notes=? WHERE id=? AND branch_id=?',
          [trim($_POST['name']), trim($_POST['phone']) ?: null, trim($_POST['notes']) ?: null, $id, $bid]);
        log_audit('update', 'customer', $id, ['name' => $_POST['name']]);
        flash('success', 'Customer updated.');
    } elseif ($act === 'delete') {
        $id = (int)$_POST['id'];
        $c = q('SELECT name FROM customers WHERE id=? AND branch_id=?', [$id, $bid])->fetch();
        if ($c) {
            q('DELETE FROM customers WHERE id=? AND branch_id=?', [$id, $bid]);
            log_audit('delete', 'customer', $id, ['name' => $c['name']]);
            flash('success', 'Customer deleted (their prescriptions were removed too).');
        }
    }
    redirect('customers.php');
}

$search = trim($_GET['q'] ?? '');
$params = [$bid];
$where = 'c.branch_id = ?';
if ($search !== '') { $where .= ' AND (c.name LIKE ? OR c.phone LIKE ?)'; array_push($params, "%$search%", "%$search%"); }
$rows = q("SELECT c.*, (SELECT COUNT(*) FROM prescriptions p WHERE p.customer_id = c.id) rx,
                  (SELECT COUNT(*) FROM sales s WHERE s.customer_id = c.id) purchases
           FROM customers c WHERE $where ORDER BY c.name LIMIT 300", $params)->fetchAll();

page_header('Customers');
?>
<div class="toolbar">
  <form method="get" style="display:flex;gap:10px">
    <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search name or phone…">
    <button class="btn ghost sm">Search</button>
  </form>
  <div class="spacer"></div>
  <button class="btn" data-modal="modalNew">+ Add customer</button>
</div>

<div class="card">
  <table class="data">
    <thead><tr><th>Name</th><th>Phone</th><th>Notes</th><th class="num">Prescriptions</th><th class="num">Purchases</th><th></th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted center">No customers yet.</td></tr><?php endif;
    foreach ($rows as $c): ?>
      <tr>
        <td><strong><?= e($c['name']) ?></strong></td>
        <td class="mono"><?= e($c['phone']) ?></td>
        <td class="muted"><?= e($c['notes']) ?></td>
        <td class="num"><a href="prescriptions.php?customer=<?= (int)$c['id'] ?>"><?= (int)$c['rx'] ?></a></td>
        <td class="num"><?= (int)$c['purchases'] ?></td>
        <td style="white-space:nowrap">
          <button class="btn ghost sm" data-modal="modalEdit<?= (int)$c['id'] ?>">Edit</button>
          <form method="post" style="display:inline" data-confirm="Delete <?= e($c['name']) ?> and their saved prescriptions?">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <button class="btn danger sm">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="modal-back" id="modalNew">
  <div class="modal">
    <h2>Add customer</h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="create">
      <div class="field"><label>Full name *</label><input type="text" name="name" required></div>
      <div class="field"><label>Phone</label><input type="text" name="phone"></div>
      <div class="field"><label>Notes (allergies, conditions…)</label><textarea name="notes" rows="3"></textarea></div>
      <div class="actions">
        <button type="button" class="btn ghost" data-close>Cancel</button>
        <button class="btn">Save customer</button>
      </div>
    </form>
  </div>
</div>

<?php foreach ($rows as $c): ?>
<div class="modal-back" id="modalEdit<?= (int)$c['id'] ?>">
  <div class="modal">
    <h2>Edit — <?= e($c['name']) ?></h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="update">
      <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
      <div class="field"><label>Full name *</label><input type="text" name="name" required value="<?= e($c['name']) ?>"></div>
      <div class="field"><label>Phone</label><input type="text" name="phone" value="<?= e($c['phone']) ?>"></div>
      <div class="field"><label>Notes</label><textarea name="notes" rows="3"><?= e($c['notes']) ?></textarea></div>
      <div class="actions">
        <button type="button" class="btn ghost" data-close>Cancel</button>
        <button class="btn">Save changes</button>
      </div>
    </form>
  </div>
</div>
<?php endforeach; ?>
<?php page_footer();
