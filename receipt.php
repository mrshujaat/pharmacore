<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
require_perm('sales.view');
$bid = active_branch_id();
$cur = setting('currency', 'SAR');

$id = (int)($_GET['id'] ?? 0);
$sale = q("SELECT s.*, u.full_name cashier, c.name customer
           FROM sales s JOIN users u ON u.id = s.cashier_id
           LEFT JOIN customers c ON c.id = s.customer_id
           WHERE s.id = ? AND s.branch_id = ?", [$id, $bid])->fetch();
if (!$sale) { flash('error', 'Receipt not found on this branch.'); redirect('sales.php'); }
if ($u['role'] === 'cashier' && (int)$sale['cashier_id'] !== (int)$u['id']) {
    flash('error', 'You can only open your own receipts.'); redirect('sales.php');
}
$items = q('SELECT * FROM sale_items WHERE sale_id = ?', [$id])->fetchAll();
$branch = get_branch($bid);

page_header('Receipt ' . $sale['invoice_no']);
?>
<div class="toolbar">
  <a class="btn ghost sm" href="sales.php">← Back to sales</a>
  <button class="btn sm" onclick="window.print()">Print receipt</button>
</div>

<div class="receipt-paper">
  <h2><?= e(strtoupper(setting('pharmacy_name', APP_NAME))) ?></h2>
  <div class="c muted"><?= e($branch['name']) ?></div>
  <?php if ($branch['address']): ?><div class="c muted"><?= e($branch['address']) ?></div><?php endif; ?>
  <?php if ($branch['phone']): ?><div class="c muted"><?= e($branch['phone']) ?></div><?php endif; ?>
  <hr class="rc-sep">
  <div class="ln"><span>Invoice</span><span><?= e($sale['invoice_no']) ?></span></div>
  <div class="ln"><span>Date</span><span><?= date('d/m/Y H:i', strtotime($sale['created_at'])) ?></span></div>
  <div class="ln"><span>Cashier</span><span><?= e($sale['cashier']) ?></span></div>
  <div class="ln"><span>Customer</span><span><?= e($sale['customer'] ?? 'Walk-in') ?></span></div>
  <hr class="rc-sep">
  <?php foreach ($items as $it): ?>
    <div class="ln"><span><?= e($it['name_snapshot']) ?></span></div>
    <div class="ln muted">
      <span>&nbsp;&nbsp;<?= (int)$it['qty'] ?> <?= e($it['unit']) ?><?= $it['qty'] > 1 ? 's' : '' ?>
        (<?= (int)$it['pills_total'] ?> pills) × <?= money($it['unit_price']) ?></span>
      <span><?= money($it['line_total']) ?></span>
    </div>
  <?php endforeach; ?>
  <hr class="rc-sep">
  <div class="ln"><span>Subtotal</span><span><?= money($sale['subtotal']) ?></span></div>
  <div class="ln"><span>Discount</span><span>-<?= money($sale['discount']) ?></span></div>
  <div class="ln" style="font-size:15px;font-weight:600">
    <span>TOTAL <?= e($cur) ?></span><span><?= money($sale['total']) ?></span></div>
  <hr class="rc-sep">
  <div class="ln"><span>Cash</span><span><?= money($sale['cash_received']) ?></span></div>
  <div class="ln"><span>Change</span><span><?= money($sale['change_due']) ?></span></div>
  <hr class="rc-sep">
  <div class="c"><?= e(setting('receipt_footer')) ?></div>
  <div class="c muted">*** <?= e($sale['invoice_no']) ?> ***</div>
</div>

<?php if (!empty($_GET['print'])): ?>
<script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
<?php endif; ?>
<?php page_footer();
