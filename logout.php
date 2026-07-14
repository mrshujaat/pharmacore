<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) log_audit('logout', 'user', (int)current_user()['id']);
$_SESSION = [];
session_destroy();
redirect('login.php');
