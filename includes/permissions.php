<?php
/* ---------------------------------------------------------------------
   Permission catalogue.
   Each key => [label, default state per role].
   Super admin implicitly has EVERYTHING; managers/super admin can toggle
   these per branch & role from Settings (stored in role_permissions).
   --------------------------------------------------------------------- */
function perm_catalog(): array {
    // key => [label, manager, cashier, stocker]
    return [
        'pos.use'              => ['Use point of sale',                1, 1, 0],
        'pos.barcode'          => ['POS: barcode scanner input',       1, 1, 0],
        'pos.manual'           => ['POS: manual product search',       1, 1, 0],
        'sales.view'           => ['View sales & receipts',            1, 1, 0],
        'stock.view'           => ['View stock',                       1, 1, 1],
        'stock.add'            => ['Add stock items',                  1, 0, 1],
        'stock.edit'           => ['Edit stock items',                 1, 0, 1],
        'stock.delete'         => ['Delete stock items',               1, 0, 1],
        'stock.barcode'        => ['Stock: add by barcode scan',       1, 0, 1],
        'stock.manual'         => ['Stock: add manually',              1, 0, 1],
        'customers.manage'     => ['Manage customers',                 1, 1, 0],
        'prescriptions.manage' => ['Manage saved prescriptions',       1, 1, 0],
        'handover.create'      => ['Hand over cash (cashier)',         0, 1, 0],
        'handover.confirm'     => ['Collect / confirm cash (manager)', 1, 0, 0],
        'insights.view'        => ['View insights & analytics',        1, 0, 0],
        'logs.view'            => ['View branch activity logs',        1, 0, 0],
        'users.manage'         => ['Manage branch users',              1, 0, 0],
        'backup.create'        => ['Create database backups',          1, 0, 0],
        'settings.manage'      => ['Manage branch settings & toggles', 1, 0, 0],
    ];
}

/* Features unavailable on 'limited' branches (sales + stock only). */
function limited_branch_blocked(): array {
    return ['customers.manage', 'prescriptions.manage', 'insights.view'];
}

function role_default(string $role, string $key): bool {
    $cat = perm_catalog();
    if (!isset($cat[$key])) return false;
    $idx = ['manager' => 1, 'cashier' => 2, 'stocker' => 3][$role] ?? null;
    return $idx !== null && (bool)$cat[$key][$idx];
}

/** Effective permission for the logged-in user in the active branch. */
function has_perm(string $key): bool {
    $u = current_user();
    if (!$u) return false;
    if ($u['role'] === 'super_admin') return true;

    $branchId = active_branch_id();
    if (!$branchId) return false;

    // Limited branches block some features entirely.
    $branch = get_branch($branchId);
    if ($branch && $branch['type'] === 'limited' && in_array($key, limited_branch_blocked(), true)) {
        return false;
    }

    static $overrides = null;
    if ($overrides === null) {
        $overrides = [];
        $rows = q('SELECT role, perm_key, enabled FROM role_permissions WHERE branch_id = ?', [$branchId])->fetchAll();
        foreach ($rows as $r) $overrides[$r['role'] . '|' . $r['perm_key']] = (bool)$r['enabled'];
    }
    $k = $u['role'] . '|' . $key;
    return $overrides[$k] ?? role_default($u['role'], $key);
}

function require_perm(string $key): void {
    if (!has_perm($key)) {
        http_response_code(403);
        require __DIR__ . '/layout.php';
        page_header('Access denied');
        echo '<div class="card pad"><h2>403 — Access denied</h2>
              <p class="muted">Your role does not have the <code>' . e($key) . '</code> permission on this branch.
              Ask a manager or administrator to enable it in Settings.</p></div>';
        page_footer();
        exit;
    }
}

function get_branch(?int $id): ?array {
    static $cache = [];
    if (!$id) return null;
    if (!array_key_exists($id, $cache)) {
        $cache[$id] = q('SELECT * FROM branches WHERE id = ?', [$id])->fetch() ?: null;
    }
    return $cache[$id];
}
