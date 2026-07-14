<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
if (!is_super()) { http_response_code(403); die('Super admin only.'); }

if (is_post()) {
    csrf_verify();
    $act = $_POST['action'] ?? '';

    if ($act === 'create') {
        $type = $_POST['type'] === 'limited' ? 'limited' : 'full';
        q('INSERT INTO branches (name, type, address, phone) VALUES (?,?,?,?)',
          [trim($_POST['name']), $type, trim($_POST['address']) ?: null, trim($_POST['phone']) ?: null]);
        $id = (int)db()->lastInsertId();
        log_audit('create', 'branch', $id, ['name' => $_POST['name'], 'type' => $type], $id);
        flash('success', 'Branch created. Add users to it from the Users page while it is selected.');
    }

    if ($act === 'update') {
        $id = (int)$_POST['id'];
        $before = q('SELECT * FROM branches WHERE id=?', [$id])->fetch();
        if ($before) {
            $type = $_POST['type'] === 'limited' ? 'limited' : 'full';
            q('UPDATE branches SET name=?, type=?, address=?, phone=?, active=? WHERE id=?',
              [trim($_POST['name']), $type, trim($_POST['address']) ?: null,
               trim($_POST['phone']) ?: null, isset($_POST['active']) ? 1 : 0, $id]);
            log_audit('update', 'branch', $id, [
                'name' => ['from' => $before['name'], 'to' => $_POST['name']],
                'type' => ['from' => $before['type'], 'to' => $type],
            ], $id);
            flash('success', 'Branch updated.');
        }
    }

    if ($act === 'delete') {
        $id = (int)$_POST['id'];
        $b = q('SELECT * FROM branches WHERE id=?', [$id])->fetch();
        $count = (int)q('SELECT COUNT(*) c FROM branches WHERE active=1')->fetch()['c'];
        if ($b && $count > 1) {
            q('DELETE FROM branches WHERE id=?', [$id]); // cascades stock/sales/etc. of that branch
            log_audit('delete', 'branch', $id, ['name' => $b['name']], null);
            unset($_SESSION['active_branch']);
            flash('success', 'Branch and all of its data deleted.');
        } else {
            flash('error', 'You cannot delete the last active branch.');
        }
    }
    redirect('branches.php');
}

$rows = q('SELECT b.*,
             (SELECT COUNT(*) FROM users x WHERE x.branch_id=b.id AND x.is_shadow=0) users,
             (SELECT COUNT(*) FROM medicines m WHERE m.branch_id=b.id AND m.active=1) meds,
             (SELECT COALESCE(SUM(total),0) FROM sales s WHERE s.branch_id=b.id) revenue
           FROM branches b ORDER BY b.id')->fetchAll();
$cur = setting('currency', 'SAR');

page_header('Branches');
?>
<div class="toolbar">
  <span class="muted"><strong>Full</strong> branches run every module. <strong>Limited</strong> branches run sales + stock only
    (no customers, prescriptions or insights).</span>
  <div class="spacer"></div>
  <button class="btn" data-modal="modalNew">+ New branch</button>
</div>

<div class="card">
  <table class="data">
    <thead><tr><th>Branch</th><th>Type</th><th>Contact</th><th class="num">Users</th><th class="num">Medicines</th>
      <th class="num">Lifetime revenue (<?= e($cur) ?>)</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $b): ?>
      <tr>
        <td><strong><?= e($b['name']) ?></strong><br><small class="muted"><?= e($b['address']) ?></small></td>
        <td><span class="badge <?= $b['type'] === 'full' ? 'ok' : 'warn' ?>"><?= e($b['type']) ?></span></td>
        <td class="mono"><?= e($b['phone']) ?></td>
        <td class="num"><?= (int)$b['users'] ?></td>
        <td class="num"><?= (int)$b['meds'] ?></td>
        <td class="num"><?= money($b['revenue']) ?></td>
        <td><?= $b['active'] ? '<span class="badge ok">active</span>' : '<span class="badge bad">inactive</span>' ?></td>
        <td style="white-space:nowrap">
          <button class="btn ghost sm" data-modal="modalEdit<?= (int)$b['id'] ?>">Edit</button>
          <form method="post" style="display:inline"
                data-confirm="PERMANENTLY delete '<?= e($b['name']) ?>' including all of its stock, sales, users and history? This cannot be undone.">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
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
    <h2>New branch</h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="create">
      <div class="form-grid">
        <div class="field full"><label>Branch name *</label><input type="text" name="name" required></div>
        <div class="field"><label>Type</label>
          <select name="type">
            <option value="full">Full pharmacy — all features</option>
            <option value="limited">Limited — sales & stock only</option>
          </select></div>
        <div class="field"><label>Phone</label><input type="text" name="phone"></div>
        <div class="field full"><label>Address</label><input type="text" name="address"></div>
      </div>
      <div class="actions">
        <button type="button" class="btn ghost" data-close>Cancel</button>
        <button class="btn">Create branch</button>
      </div>
    </form>
  </div>
</div>

<?php foreach ($rows as $b): ?>
<div class="modal-back" id="modalEdit<?= (int)$b['id'] ?>">
  <div class="modal">
    <h2>Edit — <?= e($b['name']) ?></h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="update">
      <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
      <div class="form-grid">
        <div class="field full"><label>Branch name *</label><input type="text" name="name" required value="<?= e($b['name']) ?>"></div>
        <div class="field"><label>Type</label>
          <select name="type">
            <option value="full" <?= $b['type'] === 'full' ? 'selected' : '' ?>>Full pharmacy — all features</option>
            <option value="limited" <?= $b['type'] === 'limited' ? 'selected' : '' ?>>Limited — sales & stock only</option>
          </select></div>
        <div class="field"><label>Phone</label><input type="text" name="phone" value="<?= e($b['phone']) ?>"></div>
        <div class="field full"><label>Address</label><input type="text" name="address" value="<?= e($b['address']) ?>"></div>
        <div class="field">
          <label class="switch"><input type="checkbox" name="active" <?= $b['active'] ? 'checked' : '' ?>><span class="track"></span></label>
          <span style="margin-left:8px">Active</span>
        </div>
      </div>
      <div class="actions">
        <button type="button" class="btn ghost" data-close>Cancel</button>
        <button class="btn">Save changes</button>
      </div>
    </form>
  </div>
</div>
<?php endforeach; ?>
<?php page_footer();
