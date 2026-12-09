<?php
// =====================================================================================
// View / edit ONE player. Court Admins and the Main Admin are not reachable here (role = 'user' only).
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);
$u = row("SELECT * FROM users WHERE id = ? AND role = 'user'", [$id]);
if (!$u) {
    flash('User not found.', 'error');
    redirect('users.php');
}

$err = '';
$in = $u;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // ---- Activate / deactivate ----
    if (($_POST['action'] ?? '') === 'status') {
        $s = $_POST['status'] ?? '';
        if (in_array($s, ['active', 'inactive'], true)) {
            $pdo->prepare("UPDATE users SET status = ? WHERE id = ? AND role = 'user'")->execute([$s, $id]);
            flash('User ' . ($s === 'active' ? 'activated.' : 'deactivated.'));
        }
        redirect("user.php?id=$id");
    }

    // ---- Edit information ----
    $in['name']           = trim($_POST['name'] ?? '');
    $in['email']          = trim($_POST['email'] ?? '');
    $in['contact_number'] = trim($_POST['contact_number'] ?? '');
    $pw = $_POST['new_password'] ?? '';

    if ($in['name'] === '' || strlen($in['name']) > 100) {
        $err = 'Please enter the user\'s name.';
    } elseif (!filter_var($in['email'], FILTER_VALIDATE_EMAIL)) {
        $err = 'Please enter a valid email address.';
    } elseif (!valid_phone($in['contact_number'])) {
        $err = 'Please enter a valid contact number.';
    } elseif ($pw !== '' && strlen($pw) < 8) {
        $err = 'New password must be at least 8 characters.';
    } elseif (scalar("SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?", [$in['email'], $id])) {
        $err = 'That email is already used by another account.';
    }

    if (!$err) {
        $pdo->prepare("UPDATE users SET name = ?, email = ?, contact_number = ? WHERE id = ? AND role = 'user'")
            ->execute([$in['name'], $in['email'], $in['contact_number'], $id]);
        if ($pw !== '') {
            $pdo->prepare("UPDATE users SET password = ? WHERE id = ? AND role = 'user'")
                ->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
        }
        flash('User information updated.');
        redirect("user.php?id=$id");
    }
}

$recent = rows(
    "SELECT r.*, c.court_name, v.name venue_name
     FROM reservations r
     JOIN courts c ON c.id = r.court_id
     JOIN venues v ON v.id = c.venue_id
     WHERE r.user_id = ?
     ORDER BY r.reservation_date DESC, r.start_time DESC
     LIMIT 10",
    [$id]
);
$resCount = (int)scalar("SELECT COUNT(*) FROM reservations WHERE user_id = ?", [$id]);

page_start($u['name'], 'users', 'User Details',
    'Player account, registered ' . e(fmt_dt($u['created_at'])) . '. ' . $resCount . ' reservation' . ($resCount == 1 ? '' : 's') . '.');
?>

<a class="back" href="users.php"><?= icon('back') ?>Back to Users</a>

<div class="panel">
  <div class="head">
    <h2>Account</h2>
    <div class="status-line">
      <?= badge($u['status']) ?>
      <form method="post" class="inline" data-confirm="<?= $u['status'] === 'active' ? 'Deactivate this player? They will not be able to log in.' : 'Activate this player?' ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="status">
        <input type="hidden" name="status" value="<?= $u['status'] === 'active' ? 'inactive' : 'active' ?>">
        <button class="btn sm <?= $u['status'] === 'active' ? 'red' : '' ?>"><?= $u['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button>
      </form>
    </div>
  </div>

  <?php if ($err): ?><?= alert_html($err, 'error') ?><?php endif; ?>
  <form method="post" class="grid">
    <?= csrf_field() ?>
    <div>
      <label for="uName">Name</label>
      <input name="name" id="uName" required maxlength="100" value="<?= e($in['name']) ?>">
    </div>
    <div>
      <label for="uEmail">Email</label>
      <input type="email" name="email" id="uEmail" required maxlength="150" value="<?= e($in['email']) ?>">
    </div>
    <div>
      <label for="uContact">Contact Number</label>
      <input name="contact_number" id="uContact" required maxlength="20" inputmode="tel" value="<?= e($in['contact_number']) ?>">
    </div>
    <div>
      <label for="pw_new_password">Reset password (optional)</label>
      <?= password_input('new_password', 'autocomplete="new-password" placeholder="Leave blank to keep current"') ?>
    </div>
    <div class="full"><button class="btn">Save Changes</button></div>
  </form>
</div>

<div class="panel">
  <h2>Latest reservations</h2>
  <div class="tw">
    <table>
      <thead><tr><th>Court</th><th>Date</th><th>Time</th><th>Total</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($recent as $r): ?>
          <tr>
            <td><b><?= e($r['venue_name']) ?></b><br><small class="muted"><?= e($r['court_name']) ?></small></td>
            <td><?= fmt_d($r['reservation_date']) ?></td>
            <td><?= fmt_span($r) ?></td>
            <td><?= money($r['total_amount']) ?></td>
            <td><?= badge($r['status']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$recent) echo empty_row(5, 'This player has no reservations yet.'); ?>
      </tbody>
    </table>
  </div>
</div>

<?php page_end();
