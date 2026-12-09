<?php
// =====================================================================================
// Courts: every registered pickleball court (venue), its owner (Court Admin) and this month's
// system payment. The "Add Pickleball Court" popup creates a venue for a NEW Court Admin account
// or for an EXISTING one (a Court Admin can own several venues).
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
require '../includes/forms.php';
require_admin();

$err = '';
$v = [];
$a = ['name' => '', 'email' => '', 'contact_number' => ''];
$newPw = '';
$ownerMode = 'new';
$ownerId = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    // ---- Quick Suspend / Activate from the list (ONE venue only; the owner's other venues are not touched) ----
    if ($action === 'status') {
        $id = (int)($_POST['id'] ?? 0);
        $to = $_POST['status'] ?? '';
        $name = scalar("SELECT name FROM venues WHERE id = ?", [$id]);
        if ($name !== false && set_venue_system_status($id, $to)) {
            flash($to === 'suspended'
                ? "“{$name}” suspended. Players cannot make new reservations there; the owner's other courts are not affected and no data was deleted."
                : "“{$name}” activated. Its available courts can be booked again.");
        }
        redirect(self_url(['add']));
    }

    // ---- New venue + its courts, owned by a new or an existing Court Admin ----
    if ($action === 'create') {
        [$v, $err] = venue_read_input($_POST);
        $ownerMode = ($_POST['owner_mode'] ?? '') === 'existing' ? 'existing' : 'new';

        if (!$err && $ownerMode === 'existing') {
            $ownerId = (int)($_POST['owner_id'] ?? 0);
            if (!scalar("SELECT COUNT(*) FROM users WHERE id = ? AND role = 'court_admin'", [$ownerId])) {
                $err = 'Please choose the Court Admin who owns this court.';
            }
        } elseif (!$err) {
            [$a, $err] = court_admin_read_input($_POST);
            $newPw = (string)($_POST['admin_password'] ?? '');
            if (!$err && strlen($newPw) < 8) {
                $err = 'The Court Admin password must be at least 8 characters (or use the Generate button).';
            }
            if (!$err && scalar("SELECT COUNT(*) FROM users WHERE email = ?", [$a['email']])) {
                $err = 'That email is already registered. Choose “Existing Court Admin” to add this court to their account.';
            }
        }

        if (!$err) {
            try {
                $pdo->beginTransaction();

                if ($ownerMode === 'new') {
                    $pdo->prepare(
                        "INSERT INTO users (name, email, password, role, contact_number, status)
                         VALUES (?, ?, ?, 'court_admin', ?, 'active')"
                    )->execute([$a['name'], $a['email'], password_hash($newPw, PASSWORD_DEFAULT), $a['contact_number']]);
                    $ownerId = (int)$pdo->lastInsertId();
                }

                $pdo->prepare(
                    "INSERT INTO venues (owner_id, name, location, description, day_price, night_price, status, system_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'active')"
                )->execute([$ownerId, $v['name'], $v['location'], $v['description'], $v['day_price'], $v['night_price'], $v['status']]);
                $venueId = (int)$pdo->lastInsertId();

                set_court_count($venueId, $v['number_of_courts']);   // Court 1 ... Court N

                $pdo->commit();
                flash($ownerMode === 'new'
                    ? "Pickleball court “{$v['name']}” and its Court Admin account were created. Court Admin login: {$a['email']} (password as entered)."
                    : "Pickleball court “{$v['name']}” was added to the existing Court Admin's account.");
                redirect("court.php?id=$venueId");
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($ex->getCode() != 23000) {
                    throw $ex;
                }
                $err = 'That email is already registered. Each Court Admin needs a unique email.';   // two saves at the same moment
            }
        }
    }
}

// ---- List: search, filters, pages ----
$month = this_month();
$q = trim($_GET['q'] ?? '');
$show = $_GET['show'] ?? '';
$where = '1=1';
$p = [$month];
if ($q !== '') {
    $where .= " AND (v.name LIKE ? OR v.location LIKE ? OR ow.name LIKE ? OR ow.email LIKE ?)";
    array_push($p, "%$q%", "%$q%", "%$q%", "%$q%");
}
$filters = [
    'published'   => "v.status = 'available' AND v.system_status = 'active'",
    'unpublished' => "v.status = 'unavailable' AND v.system_status = 'active'",
    'suspended'   => "v.system_status = 'suspended'",
    'paid'        => "fee.status = 'paid'",
    'unpaid'      => "(fee.status IS NULL OR fee.status <> 'paid')",
    'no_owner'    => "v.owner_id IS NULL",
];
if (isset($filters[$show])) {
    $where .= ' AND ' . $filters[$show];
}

$from = "FROM venues v
         LEFT JOIN users ow ON ow.id = v.owner_id
         LEFT JOIN venue_payments fee ON fee.venue_id = v.id AND fee.payment_month = ?
         WHERE $where";
$total = (int)scalar("SELECT COUNT(*) $from", $p);
$pg = paginate($total, 15);
$venues = rows(
    "SELECT v.*, ow.name owner_name, ow.email owner_email,
            CASE WHEN fee.status = 'paid' THEN 'paid' ELSE 'unpaid' END fee_status,
            (SELECT COUNT(*) FROM courts c WHERE c.venue_id = v.id) courts,
            (SELECT COUNT(*) FROM venues o WHERE o.owner_id = v.owner_id) owner_venues
     $from
     ORDER BY v.name, v.id
     LIMIT {$pg['limit']} OFFSET {$pg['offset']}",
    $p
);
$owners = rows("SELECT id, name, email, (SELECT COUNT(*) FROM venues v WHERE v.owner_id = u.id) venues FROM users u WHERE role = 'court_admin' ORDER BY name");
$filtered = $q !== '' || $show !== '';

page_start('Courts', 'courts', null, 'Every registered pickleball court, its owner and this month\'s system payment.',
    '<button type="button" class="btn" data-modal-open="addVenue">' . icon('plus') . 'Add Pickleball Court</button>');
?>

<form class="filters" method="get" role="search">
  <div class="search">
    <?= icon('search') ?>
    <input type="search" name="q" aria-label="Search courts" placeholder="Search court, location or owner" value="<?= e($q) ?>">
  </div>
  <select name="show" aria-label="Status" onchange="this.form.submit()">
    <option value="">All courts</option>
    <?php foreach (['published' => 'Published', 'unpublished' => 'Unpublished', 'suspended' => 'Suspended', 'paid' => fmt_month($month) . ' fee paid', 'unpaid' => fmt_month($month) . ' fee unpaid', 'no_owner' => 'No owner'] as $k => $label): ?>
      <option value="<?= $k ?>" <?= $show === $k ? 'selected' : '' ?>><?= e($label) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn out"><?= icon('filter') ?>Filter</button>
  <?php if ($filtered): ?><a class="btn ghost" href="courts.php">Reset</a><?php endif; ?>
</form>

<div class="panel flush">
  <div class="tw">
    <table>
      <thead>
        <tr>
          <th>Pickleball court</th>
          <th>Owner (Court Admin)</th>
          <th class="num">Courts</th>
          <th>Day / Night</th>
          <th><?= e(date('M', strtotime($month))) ?> fee</th>
          <th>Status</th>
          <th class="actions-col"><span class="sr">Actions</span></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($venues as $w): ?>
          <?php
          $suspend = $w['system_status'] === 'active';
          $menu = menu_link('Manage', 'settings', 'court.php?id=' . (int)$w['id'])
              . menu_link('Reservations', 'list', 'reservations.php?venue=' . (int)$w['id'])
              . '<hr>'
              . menu_post($suspend ? 'Suspend court' : 'Activate court', $suspend ? 'ban' : 'check-circle',
                  ['action' => 'status', 'id' => $w['id'], 'status' => $suspend ? 'suspended' : 'active'],
                  $suspend
                      ? 'Suspend “' . $w['name'] . '”? Players cannot make new reservations there. The owner\'s other courts are not affected. Nothing is deleted.'
                      : 'Activate “' . $w['name'] . '”? Its available courts can be booked again.',
                  $suspend);
          ?>
          <tr>
            <td>
              <a class="name-cell" href="court.php?id=<?= (int)$w['id'] ?>">
                <?= venue_logo($w, 'sm') ?>
                <span><b><?= e($w['name']) ?></b><br><small class="muted"><?= e($w['location']) ?></small></span>
              </a>
            </td>
            <td>
              <?php if ($w['owner_name']): ?>
                <?= e($w['owner_name']) ?><br><small class="muted"><?= e($w['owner_email']) ?><?= $w['owner_venues'] > 1 ? ' · ' . (int)$w['owner_venues'] . ' courts' : '' ?></small>
              <?php else: ?>
                <?= badge('unpaid', 'No owner') ?>
              <?php endif; ?>
            </td>
            <td class="num"><?= (int)$w['courts'] ?></td>
            <td><?= money($w['day_price']) ?><small class="muted"> / <?= money($w['night_price']) ?></small></td>
            <td><?= badge($w['fee_status']) ?></td>
            <td><?= publication_badge($w) ?></td>
            <td class="actions">
              <div class="act-row">
                <a class="btn sm out" href="court.php?id=<?= (int)$w['id'] ?>">Manage</a>
                <?= action_menu($menu, 'Actions for ' . $w['name']) ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$venues) echo empty_row(7, $filtered ? 'No pickleball courts match these filters.' : 'No pickleball courts yet. Use “Add Pickleball Court” to register the first one.'); ?>
      </tbody>
    </table>
  </div>
  <?= pager($pg, $total) ?>
</div>

<?php modal_begin('addVenue', 'Add Pickleball Court', [
    'size' => 'lg',
    'open' => $err !== '' || isset($_GET['add']),
    'sub'  => 'Create the court and choose who owns it. One Court Admin can own several courts.',
]); ?>
  <input type="hidden" name="action" value="create">
  <?php if ($err): ?><?= alert_html($err, 'error') ?><?php endif; ?>

  <div class="tabs-ui" data-tabs>
    <div class="tab-list" role="tablist">
      <button type="button" role="tab" data-tab="court" aria-selected="true"><?= icon('court') ?><span>Court information</span></button>
      <button type="button" role="tab" data-tab="owner" aria-selected="false"><?= icon('user') ?><span>Owner</span></button>
    </div>

    <section class="tab-panel" role="tabpanel" data-panel="court">
      <div class="grid"><?= venue_fields($v, 'add') ?></div>
    </section>

    <section class="tab-panel" role="tabpanel" data-panel="owner" hidden>
      <div class="seg" role="radiogroup" aria-label="Owner" data-toggle-group>
        <label class="seg-opt"><input type="radio" name="owner_mode" value="new" data-shows="ownerNew" <?= $ownerMode === 'new' ? 'checked' : '' ?>><span>New Court Admin account</span></label>
        <label class="seg-opt"><input type="radio" name="owner_mode" value="existing" data-shows="ownerExisting" <?= $ownerMode === 'existing' ? 'checked' : '' ?> <?= $owners ? '' : 'disabled' ?>><span>Existing Court Admin</span></label>
      </div>

      <div id="ownerExisting" class="toggle-box"<?= $ownerMode === 'existing' ? '' : ' hidden' ?>>
        <label for="ownerId">Court Admin</label>
        <select name="owner_id" id="ownerId">
          <option value="">Choose a Court Admin…</option>
          <?php foreach ($owners as $o): ?>
            <option value="<?= (int)$o['id'] ?>" <?= $ownerId === (int)$o['id'] ? 'selected' : '' ?>><?= e($o['name'] . ' – ' . $o['email'] . ' (' . $o['venues'] . ' court' . ($o['venues'] == 1 ? '' : 's') . ')') ?></option>
          <?php endforeach; ?>
        </select>
        <span class="hint">The court appears under their My Courts with its own rates, GCash and monthly fee.</span>
      </div>

      <div id="ownerNew" class="toggle-box"<?= $ownerMode === 'new' ? '' : ' hidden' ?>>
        <p class="muted" style="margin-top:0">This account can log in and manage its own courts and their reservations.</p>
        <div class="grid">
          <div>
            <label for="adminName">Name</label>
            <input name="admin_name" id="adminName" maxlength="100" placeholder="e.g. ARD Administrator" value="<?= e($a['name']) ?>" data-required-when="ownerNew">
          </div>
          <div>
            <label for="adminEmail">Email</label>
            <input type="email" name="admin_email" id="adminEmail" maxlength="150" placeholder="e.g. ARD@admin.com" value="<?= e($a['email']) ?>" data-required-when="ownerNew">
            <span class="hint">Used to log in. Must not belong to another account.</span>
          </div>
          <div>
            <label for="pw">Password</label>
            <div class="row">
              <?= password_input('admin_password', 'autocomplete="new-password" minlength="8" data-required-when="ownerNew" value="' . e($newPw) . '"', 'pw') ?>
              <button type="button" class="btn out" id="genPw"><?= icon('key') ?>Generate</button>
            </div>
            <span class="hint">At least 8 characters.</span>
          </div>
          <div>
            <label for="adminContact">Contact Number</label>
            <input name="admin_contact" id="adminContact" maxlength="20" inputmode="tel" value="<?= e($a['contact_number']) ?>" data-required-when="ownerNew">
          </div>
        </div>
      </div>
    </section>
  </div>
<?php modal_finish('Save Pickleball Court'); ?>

<?php page_end();
