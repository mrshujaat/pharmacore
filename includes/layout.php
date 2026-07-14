<?php
function nav_items(): array {
    // [href, label, icon, permission (null = always for logged in)]
    $items = [
        ['dashboard.php',     'Dashboard',     '▤', null],
        ['pos.php',           'Point of sale', '⌘', 'pos.use'],
        ['sales.php',         'Sales',         '⎘', 'sales.view'],
        ['stock.php',         'Stock',         '▦', 'stock.view'],
        ['customers.php',     'Customers',     '☺', 'customers.manage'],
        ['prescriptions.php', 'Prescriptions', '℞', 'prescriptions.manage'],
        ['handover.php',      'Cash handover', '⇄', null], // page checks create/confirm itself
        ['insights.php',      'Insights',      '◔', 'insights.view'],
        ['users.php',         'Users',         '⚿', 'users.manage'],
        ['logs.php',          'Activity logs', '≣', 'logs.view'],
        ['backup.php',        'Backup',        '⛃', 'backup.create'],
        ['settings.php',      'Settings',      '⚙', 'settings.manage'],
    ];
    if (is_super()) $items[] = ['branches.php', 'Branches', '⌂', null];
    return $items;
}

function page_header(string $title): void {
    $u = current_user();
    $branch = get_branch(active_branch_id());
    $self = basename($_SERVER['SCRIPT_NAME']);
    $notif = $u ? unread_notifications_count() : 0;
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(setting('pharmacy_name', APP_NAME)) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600&family=IBM+Plex+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<?php if ($u): ?>
<div class="shell">
  <aside class="sidebar">
    <div class="brand">
      <span class="cross">+</span>
      <div>
        <strong><?= e(setting('pharmacy_name', APP_NAME)) ?></strong>
        <small><?= e($branch['name'] ?? 'No branch') ?></small>
      </div>
    </div>

    <?php if (is_super()): ?>
    <form method="get" action="dashboard.php" class="branch-switch">
      <select name="switch_branch" onchange="this.form.submit()">
        <?php foreach (q('SELECT id, name, type FROM branches WHERE active=1 ORDER BY name')->fetchAll() as $b): ?>
          <option value="<?= (int)$b['id'] ?>" <?= (int)$b['id'] === active_branch_id() ? 'selected' : '' ?>>
            <?= e($b['name']) ?><?= $b['type'] === 'limited' ? ' · limited' : '' ?>
          </option>
        <?php endforeach; ?>
      </select>
    </form>
    <?php endif; ?>

    <nav>
      <?php foreach (nav_items() as [$href, $label, $icon, $perm]):
          if ($perm !== null && !has_perm($perm)) continue;
          if ($href === 'handover.php' && !has_perm('handover.create') && !has_perm('handover.confirm')) continue; ?>
        <a href="<?= $href ?>" class="<?= $self === $href ? 'active' : '' ?>">
          <span class="ico"><?= $icon ?></span><?= $label ?>
          <?php if ($href === 'logs.php' && $notif > 0): ?><span class="pill"><?= $notif ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>

    <div class="side-user">
      <div class="avatar"><?= strtoupper(substr($u['full_name'], 0, 1)) ?></div>
      <div>
        <strong><?= e($u['full_name']) ?></strong>
        <small><?= e(str_replace('_', ' ', $u['role'])) ?><?= $u['is_shadow'] ? ' · shadow' : '' ?></small>
      </div>
      <a class="logout" href="logout.php" title="Sign out">⏻</a>
    </div>
  </aside>

  <main class="main">
    <header class="topbar">
      <h1><?= e($title) ?></h1>
      <div class="top-right">
        <?php if (in_array($u['role'], ['manager','super_admin'], true)): ?>
          <a class="bell <?= $notif ? 'has' : '' ?>" href="notifications.php" title="Notifications">
            ◉<?php if ($notif): ?><span><?= $notif ?></span><?php endif; ?>
          </a>
        <?php endif; ?>
        <span class="mono muted"><?= date('D, d M Y') ?></span>
      </div>
    </header>
    <?php if ($f = flash()): ?>
      <div class="flash <?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
    <?php endif; ?>
<?php else: ?>
<main class="auth-main">
<?php endif;
}

function page_footer(): void {
    $u = current_user();
    if ($u) {
        echo '</main></div>';
    } else {
        echo '</main>';
    }
    echo '<script src="assets/js/app.js"></script></body></html>';
}
