<?php
// =====================================================================================
// Users: players only (role = 'user'). Court Admins (managed under Courts) and the
// Main Admin never appear here.
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $id = (int)($_POST['id'] ?? 0);
    $status = $_POST['status'] ?? '';
    if (in_array($status, ['active', 'inactive'], true)) {
        $n = $pdo->prepare("UPDATE users SET status = ? WHERE id = ? AND role = 'user'");
        $n->execute([$status, $id]);
        if ($n->rowCount()) {
            flash('User ' . ($status === 'active' ? 'activated.' : 'deactivated.'));
        }
    }
    redirect('users.php?' . http_build_query(array_filter([
        'q'      => $_POST['q'] ?? '',
        'status' => $_POST['f'] ?? '',
        'page'   => $_POST['page'] ?? '',
    ])));
}

// ---- Filters ----
$q = trim($_GET['q'] ?? '');
$f = $_GET['status'] ?? '';

$where = "role = 'user'";
$p = [];
if ($q !== '') {
    $where .= " AND (name LIKE ? OR email LIKE ? OR contact_number LIKE ?)";
    $p = ["%$q%", "%$q%", "%$q%"];
}
if (in_array($f, ['active', 'inactive'], true)) {
    $where .= " AND status = ?";
    $p[] = $f;
}

$pg = paginate(scalar("SELECT COUNT(*) FROM users WHERE $where", $p));
$users = rows(
    "SELECT * FROM users WHERE $where ORDER BY created_at DESC, id DESC LIMIT {$pg['limit']} OFFSET {$pg['offset']}",
    $p
);

page_start('Users', 'users', null, 'Player accounts. Court Admin accounts are managed under Courts.');
?>

<form class="filters" method="get" role="search">
  <div class="search">
    <?= icon('search') ?>
    <input type="search" name="q" aria-label="Search" placeholder="Search name, email or contact number" value="<?= e($q) ?>">
  </div>
  <select name="status" aria-label="Account status">
    <option value="">All statuses</option>
    <option value="active" <?= $f === 'active' ? 'selected' : '' ?>>Active</option>
    <option value="inactive" <?= $f === 'inactive' ? 'selected' : '' ?>>Inactive</option>
  </select>
  <button class="btn out">Search</button>
  <?php if ($q !== '' || $f !== ''): ?>
    <a class="btn ghost" href="users.php">Clear</a>
  <?php endif; ?>
</form>

<div class="panel">
  <div class="tw">
    <table>
      <thead>
        <tr><th>Name</th><th>Email</th><th>Contact number</th><th>Account status</th><th>Registered</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u): ?>
          <?php $to = $u['status'] === 'active' ? 'inactive' : 'active'; ?>
          <tr>
            <td><b><?= e($u['name']) ?></b></td>
            <td><?= e($u['email']) ?></td>
            <td><?= e($u['contact_number']) ?></td>
            <td><?= badge($u['status']) ?></td>
            <td><?= fmt_d($u['created_at']) ?></td>
            <td class="actions">
              <a class="btn sm out" href="user.php?id=<?= $u['id'] ?>"><?= icon('edit') ?>View / Edit</a>
              <form method="post" data-confirm="<?= $to === 'inactive' ? 'Deactivate ' . e($u['name']) . '? They will not be able to log in until you activate them again.' : 'Activate ' . e($u['name']) . '?' ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $u['id'] ?>">
                <input type="hidden" name="status" value="<?= $to ?>">
                <input type="hidden" name="q" value="<?= e($q) ?>">
                <input type="hidden" name="f" value="<?= e($f) ?>">
                <input type="hidden" name="page" value="<?= $pg['page'] ?>">
                <button class="btn sm <?= $to === 'inactive' ? 'red' : '' ?>"><?= $to === 'inactive' ? 'Deactivate' : 'Activate' ?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$users) echo empty_row(6, $q !== '' || $f !== '' ? 'No players match your search.' : 'No players have registered yet.'); ?>
      </tbody>
    </table>
  </div>
  <?= pager($pg) ?>
</div>

<?php page_end();
