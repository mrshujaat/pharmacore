<?php
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '1'); // set to '0' in production

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/layout.php';

auth_boot();

// Super admin branch switcher (works from any page)
if (isset($_GET['switch_branch']) && is_super()) {
    $_SESSION['active_branch'] = (int)$_GET['switch_branch'];
    log_audit('switch_branch', 'branch', (int)$_GET['switch_branch']);
    redirect(basename($_SERVER['SCRIPT_NAME']));
}
