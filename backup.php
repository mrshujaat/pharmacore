<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
require_perm('backup.create');

if (is_post()) {
    csrf_verify();
    log_audit('backup', 'database', null, ['db' => DB_NAME]);

    $pdo = db();
    $out = "-- PharmaCore backup\n-- Database: " . DB_NAME . "\n-- Generated: " . date('Y-m-d H:i:s')
         . "\n-- By: " . $u['username'] . "\n\nSET FOREIGN_KEY_CHECKS=0;\nSET NAMES utf8mb4;\n\n";

    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch();
        $out .= "DROP TABLE IF EXISTS `$table`;\n" . $create['Create Table'] . ";\n\n";

        $rows = $pdo->query("SELECT * FROM `$table`");
        $batch = [];
        while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
            $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), array_values($row));
            $batch[] = '(' . implode(',', $vals) . ')';
            if (count($batch) >= 200) {
                $out .= "INSERT INTO `$table` VALUES\n" . implode(",\n", $batch) . ";\n";
                $batch = [];
            }
        }
        if ($batch) $out .= "INSERT INTO `$table` VALUES\n" . implode(",\n", $batch) . ";\n";
        $out .= "\n";
    }
    $out .= "SET FOREIGN_KEY_CHECKS=1;\n";

    $fname = 'pharmacore-backup-' . date('Ymd-His') . '.sql';
    header('Content-Type: application/sql');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    header('Content-Length: ' . strlen($out));
    echo $out;
    exit;
}

$lastBackups = q("SELECT * FROM audit_logs WHERE action='backup' ORDER BY id DESC LIMIT 10")->fetchAll();
$counts = [];
foreach (['sales', 'sale_items', 'medicines', 'customers', 'users', 'audit_logs'] as $t) {
    $counts[$t] = (int)q("SELECT COUNT(*) c FROM `$t`")->fetch()['c'];
}

page_header('Backup');
?>
<div class="grid cols-2" style="align-items:start">
  <div class="card pad">
    <h2>Download database backup</h2>
    <p class="muted">Generates a full SQL dump of the <code><?= e(DB_NAME) ?></code> database — every branch, all tables,
      structure and data. Restore by importing the file into MySQL (HeidiSQL or phpMyAdmin in Laragon).
      Every backup is recorded in the activity log.</p>
    <form method="post">
      <?= csrf_field() ?>
      <button class="btn">⛃ Generate & download .sql</button>
    </form>
    <table class="data mt">
      <thead><tr><th>Table</th><th class="num">Rows</th></tr></thead>
      <tbody>
        <?php foreach ($counts as $t => $c): ?>
          <tr><td class="mono"><?= e($t) ?></td><td class="num"><?= number_format($c) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="card">
    <table class="data">
      <caption style="text-align:left;padding:14px 14px 0"><h2>Recent backups</h2></caption>
      <thead><tr><th>When</th><th>By</th><th>IP</th></tr></thead>
      <tbody>
      <?php if (!$lastBackups): ?><tr><td colspan="3" class="muted center">No backups yet.</td></tr><?php endif;
      foreach ($lastBackups as $b): ?>
        <tr>
          <td class="mono"><?= date('d M Y, H:i', strtotime($b['created_at'])) ?></td>
          <td><?= e($b['username']) ?></td>
          <td class="mono muted"><?= e($b['ip']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php page_footer();
