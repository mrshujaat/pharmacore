<?php
/** Every meaningful action lands in audit_logs — including super admin activity. */
function log_audit(string $action, string $entity, ?int $entityId = null, $details = null, ?int $branchId = null, ?array $asUser = null): void {
    $u = $asUser ?? current_user();
    if (is_array($details)) $details = json_encode($details, JSON_UNESCAPED_UNICODE);
    q('INSERT INTO audit_logs (branch_id, user_id, username, role, action, entity, entity_id, details, ip)
       VALUES (?,?,?,?,?,?,?,?,?)',
      [
        $branchId ?? active_branch_id(),
        $u['id'] ?? null,
        $u['username'] ?? 'anonymous',
        $u['role'] ?? null,
        $action, $entity, $entityId, $details,
        $_SERVER['REMOTE_ADDR'] ?? null,
      ]);
}

function notify(int $branchId, string $forRole, string $message, ?string $link = null): void {
    q('INSERT INTO notifications (branch_id, for_role, message, link) VALUES (?,?,?,?)',
      [$branchId, $forRole, $message, $link]);
}

function unread_notifications_count(): int {
    $u = current_user();
    if (!$u || !in_array($u['role'], ['manager', 'super_admin'], true)) return 0;
    $bid = active_branch_id();
    if (!$bid) return 0;
    $role = $u['role'] === 'super_admin' ? 'manager' : $u['role']; // super admin sees manager feed too
    return (int)q('SELECT COUNT(*) c FROM notifications WHERE branch_id = ? AND for_role = ? AND is_read = 0',
                  [$bid, $role])->fetch()['c'];
}
