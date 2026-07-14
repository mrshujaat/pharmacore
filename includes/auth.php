<?php
function auth_boot(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_name(SESSION_NAME);
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => !empty($_SERVER['HTTPS']),
        ]);
        session_start();
    }
}

function current_user(): ?array {
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $user = q('SELECT * FROM users WHERE id = ? AND active = 1', [$_SESSION['user_id']])->fetch() ?: null;
        }
    }
    return $user;
}

function require_login(): array {
    $u = current_user();
    if (!$u) redirect('login.php');
    return $u;
}

/** Super admin can switch branches; everyone else is pinned to their own. */
function active_branch_id(): ?int {
    $u = current_user();
    if (!$u) return null;
    if ($u['role'] === 'super_admin') {
        if (!empty($_SESSION['active_branch'])) return (int)$_SESSION['active_branch'];
        $first = q('SELECT id FROM branches WHERE active = 1 ORDER BY id LIMIT 1')->fetch();
        return $first ? (int)$first['id'] : null;
    }
    return $u['branch_id'] ? (int)$u['branch_id'] : null;
}

function is_super(): bool {
    $u = current_user();
    return $u && $u['role'] === 'super_admin';
}
