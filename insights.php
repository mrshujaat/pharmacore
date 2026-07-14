<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
require_perm('insights.view');
$bid = active_branch_id();
$cur = setting('currency', 'SAR');

$days = (int)($_GET['days'] ?? 30);
if (!in_array($days, [7, 30, 90], true)) $days = 30;

/* Sales per day */
$daily = q("SELECT DATE(created_at) d, SUM(total) t, COUNT(*) c
            FROM sales WHERE branch_id=? AND created_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
            GROUP BY DATE(created_at) ORDER BY d", [$bid, $days])->fetchAll();
$dailyMap = array_column($daily, null, 'd');
$labels = []; $revenue = []; $counts = [];
for ($i = $days - 1; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $labels[]  = date('d M', strtotime($d));
    $revenue[] = round((float)($dailyMap[$d]['t'] ?? 0), 2);
    $counts[]  = (int)($dailyMap[$d]['c'] ?? 0);
}

/* Top products by revenue + estimated profit (uses cost_per_pill snapshot from medicines) */
$top = q("SELECT si.name_snapshot name, SUM(si.line_total) rev, SUM(si.pills_total) pills,
                 SUM(si.line_total - (si.pills_total * COALESCE(m.cost_per_pill, 0))) profit
          FROM sale_items si
          JOIN sales s ON s.id = si.sale_id
          LEFT JOIN medicines m ON m.id = si.medicine_id
          WHERE s.branch_id=? AND s.created_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
          GROUP BY si.name_snapshot ORDER BY rev DESC LIMIT 10", [$bid, $days])->fetchAll();

/* Category split */
$cats = q("SELECT COALESCE(m.category,'Uncategorised') cat, SUM(si.line_total) rev
           FROM sale_items si
           JOIN sales s ON s.id = si.sale_id
           LEFT JOIN medicines m ON m.id = si.medicine_id
           WHERE s.branch_id=? AND s.created_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
           GROUP BY cat ORDER BY rev DESC LIMIT 8", [$bid, $days])->fetchAll();

/* Headline numbers */
$sum = q("SELECT COALESCE(SUM(total),0) t, COUNT(*) c, COALESCE(AVG(total),0) a
          FROM sales WHERE branch_id=? AND created_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)", [$bid, $days])->fetch();
$profitTotal = array_sum(array_column($top, 'profit'));
$byCashier = q("SELECT u.full_name, SUM(s.total) t, COUNT(*) c
                FROM sales s JOIN users u ON u.id=s.cashier_id
                WHERE s.branch_id=? AND s.created_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
                GROUP BY s.cashier_id ORDER BY t DESC", [$bid, $days])->fetchAll();

page_header('Insights');
?>
<div class="toolbar">
  <?php foreach ([7, 30, 90] as $d): ?>
    <a class="btn <?= $days === $d ? '' : 'ghost' ?> sm" href="insights.php?days=<?= $d ?>">Last <?= $d ?> days</a>
  <?php endforeach; ?>
</div>

<div class="grid cols-4">
  <div class="card stat good">
    <div class="label">Revenue</div>
    <div class="value"><?= money($sum['t']) ?></div>
    <div class="sub"><?= e($cur) ?> · last <?= $days ?> days</div>
  </div>
  <div class="card stat">
    <div class="label">Receipts</div>
    <div class="value"><?= (int)$sum['c'] ?></div>
    <div class="sub">Avg basket <?= money($sum['a']) ?> <?= e($cur) ?></div>
  </div>
  <div class="card stat">
    <div class="label">Est. gross profit</div>
    <div class="value"><?= money($profitTotal) ?></div>
    <div class="sub">Top-10 products, revenue − cost</div>
  </div>
  <div class="card stat">
    <div class="label">Pills dispensed</div>
    <div class="value"><?= number_format(array_sum(array_column($top, 'pills'))) ?></div>
    <div class="sub">Across top products</div>
  </div>
</div>

<div class="grid cols-2 mt">
  <div class="card pad">
    <h2>Revenue per day</h2>
    <div class="chart-wrap"><canvas id="chRev"></canvas></div>
  </div>
  <div class="card pad">
    <h2>Revenue by category</h2>
    <div class="chart-wrap"><canvas id="chCat"></canvas></div>
  </div>
</div>

<div class="grid cols-2 mt">
  <div class="card">
    <table class="data">
      <caption style="text-align:left;padding:14px 14px 0"><h2>Top products</h2></caption>
      <thead><tr><th>Product</th><th class="num">Pills</th><th class="num">Revenue</th><th class="num">Est. profit</th></tr></thead>
      <tbody>
      <?php if (!$top): ?><tr><td colspan="4" class="muted center">No sales in this period.</td></tr><?php endif;
      foreach ($top as $t): ?>
        <tr>
          <td><?= e($t['name']) ?></td>
          <td class="num"><?= number_format($t['pills']) ?></td>
          <td class="num"><?= money($t['rev']) ?></td>
          <td class="num"><?= money($t['profit']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card">
    <table class="data">
      <caption style="text-align:left;padding:14px 14px 0"><h2>Sales by cashier</h2></caption>
      <thead><tr><th>Cashier</th><th class="num">Receipts</th><th class="num">Revenue (<?= e($cur) ?>)</th></tr></thead>
      <tbody>
      <?php if (!$byCashier): ?><tr><td colspan="3" class="muted center">No sales in this period.</td></tr><?php endif;
      foreach ($byCashier as $c): ?>
        <tr>
          <td><?= e($c['full_name']) ?></td>
          <td class="num"><?= (int)$c['c'] ?></td>
          <td class="num"><?= money($c['t']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
const pine = '#0F5C4E', mint = '#9CC7BA', amber = '#B97313';
new Chart(document.getElementById('chRev'), {
  type: 'bar',
  data: {
    labels: <?= json_encode($labels) ?>,
    datasets: [
      { label: 'Revenue', data: <?= json_encode($revenue) ?>, backgroundColor: pine, borderRadius: 3, yAxisID: 'y' },
      { label: 'Receipts', data: <?= json_encode($counts) ?>, type: 'line', borderColor: amber,
        backgroundColor: amber, tension: .3, pointRadius: 2, yAxisID: 'y1' },
    ],
  },
  options: {
    maintainAspectRatio: false,
    scales: {
      y: { beginAtZero: true },
      y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false }, ticks: { precision: 0 } },
      x: { ticks: { maxTicksLimit: 12 } },
    },
    plugins: { legend: { labels: { boxWidth: 12 } } },
  },
});
new Chart(document.getElementById('chCat'), {
  type: 'doughnut',
  data: {
    labels: <?= json_encode(array_column($cats, 'cat')) ?>,
    datasets: [{ data: <?= json_encode(array_map(fn($r) => round((float)$r['rev'], 2), $cats)) ?>,
      backgroundColor: ['#0F5C4E','#167463','#4E937F','#9CC7BA','#B97313','#D9A44C','#B3402E','#7A8A84'] }],
  },
  options: { maintainAspectRatio: false, plugins: { legend: { position: 'right', labels: { boxWidth: 12 } } } },
});
</script>
<?php page_footer();
