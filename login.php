<?php
require __DIR__ . '/includes/bootstrap.php';

if (current_user()) redirect('dashboard.php');

$error = '';
if (is_post()) {
    csrf_verify();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $user = q('SELECT * FROM users WHERE username = ?', [$username])->fetch();

    if ($user && $user['locked_until'] && strtotime($user['locked_until']) > time()) {
        $error = 'Account temporarily locked. Try again in a few minutes.';
    } elseif ($user && $user['active'] && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        q('UPDATE users SET failed_logins = 0, locked_until = NULL WHERE id = ?', [$user['id']]);
        log_audit('login', 'user', (int)$user['id'], null, $user['branch_id'] ? (int)$user['branch_id'] : null, $user);
        redirect('dashboard.php');
    } else {
        if ($user) {
            $fails = $user['failed_logins'] + 1;
            $lock = $fails >= 5 ? date('Y-m-d H:i:s', time() + 600) : null;
            q('UPDATE users SET failed_logins = ?, locked_until = ? WHERE id = ?', [$fails, $lock, $user['id']]);
        }
        log_audit('login_failed', 'user', null, ['username' => $username]);
        $error = 'Invalid username or password.';
    }
}

page_header('Sign in');
?>
<div class="auth-card">
  <div class="cross">+</div>
  <h1><?= e(setting('pharmacy_name', APP_NAME)) ?></h1>
  <p class="sub">Sign in to your branch workspace.</p>

  <?php if ($error): ?><div class="flash error"><?= e($error) ?></div><?php endif; ?>

  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <div class="field">
      <label for="username">Username</label>
      <input type="text" id="username" name="username" required autofocus>
    </div>
    <div class="field">
      <label for="password">Password</label>
      <input type="password" id="password" name="password" required>
    </div>
    <button class="btn" type="submit">Sign in</button>
  </form>

  <div class="auth-hint">
    demo · manager / cashier / stocker<br>
    password123<br>
    (see README for the super admin account)
  </div>
</div>
<?php page_footer();
