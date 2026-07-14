<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
require_perm('sales.view');
$bid = active_branch_id();
$cur = setting('currency', 'SAR');

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-7 days'));
$to   = $_GET['to']   ?? date('Y-m-d');

$params = [$bid, $from, $to];
$where = "s.branch_id = ? AND DATE(s.created_at) BETWEEN ? AND ?";
// Cashiers only see their own sales; managers & super admin see all.
if ($u['role'] === 'cashier') { $where .= " AND s.cashier_id = ?"; $params[] = $u['id']; }

$rows = q("SELECT s.*, u.full_name cashier, c.name customer
           FROM sales s
           JOIN users u ON u.id = s.cashier_id
           LEFT JOIN customers c ON c.id = s.customer_id
           WHERE $where ORDER BY s.id DESC LIMIT 500", $params)->fetchAll();
$sum = array_sum(array_column($rows, 'total'));

page_header('Sales');
?>
<form class="toolbar" method="get">
  <label style="margin:0">From</label><input type="date" name="from" value="<?= e($from) ?>" style="width:auto">
  <label style="margin:0">To</label><input type="date" name="to" value="<?= e($to) ?>" style="width:auto">
  <button class="btn ghost sm">Filter</button>
  <div class="spacer"></div>
  <span class="muted">Total: <strong class="mono"><?= money($sum) ?> <?= e($cur) ?></strong> · <?= count($rows) ?> receipts</span>
</form>

<div class="card">
  <table class="data">
    <thead><tr>
      <th>Invoice</th><th>Cashier</th><th>Customer</th>
      <th class="num">Subtotal</th><th class="num">Discount</th><th class="num">Total (<?= e($cur) ?>)</th>
      <th>Handover</th><th>Date</th><th></th>
    </tr></thead>
    <tbody>
    <?php if (!$rows): ?>
      <tr><td colspan="9" class="muted center">No sales in this period.</td></tr>
    <?php endif; foreach ($rows as $s): ?>
      <tr>
        <td class="mono"><?= e($s['invoice_no']) ?></td>
        <td><?= e($s['cashier']) ?></td>
        <td><?= e($s['customer'] ?? 'Walk-in') ?></td>
        <td class="num"><?= money($s['subtotal']) ?></td>
        <td class="num"><?= money($s['discount']) ?></td>
        <td class="num"><strong><?= money($s['total']) ?></strong></td>
        <td><?= $s['handover_id']
              ? '<span class="badge ok">handed over</span>'
              : '<span class="badge gray">with cashier</span>' ?></td>
        <td class="muted"><?= date('d M Y, H:i', strtotime($s['created_at'])) ?></td>
        <td><a class="btn ghost sm" href="receipt.php?id=<?= (int)$s['id'] ?>">Receipt</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php page_footer();
