<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
require_perm('logs.view');
$bid = active_branch_id();

$actionF = trim($_GET['act'] ?? '');
$entityF = trim($_GET['ent'] ?? '');
$userF   = trim($_GET['usr'] ?? '');
$scope   = is_super() ? ($_GET['scope'] ?? 'branch') : 'branch';

$where = []; $params = [];
if ($scope === 'branch') { $where[] = '(l.branch_id = ? OR l.branch_id IS NULL)'; $params[] = $bid; }
if ($actionF !== '') { $where[] = 'l.action = ?'; $params[] = $actionF; }
if ($entityF !== '') { $where[] = 'l.entity = ?'; $params[] = $entityF; }
if ($userF !== '')   { $where[] = 'l.username LIKE ?'; $params[] = "%$userF%"; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$rows = q("SELECT l.*, b.name branch_name FROM audit_logs l
           LEFT JOIN branches b ON b.id = l.branch_id
           $whereSql ORDER BY l.id DESC LIMIT 400", $params)->fetchAll();

$actions  = q('SELECT DISTINCT action FROM audit_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
$entities = q('SELECT DISTINCT entity FROM audit_logs ORDER BY entity')->fetchAll(PDO::FETCH_COLUMN);

page_header('Activity logs');
?>
<form class="toolbar" method="get">
  <?php if (is_super()): ?>
    <select name="scope" style="width:auto">
      <option value="branch" <?= $scope === 'branch' ? 'selected' : '' ?>>This branch</option>
      <option value="all" <?= $scope === 'all' ? 'selected' : '' ?>>All branches</option>
    </select>
  <?php endif; ?>
  <select name="act" style="width:auto">
    <option value="">Any action</option>
    <?php foreach ($actions as $a): ?>
      <option value="<?= e($a) ?>" <?= $actionF === $a ? 'selected' : '' ?>><?= e($a) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="ent" style="width:auto">
    <option value="">Any entity</option>
    <?php foreach ($entities as $a): ?>
      <option value="<?= e($a) ?>" <?= $entityF === $a ? 'selected' : '' ?>><?= e($a) ?></option>
    <?php endforeach; ?>
  </select>
  <input type="search" name="usr" value="<?= e($userF) ?>" placeholder="Filter by username…" style="width:200px">
  <button class="btn ghost sm">Filter</button>
  <div class="spacer"></div>
  <span class="muted"><?= count($rows) ?> entries (latest 400)</span>
</form>

<div class="card">
  <table class="data">
    <thead><tr>
      <th>When</th><?php if (is_super() && $scope === 'all'): ?><th>Branch</th><?php endif; ?>
      <th>User</th><th>Action</th><th>Entity</th><th>Details</th><th>IP</th>
    </tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="7" class="muted center">No log entries match these filters.</td></tr><?php endif;
    foreach ($rows as $l):
        $badge = in_array($l['action'], ['delete', 'login_failed'], true) ? 'bad'
               : (in_array($l['action'], ['update', 'restock', 'confirm'], true) ? 'warn' : 'ok'); ?>
      <tr>
        <td class="mono muted" style="white-space:nowrap"><?= date('d M H:i:s', strtotime($l['created_at'])) ?></td>
        <?php if (is_super() && $scope === 'all'): ?><td><?= e($l['branch_name'] ?? '—') ?></td><?php endif; ?>
        <td><strong><?= e($l['username']) ?></strong><br><small class="muted"><?= e($l['role']) ?></small></td>
        <td><span class="badge <?= $badge ?>"><?= e($l['action']) ?></span></td>
        <td><?= e($l['entity']) ?><?= $l['entity_id'] ? ' <span class="mono muted">#' . (int)$l['entity_id'] . '</span>' : '' ?></td>
        <td class="mono" style="max-width:340px;overflow-wrap:anywhere;font-size:11.5px"><?= e($l['details']) ?></td>
        <td class="mono muted"><?= e($l['ip']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php page_footer();
