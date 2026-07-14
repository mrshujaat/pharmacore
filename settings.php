<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
require_perm('settings.manage');
$bid = active_branch_id();
$branch = get_branch($bid);

if (is_post()) {
    csrf_verify();
    $act = $_POST['action'] ?? '';

    if ($act === 'perms') {
        $roles = ['manager', 'cashier', 'stocker'];
        $changed = [];
        foreach (perm_catalog() as $key => $meta) {
            foreach ($roles as $role) {
                $enabled = isset($_POST['perm'][$role][$key]) ? 1 : 0;
                $default = role_default($role, $key) ? 1 : 0;
                $existing = q('SELECT id, enabled FROM role_permissions WHERE branch_id=? AND role=? AND perm_key=?',
                              [$bid, $role, $key])->fetch();
                if ($enabled === $default) {
                    // matches default — remove any override
                    if ($existing) {
                        q('DELETE FROM role_permissions WHERE id=?', [$existing['id']]);
                        $changed[] = "$role.$key→default";
                    }
                } else {
                    if (!$existing) {
                        q('INSERT INTO role_permissions (branch_id, role, perm_key, enabled) VALUES (?,?,?,?)',
                          [$bid, $role, $key, $enabled]);
                        $changed[] = "$role.$key=$enabled";
                    } elseif ((int)$existing['enabled'] !== $enabled) {
                        q('UPDATE role_permissions SET enabled=? WHERE id=?', [$enabled, $existing['id']]);
                        $changed[] = "$role.$key=$enabled";
                    }
                }
            }
        }
        log_audit('update', 'permissions', null, ['changes' => $changed ?: 'none'], $bid);
        flash('success', $changed ? 'Permissions updated for this branch.' : 'No permission changes.');
        redirect('settings.php');
    }

    if ($act === 'globals') {
        if (!is_super() && !has_perm('settings.manage')) { flash('error', 'Not permitted.'); redirect('settings.php'); }
        foreach (['pharmacy_name', 'currency', 'receipt_footer'] as $k) {
            if (isset($_POST[$k])) {
                q('INSERT INTO settings (skey, svalue) VALUES (?,?) ON DUPLICATE KEY UPDATE svalue=VALUES(svalue)',
                  [$k, trim($_POST[$k])]);
            }
        }
        log_audit('update', 'settings', null, ['keys' => ['pharmacy_name', 'currency', 'receipt_footer']]);
        flash('success', 'Global settings saved.');
        redirect('settings.php');
    }
    redirect('settings.php');
}

/* Effective (override or default) value per role/key for rendering */
$overrides = [];
foreach (q('SELECT role, perm_key, enabled FROM role_permissions WHERE branch_id=?', [$bid])->fetchAll() as $r) {
    $overrides[$r['role'] . '|' . $r['perm_key']] = (bool)$r['enabled'];
}
function eff(array $ov, string $role, string $key): bool {
    return $ov[$role . '|' . $key] ?? role_default($role, $key);
}
$blocked = $branch['type'] === 'limited' ? limited_branch_blocked() : [];

page_header('Settings');
?>
<div class="grid cols-2" style="grid-template-columns: 1.6fr 1fr; align-items:start">
  <div class="card pad">
    <h2>Role permissions — <?= e($branch['name']) ?></h2>
    <p class="muted">Toggle what each role can do on this branch. This is also where you enable or disable
      <strong>barcode</strong> vs <strong>manual entry</strong> for the POS and for stock intake.
      Changes apply immediately; super admins always have every permission.</p>
    <?php if ($blocked): ?>
      <div class="flash info">This is a <strong>limited</strong> branch: customers, prescriptions and insights are disabled at branch level regardless of toggles.</div>
    <?php endif; ?>

    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="perms">
      <table class="data perm-table">
        <thead><tr><th>Permission</th><th class="center">Manager</th><th class="center">Cashier</th><th class="center">Stocker</th></tr></thead>
        <tbody>
        <?php foreach (perm_catalog() as $key => $meta): $isBlocked = in_array($key, $blocked, true); ?>
          <tr <?= $isBlocked ? 'style="opacity:.45"' : '' ?>>
            <td><?= e($meta[0]) ?><br><small class="muted mono"><?= e($key) ?></small></td>
            <?php foreach (['manager', 'cashier', 'stocker'] as $role): ?>
              <td class="center">
                <label class="switch">
                  <input type="checkbox" name="perm[<?= $role ?>][<?= e($key) ?>]"
                         <?= eff($overrides, $role, $key) ? 'checked' : '' ?> <?= $isBlocked ? 'disabled' : '' ?>>
                  <span class="track"></span>
                </label>
              </td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <div class="actions mt"><button class="btn">Save permissions</button></div>
    </form>
  </div>

  <div>
    <div class="card pad">
      <h2>Global settings</h2>
      <p class="muted">Apply to every branch.</p>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="globals">
        <div class="field"><label>Pharmacy name</label>
          <input type="text" name="pharmacy_name" value="<?= e(setting('pharmacy_name')) ?>"></div>
        <div class="field"><label>Currency code</label>
          <input type="text" name="currency" value="<?= e(setting('currency')) ?>" class="mono" maxlength="8"></div>
        <div class="field"><label>Receipt footer message</label>
          <input type="text" name="receipt_footer" value="<?= e(setting('receipt_footer')) ?>"></div>
        <button class="btn">Save settings</button>
      </form>
    </div>

    <div class="card pad mt">
      <h2>Quick reference</h2>
      <p class="muted" style="margin-bottom:6px"><strong>POS barcode / manual</strong> — <code>pos.barcode</code>, <code>pos.manual</code></p>
      <p class="muted" style="margin-bottom:6px"><strong>Stock barcode / manual</strong> — <code>stock.barcode</code>, <code>stock.manual</code></p>
      <p class="muted" style="margin-bottom:0">Turning both off for a role removes that entry method entirely for them.</p>
    </div>
  </div>
</div>
<?php page_footer();
