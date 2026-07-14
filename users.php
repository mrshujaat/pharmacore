<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
require_perm('users.manage');
$bid = active_branch_id();

$assignableRoles = ['manager', 'cashier', 'stocker'];

if (is_post()) {
    csrf_verify();
    $act = $_POST['action'] ?? '';

    if ($act === 'create') {
        $role = in_array($_POST['role'], $assignableRoles, true) ? $_POST['role'] : 'cashier';
        $username = trim($_POST['username']);
        if (q('SELECT id FROM users WHERE username=?', [$username])->fetch()) {
            flash('error', 'That username is already taken.');
        } elseif (strlen($_POST['password']) < 8) {
            flash('error', 'Password must be at least 8 characters.');
        } else {
            q('INSERT INTO users (branch_id, username, password_hash, full_name, role)
               VALUES (?,?,?,?,?)',
              [$bid, $username, password_hash($_POST['password'], PASSWORD_DEFAULT),
               trim($_POST['full_name']), $role]);
            log_audit('create', 'user', (int)db()->lastInsertId(), ['username' => $username, 'role' => $role]);
            flash('success', 'User created.');
        }
    }

    if ($act === 'update') {
        $id = (int)$_POST['id'];
        $target = q('SELECT * FROM users WHERE id=? AND branch_id=? AND is_shadow=0', [$id, $bid])->fetch();
        if ($target) {
            $role = in_array($_POST['role'], $assignableRoles, true) ? $_POST['role'] : $target['role'];
            q('UPDATE users SET full_name=?, role=?, active=? WHERE id=?',
              [trim($_POST['full_name']), $role, isset($_POST['active']) ? 1 : 0, $id]);
            if (!empty($_POST['password'])) {
                if (strlen($_POST['password']) < 8) {
                    flash('error', 'Password not changed — must be at least 8 characters.');
                    redirect('users.php');
                }
                q('UPDATE users SET password_hash=?, failed_logins=0, locked_until=NULL WHERE id=?',
                  [password_hash($_POST['password'], PASSWORD_DEFAULT), $id]);
            }
            log_audit('update', 'user', $id, ['username' => $target['username'], 'role' => $role, 'active' => isset($_POST['active'])]);
            flash('success', 'User updated.');
        }
    }

    if ($act === 'delete') {
        $id = (int)$_POST['id'];
        $target = q('SELECT * FROM users WHERE id=? AND branch_id=? AND is_shadow=0', [$id, $bid])->fetch();
        if ($target && $id !== (int)$u['id']) {
            q('UPDATE users SET active=0 WHERE id=?', [$id]); // deactivate, keep sales history references
            log_audit('delete', 'user', $id, ['username' => $target['username']]);
            flash('success', 'User deactivated.');
        }
    }
    redirect('users.php');
}

// Shadow super admin never appears here.
$rows = q('SELECT * FROM users WHERE branch_id=? AND is_shadow=0 ORDER BY role, full_name', [$bid])->fetchAll();

page_header('Users');
?>
<div class="toolbar">
  <span class="muted">Users on <strong><?= e(get_branch($bid)['name']) ?></strong></span>
  <div class="spacer"></div>
  <button class="btn" data-modal="modalNew">+ Add user</button>
</div>

<div class="card">
  <table class="data">
    <thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th><th>Created</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><strong><?= e($r['full_name']) ?></strong></td>
        <td class="mono"><?= e($r['username']) ?></td>
        <td><span class="badge gray"><?= e($r['role']) ?></span></td>
        <td><?= $r['active'] ? '<span class="badge ok">active</span>' : '<span class="badge bad">inactive</span>' ?></td>
        <td class="muted"><?= date('d M Y', strtotime($r['created_at'])) ?></td>
        <td style="white-space:nowrap">
          <button class="btn ghost sm" data-modal="modalEdit<?= (int)$r['id'] ?>">Edit</button>
          <?php if ((int)$r['id'] !== (int)$u['id']): ?>
          <form method="post" style="display:inline" data-confirm="Deactivate <?= e($r['full_name']) ?>? They will no longer be able to sign in.">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <button class="btn danger sm">Deactivate</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="modal-back" id="modalNew">
  <div class="modal">
    <h2>Add user</h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="create">
      <div class="form-grid">
        <div class="field"><label>Full name *</label><input type="text" name="full_name" required></div>
        <div class="field"><label>Username *</label><input type="text" name="username" required class="mono"></div>
        <div class="field"><label>Password * (min 8 chars)</label><input type="password" name="password" required minlength="8"></div>
        <div class="field"><label>Role *</label>
          <select name="role">
            <option value="cashier">Cashier — sales & cash</option>
            <option value="stocker">Stocker — manage stock</option>
            <option value="manager">Manager — full branch access</option>
          </select></div>
      </div>
      <div class="actions">
        <button type="button" class="btn ghost" data-close>Cancel</button>
        <button class="btn">Create user</button>
      </div>
    </form>
  </div>
</div>

<?php foreach ($rows as $r): ?>
<div class="modal-back" id="modalEdit<?= (int)$r['id'] ?>">
  <div class="modal">
    <h2>Edit — <?= e($r['full_name']) ?></h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="update">
      <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <div class="form-grid">
        <div class="field"><label>Full name *</label><input type="text" name="full_name" required value="<?= e($r['full_name']) ?>"></div>
        <div class="field"><label>Role</label>
          <select name="role">
            <?php foreach ($assignableRoles as $ro): ?>
              <option value="<?= $ro ?>" <?= $r['role'] === $ro ? 'selected' : '' ?>><?= ucfirst($ro) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="field"><label>New password (leave blank to keep)</label><input type="password" name="password" minlength="8"></div>
        <div class="field" style="align-self:end">
          <label class="switch"><input type="checkbox" name="active" <?= $r['active'] ? 'checked' : '' ?>><span class="track"></span></label>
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
