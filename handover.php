<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$bid = active_branch_id();
$cur = setting('currency', 'SAR');

$canCreate  = has_perm('handover.create');
$canConfirm = has_perm('handover.confirm');
if (!$canCreate && !$canConfirm) { require_perm('handover.create'); }

if (is_post()) {
    csrf_verify();
    $act = $_POST['action'] ?? '';

    if ($act === 'create' && $canCreate) {
        $pdo = db();
        $pdo->beginTransaction();
        // Everything this cashier sold that hasn't been handed over yet
        $expected = (float)q('SELECT COALESCE(SUM(total),0) t FROM sales
                              WHERE branch_id=? AND cashier_id=? AND handover_id IS NULL FOR UPDATE',
                             [$bid, $u['id']])->fetch()['t'];
        $counted = (float)$_POST['counted_amount'];
        q('INSERT INTO handovers (branch_id, cashier_id, expected_amount, counted_amount, note)
           VALUES (?,?,?,?,?)',
          [$bid, $u['id'], $expected, $counted, trim($_POST['note']) ?: null]);
        $hid = (int)$pdo->lastInsertId();
        q('UPDATE sales SET handover_id=? WHERE branch_id=? AND cashier_id=? AND handover_id IS NULL',
          [$hid, $bid, $u['id']]);
        $pdo->commit();
        log_audit('create', 'handover', $hid, ['expected' => $expected, 'counted' => $counted]);
        notify($bid, 'manager', "{$u['full_name']} submitted a cash handover of " . money($counted) . " $cur.", 'handover.php');
        flash('success', 'Handover submitted. A manager will confirm and collect the cash.');
        redirect('handover.php');
    }

    if ($act === 'confirm' && $canConfirm) {
        $id = (int)$_POST['id'];
        $h = q('SELECT * FROM handovers WHERE id=? AND branch_id=? AND status="pending"', [$id, $bid])->fetch();
        if ($h) {
            q('UPDATE handovers SET status="confirmed", manager_id=?, confirmed_at=NOW() WHERE id=?', [$u['id'], $id]);
            log_audit('confirm', 'handover', $id, ['amount' => $h['counted_amount']]);
            flash('success', 'Cash collected and handover confirmed.');
        }
        redirect('handover.php');
    }
    redirect('handover.php');
}

// Cashier: unhandled cash overview
$myExpected = $canCreate
    ? (float)q('SELECT COALESCE(SUM(total),0) t FROM sales WHERE branch_id=? AND cashier_id=? AND handover_id IS NULL',
               [$bid, $u['id']])->fetch()['t']
    : 0;
$mySalesCount = $canCreate
    ? (int)q('SELECT COUNT(*) c FROM sales WHERE branch_id=? AND cashier_id=? AND handover_id IS NULL',
             [$bid, $u['id']])->fetch()['c']
    : 0;

$where = 'h.branch_id = ?'; $params = [$bid];
if ($u['role'] === 'cashier') { $where .= ' AND h.cashier_id = ?'; $params[] = $u['id']; }
$rows = q("SELECT h.*, c.full_name cashier, m.full_name manager
           FROM handovers h
           JOIN users c ON c.id = h.cashier_id
           LEFT JOIN users m ON m.id = h.manager_id
           WHERE $where ORDER BY h.id DESC LIMIT 200", $params)->fetchAll();

page_header('Cash handover');
?>
<?php if ($canCreate): ?>
<div class="grid cols-2 mb">
  <div class="card pad">
    <h2>Hand over your cash drawer</h2>
    <p class="muted">System expects <strong class="mono"><?= money($myExpected) ?> <?= e($cur) ?></strong>
       from <?= $mySalesCount ?> receipt(s) since your last handover.</p>
    <form method="post" data-confirm="Submit this handover? Your receipts will be locked to it.">
      <?= csrf_field() ?><input type="hidden" name="action" value="create">
      <div class="form-grid">
        <div class="field"><label>Counted cash amount (<?= e($cur) ?>) *</label>
          <input type="number" name="counted_amount" step="0.01" min="0" required value="<?= money($myExpected) ?>"></div>
        <div class="field"><label>Note (e.g. shortage reason)</label><input type="text" name="note"></div>
      </div>
      <button class="btn" <?= $mySalesCount ? '' : 'disabled' ?>>Submit handover</button>
    </form>
  </div>
  <div class="card pad">
    <h2>How it works</h2>
    <p class="muted">When you submit, all of your un-handed receipts are attached to the handover and the amount goes to
       the manager as pending. The manager confirms after physically counting the cash — the confirmation is your proof of delivery,
       and both sides appear in the activity log.</p>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <table class="data">
    <thead><tr>
      <th>#</th><th>Cashier</th>
      <th class="num">Expected</th><th class="num">Counted</th><th class="num">Difference</th>
      <th>Note</th><th>Status</th><th>Collected by</th><th>Date</th>
      <?php if ($canConfirm): ?><th></th><?php endif; ?>
    </tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="10" class="muted center">No handovers yet.</td></tr><?php endif;
    foreach ($rows as $h): $diff = $h['counted_amount'] - $h['expected_amount']; ?>
      <tr>
        <td class="mono">HO-<?= str_pad((string)$h['id'], 4, '0', STR_PAD_LEFT) ?></td>
        <td><?= e($h['cashier']) ?></td>
        <td class="num"><?= money($h['expected_amount']) ?></td>
        <td class="num"><?= money($h['counted_amount']) ?></td>
        <td class="num">
          <span class="badge <?= abs($diff) < 0.005 ? 'ok' : ($diff < 0 ? 'bad' : 'warn') ?>">
            <?= ($diff >= 0 ? '+' : '') . money($diff) ?></span>
        </td>
        <td class="muted"><?= e($h['note']) ?></td>
        <td><?= $h['status'] === 'confirmed'
              ? '<span class="badge ok">confirmed</span>'
              : '<span class="badge warn">pending</span>' ?></td>
        <td><?= e($h['manager'] ?? '—') ?></td>
        <td class="muted"><?= date('d M, H:i', strtotime($h['created_at'])) ?></td>
        <?php if ($canConfirm): ?>
        <td>
          <?php if ($h['status'] === 'pending'): ?>
            <form method="post" data-confirm="Confirm you have physically received <?= money($h['counted_amount']) ?> <?= e($cur) ?>?">
              <?= csrf_field() ?><input type="hidden" name="action" value="confirm">
              <input type="hidden" name="id" value="<?= (int)$h['id'] ?>">
              <button class="btn sm">Confirm & collect</button>
            </form>
          <?php endif; ?>
        </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php page_footer();
