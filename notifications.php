<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
if (!in_array($u['role'], ['manager', 'super_admin'], true)) {
    flash('error', 'Notifications are for managers.');
    redirect('dashboard.php');
}
$bid = active_branch_id();

if (is_post()) {
    csrf_verify();
    if (($_POST['action'] ?? '') === 'read_all') {
        q('UPDATE notifications SET is_read = 1 WHERE branch_id = ? AND for_role = "manager"', [$bid]);
        flash('success', 'All notifications marked as read.');
    } elseif (($_POST['action'] ?? '') === 'read_one') {
        q('UPDATE notifications SET is_read = 1 WHERE id = ? AND branch_id = ?', [(int)$_POST['id'], $bid]);
    }
    redirect('notifications.php');
}

$rows = q('SELECT * FROM notifications WHERE branch_id = ? AND for_role = "manager"
           ORDER BY is_read ASC, id DESC LIMIT 200', [$bid])->fetchAll();

page_header('Notifications');
?>
<div class="toolbar">
  <span class="muted">Stock edits/deletions by stockers and cash handovers land here.</span>
  <div class="spacer"></div>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="read_all">
    <button class="btn ghost sm">Mark all as read</button>
  </form>
</div>

<div class="card">
  <table class="data">
    <thead><tr><th style="width:20px"></th><th>Message</th><th>When</th><th></th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="4" class="muted center">Nothing here — all quiet.</td></tr><?php endif;
    foreach ($rows as $n): ?>
      <tr <?= $n['is_read'] ? 'style="opacity:.55"' : '' ?>>
        <td><?= $n['is_read'] ? '' : '<span class="badge warn">new</span>' ?></td>
        <td><?= e($n['message']) ?>
          <?= $n['link'] ? ' <a href="' . e($n['link']) . '">Open →</a>' : '' ?></td>
        <td class="muted" style="white-space:nowrap"><?= date('d M, H:i', strtotime($n['created_at'])) ?></td>
        <td>
          <?php if (!$n['is_read']): ?>
          <form method="post">
            <?= csrf_field() ?><input type="hidden" name="action" value="read_one">
            <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
            <button class="btn ghost sm">Mark read</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php page_footer();
