<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$bid = active_branch_id();
$cur = setting('currency', 'SAR');

$todaySales   = q("SELECT COALESCE(SUM(total),0) t, COUNT(*) c FROM sales WHERE branch_id=? AND DATE(created_at)=CURDATE()", [$bid])->fetch();
$monthSales   = q("SELECT COALESCE(SUM(total),0) t FROM sales WHERE branch_id=? AND created_at >= DATE_FORMAT(NOW(),'%Y-%m-01')", [$bid])->fetch();
$lowStock     = q("SELECT COUNT(*) c FROM medicines WHERE branch_id=? AND active=1 AND stock_pills <= reorder_level", [$bid])->fetch()['c'];
$expSoon      = q("SELECT COUNT(*) c FROM medicines WHERE branch_id=? AND active=1 AND expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 90 DAY)", [$bid])->fetch()['c'];
$pendingHand  = q("SELECT COUNT(*) c, COALESCE(SUM(counted_amount),0) t FROM handovers WHERE branch_id=? AND status='pending'", [$bid])->fetch();
$myUnhanded   = q("SELECT COALESCE(SUM(total),0) t FROM sales WHERE branch_id=? AND cashier_id=? AND handover_id IS NULL", [$bid, $u['id']])->fetch()['t'];

$lowList = q("SELECT name, stock_pills, reorder_level, pills_per_box FROM medicines
              WHERE branch_id=? AND active=1 AND stock_pills <= reorder_level
              ORDER BY stock_pills ASC LIMIT 6", [$bid])->fetchAll();
$recentSales = q("SELECT s.invoice_no, s.total, s.created_at, u.full_name
                  FROM sales s JOIN users u ON u.id = s.cashier_id
                  WHERE s.branch_id=? ORDER BY s.id DESC LIMIT 6", [$bid])->fetchAll();

page_header('Dashboard');
?>
<div class="grid cols-4">
  <div class="card stat good">
    <div class="label">Sales today</div>
    <div class="value"><?= money($todaySales['t']) ?> <small class="muted" style="font-size:.6em"><?= e($cur) ?></small></div>
    <div class="sub"><?= (int)$todaySales['c'] ?> receipts</div>
  </div>
  <div class="card stat">
    <div class="label">Sales this month</div>
    <div class="value"><?= money($monthSales['t']) ?> <small class="muted" style="font-size:.6em"><?= e($cur) ?></small></div>
    <div class="sub">Month to date</div>
  </div>
  <div class="card stat <?= $lowStock ? 'warn' : '' ?>">
    <div class="label">Low stock items</div>
    <div class="value"><?= (int)$lowStock ?></div>
    <div class="sub">At or below reorder level</div>
  </div>
  <div class="card stat <?= $expSoon ? 'bad' : '' ?>">
    <div class="label">Expiring ≤ 90 days</div>
    <div class="value"><?= (int)$expSoon ?></div>
    <div class="sub">Check stock list</div>
  </div>
</div>

<?php if (has_perm('handover.create') && $myUnhanded > 0): ?>
  <div class="flash info mt">You are holding <strong class="mono"><?= money($myUnhanded) ?> <?= e($cur) ?></strong> in cash not yet handed over.
    <a href="handover.php">Hand over now →</a></div>
<?php endif; ?>
<?php if (has_perm('handover.confirm') && $pendingHand['c'] > 0): ?>
  <div class="flash info mt"><strong><?= (int)$pendingHand['c'] ?></strong> pending cash handover(s) totalling
    <strong class="mono"><?= money($pendingHand['t']) ?> <?= e($cur) ?></strong>.
    <a href="handover.php">Review →</a></div>
<?php endif; ?>

<div class="grid cols-2 mt">
  <div class="card">
    <table class="data">
      <caption style="text-align:left;padding:14px 14px 0"><h2>Recent sales</h2></caption>
      <thead><tr><th>Invoice</th><th>Cashier</th><th class="num">Total (<?= e($cur) ?>)</th><th>When</th></tr></thead>
      <tbody>
      <?php if (!$recentSales): ?>
        <tr><td colspan="4" class="muted center">No sales yet — open the point of sale to start.</td></tr>
      <?php endif; foreach ($recentSales as $s): ?>
        <tr>
          <td class="mono"><?= e($s['invoice_no']) ?></td>
          <td><?= e($s['full_name']) ?></td>
          <td class="num"><?= money($s['total']) ?></td>
          <td class="muted"><?= date('d M, H:i', strtotime($s['created_at'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="card">
    <table class="data">
      <caption style="text-align:left;padding:14px 14px 0"><h2>Low stock alerts</h2></caption>
      <thead><tr><th>Medicine</th><th class="num">Pills left</th><th class="num">Reorder at</th></tr></thead>
      <tbody>
      <?php if (!$lowList): ?>
        <tr><td colspan="3" class="muted center">All stock levels are healthy.</td></tr>
      <?php endif; foreach ($lowList as $m): ?>
        <tr>
          <td><?= e($m['name']) ?></td>
          <td class="num"><span class="badge <?= $m['stock_pills'] == 0 ? 'bad' : 'warn' ?>"><?= (int)$m['stock_pills'] ?></span></td>
          <td class="num"><?= (int)$m['reorder_level'] ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php page_footer();
