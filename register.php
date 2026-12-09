<?php
// =====================================================================================
// Public registration: creates PLAYER accounts only. The Main Admin and Court Admin roles can never be
// chosen here (Court Admin accounts are created by the Main Admin together with their venue).
// =====================================================================================
require 'config.php';

if ($r = session_role()) {
    redirect(home_for($r));
}

$err = '';
$in = ['name' => '', 'email' => '', 'contact_number' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $in = [
        'name'           => trim($_POST['name'] ?? ''),
        'email'          => trim($_POST['email'] ?? ''),
        'contact_number' => trim($_POST['contact_number'] ?? ''),
    ];
    $pw  = $_POST['password'] ?? '';
    $pw2 = $_POST['confirm_password'] ?? '';

    if ($in['name'] === '' || $in['email'] === '' || $in['contact_number'] === '' || $pw === '' || $pw2 === '') {
        $err = 'Please fill in all fields.';
    } elseif (strlen($in['name']) > 100) {
        $err = 'Full name is too long (100 characters max).';
    } elseif (!filter_var($in['email'], FILTER_VALIDATE_EMAIL) || strlen($in['email']) > 150) {
        $err = 'Please enter a valid email address.';
    } elseif (!valid_phone($in['contact_number'])) {
        $err = 'Please enter a valid contact number.';
    } elseif (strlen($pw) < 8) {
        $err = 'Password must be at least 8 characters.';
    } elseif ($pw !== $pw2) {
        $err = 'Password and Confirm Password do not match.';
    } elseif (scalar("SELECT COUNT(*) FROM users WHERE email = ?", [$in['email']])) {
        $err = 'That email address is already registered.';
    } else {
        try {
            // role and status are fixed here - nothing from the form can change them
            $pdo->prepare("INSERT INTO users (name, email, password, role, contact_number, status) VALUES (?, ?, ?, 'user', ?, 'active')")
                ->execute([$in['name'], $in['email'], password_hash($pw, PASSWORD_DEFAULT), $in['contact_number']]);
            flash('Registration successful! You can now log in.');
            redirect(BASE . '/login.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() == 23000) {
                $err = 'That email address is already registered.';   // two sign-ups at the same moment
            } else {
                throw $ex;
            }
        }
    }
}

html_head('Create account | ' . APP_NAME, 'auth');
site_nav(null, 'register');
?>
<main id="content" class="auth-page">
  <div class="auth-brand">
    <?= logo_img('full') ?>
    <p>Create a free player account to find a court, book your hours and download your receipts.</p>
  </div>

  <div class="auth-form">
    <div class="auth-card">
      <?= logo_img('full', 'logo-sm') ?>
      <h1>Create account</h1>
      <p class="lead">For players. Court Admin accounts are created by the Main Admin.</p>

      <?php if ($err): ?><?= alert_html($err, 'error') ?><?php endif; ?>

      <form method="post">
        <?= csrf_field() ?>
        <div>
          <label for="name">Full name</label>
          <input name="name" id="name" required maxlength="100" autocomplete="name" autofocus value="<?= e($in['name']) ?>">
        </div>
        <div>
          <label for="email">Email</label>
          <input type="email" name="email" id="email" required maxlength="150" autocomplete="email" value="<?= e($in['email']) ?>">
        </div>
        <div>
          <label for="contact_number">Contact number</label>
          <input name="contact_number" id="contact_number" required maxlength="20" autocomplete="tel" inputmode="tel" placeholder="e.g. 0917 123 4567" value="<?= e($in['contact_number']) ?>">
        </div>
        <div>
          <label for="pw_password">Password</label>
          <?= password_input('password', 'required minlength="8" autocomplete="new-password" aria-describedby="pwHint"') ?>
          <span class="hint" id="pwHint">At least 8 characters.</span>
        </div>
        <div>
          <label for="pw_confirm_password">Confirm password</label>
          <?= password_input('confirm_password', 'required minlength="8" autocomplete="new-password"') ?>
          <p class="field-error" id="pwMatch" hidden>Passwords do not match.</p>
        </div>
        <button class="btn block lg">Create account</button>
      </form>

      <p class="switch muted">Already have an account? <a href="login.php">Log in</a></p>
    </div>
  </div>
</main>
<?php page_scripts(); ?>
</body>
</html>
