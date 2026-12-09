<?php
// =====================================================================================
// Log in: one page for players, Court Admins and the Main Admin.
// =====================================================================================
require 'config.php';

// Already logged in? Go straight to the page that belongs to this role instead of showing the form again.
if ($r = session_role()) {
    redirect(home_for($r));
}

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $u = load_account('u.email = ?', trim($_POST['email'] ?? ''));

    // Verify against a dummy hash when the email is unknown so both failures behave the same
    $hash = $u['password'] ?? '$2y$10$usesomesillystringforsaltuQ2c1xXn3o8yK4C8nV9x0m3YcJ6Wq1y8e';
    $ok = password_verify($_POST['password'] ?? '', $hash);

    if (!$u || !$ok) {
        $err = 'Invalid email or password.';
    } elseif ($msg = account_block_message($u)) {
        $err = $msg;          // inactive account, unknown role, Court Admin without a venue
    } else {
        if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) {
            $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")
                ->execute([password_hash($_POST['password'], PASSWORD_DEFAULT), $u['id']]);
        }
        session_regenerate_id(true);
        $_SESSION['user'] = session_user($u);

        // Main Admin -> admin/dashboard.php, Court Admin -> court_admin/dashboard.php, Player -> user/find_court.php
        redirect(home_for($u['role']));
    }
}

$email = trim($_POST['email'] ?? '');

html_head('Log in | ' . APP_NAME, 'auth');
site_nav(null, 'login');
?>
<main id="content" class="auth-page">
  <div class="auth-brand">
    <?= logo_img('full') ?>
    <p>Book pickleball courts, manage your venue, and keep every reservation in one place.</p>
  </div>

  <div class="auth-form">
    <div class="auth-card">
      <?= logo_img('full', 'logo-sm') ?>
      <h1>Log in</h1>
      <p class="lead">Players, Court Admins and the Main Admin all log in here.</p>

      <?= flash_html() ?>
      <?php if ($err): ?><?= alert_html($err, 'error') ?><?php endif; ?>

      <form method="post">
        <?= csrf_field() ?>
        <div>
          <label for="email">Email</label>
          <input type="email" name="email" id="email" required autocomplete="email" autofocus value="<?= e($email) ?>">
        </div>
        <div>
          <label for="pw_password">Password</label>
          <?= password_input('password', 'required autocomplete="current-password"') ?>
        </div>
        <button class="btn block lg"><?= icon('login') ?>Log in</button>
      </form>

      <p class="switch muted">New player? <a href="register.php">Create an account</a></p>
    </div>
  </div>
</main>
<?php page_scripts(); ?>
</body>
</html>
