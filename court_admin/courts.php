<?php
// =====================================================================================
// My Courts: every pickleball court (venue) owned by this Court Admin account.
//   * Add New Court  – popup; the new court belongs to the logged-in account (never another account)
//   * Edit Court     – popup per court: details, photos, rates & hours, GCash
//   * Publish / Unpublish – per court; a suspended court cannot be changed by its owner
//   * Manage Court   – opens Court Settings / Reservations / Open Play for that court
// Every venue id sent by this page is checked with owned_venue(), so changing an id in the
// form or URL can never open or change another owner's court.
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
require '../includes/forms.php';
$ownerId = require_court_owner();

$addIn = [];
$addErrors = [];
$editId = 0;
$editIn = [];
$editErrors = [];


// =====================================================================================
// Save
// =====================================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $back = self_url(['add']);

    if ($action === 'create') {
        // ---- Add New Court (owner = this account, always) ----
        [$addIn, $addErrors] = owner_venue_read_input($_POST);
        if (!$addErrors) {
            [$newId, $addErrors] = create_owner_venue($ownerId, $addIn);
            if (!$addErrors) {
                $_SESSION['active_venue'] = $newId;
                flash('“' . $addIn['name'] . '” was added with ' . $addIn['number_of_courts'] . ' court' . ($addIn['number_of_courts'] == 1 ? '' : 's') . '. '
                    . ($addIn['status'] === 'available' ? 'It is published, so players can book it now.' : 'It is unpublished: publish it when you are ready for players.'));
                redirect($back);
            }
        }

    } elseif (in_array($action, ['update', 'publish', 'unpublish'], true)) {
        $venue = owned_venue($_POST['venue_id'] ?? 0, $ownerId);
        if (!$venue) {
            flash('Access denied. That pickleball court is not linked to your account.', 'error');
            redirect('courts.php');
        }

        if ($action === 'update') {
            // ---- Edit Court ----
            if ($venue['system_status'] === 'suspended') {
                flash('“' . $venue['name'] . '” is suspended, so it cannot be changed until the Main Admin activates it again.', 'error');
                redirect($back);
            }
            [$editIn, $editErrors] = owner_venue_read_input($_POST);
            if (!$editErrors) {
                $editErrors = update_owner_venue($venue, $editIn);
            }
            if (!$editErrors) {
                flash('“' . $editIn['name'] . '” saved. Existing reservations keep the price they were booked with.');
                redirect($back);
            }
            $editId = (int)$venue['id'];

        } else {
            // ---- Publish / Unpublish ----
            $err = set_venue_publication($venue, $action === 'publish');
            flash($err ?: ('“' . $venue['name'] . '” is now ' . ($action === 'publish' ? 'published: players can find and book it.' : 'unpublished: players cannot see or book it. Existing reservations are kept.')),
                $err ? 'error' : 'success');
            redirect($back);
        }
    }
}


// =====================================================================================
// Page
// =====================================================================================
$q = trim($_GET['q'] ?? '');
$show = $_GET['show'] ?? '';
$all = owner_venues($ownerId);
$list = ($q !== '' || $show !== '') ? owner_venues($ownerId, $q, $show) : $all;

$pg = paginate(count($list), 9);
$page = array_slice($list, $pg['offset'], $pg['limit']);

// The court being edited after an error may be on another page of the list: keep it on this one
if ($editId && !in_array($editId, array_map('intval', array_column($page, 'id')), true)) {
    foreach ($all as $v) {
        if ((int)$v['id'] === $editId) {
            $page[] = $v;
        }
    }
}

$count = [
    'all'       => count($all),
    'published' => count(array_filter($all, fn($v) => venue_publication($v) === 'published')),
    'suspended' => count(array_filter($all, fn($v) => $v['system_status'] === 'suspended')),
    'unpaid'    => count(array_filter($all, fn($v) => $v['fee_status'] !== 'paid')),
];
$month = fmt_month(this_month());
$openAdd = $addErrors || isset($_GET['add']);

page_start('My Courts', 'courts', null,
    'Every pickleball court under your account. Each one has its own rates, GCash, reservations, payments and status.',
    '<button type="button" class="btn" data-modal-open="addCourt">' . icon('plus') . 'Add New Court</button>');
?>

<div class="cards compact">
  <div class="stat plain"><?= icon('layers') ?><b><?= $count['all'] ?></b><span>Pickleball courts</span></div>
  <div class="stat"><?= icon('globe') ?><b><?= $count['published'] ?></b><span>Published</span></div>
  <div class="stat unpaid"><?= icon('wallet') ?><b><?= $count['unpaid'] ?></b><span><?= e(date('F')) ?> fee unpaid</span></div>
  <div class="stat danger"><?= icon('ban') ?><b><?= $count['suspended'] ?></b><span>Suspended</span></div>
</div>

<?php if ($count['all'] > 0): ?>
  <form class="filters" method="get" role="search">
    <div class="search">
      <?= icon('search') ?>
      <input type="search" name="q" aria-label="Search your courts" placeholder="Search name or location" value="<?= e($q) ?>">
    </div>
    <select name="show" aria-label="Status" onchange="this.form.submit()">
      <option value="">All statuses</option>
      <?php foreach (['published' => 'Published', 'unpublished' => 'Unpublished', 'suspended' => 'Suspended', 'unpaid' => 'Fee unpaid'] as $k => $label): ?>
        <option value="<?= $k ?>" <?= $show === $k ? 'selected' : '' ?>><?= $label ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn out"><?= icon('filter') ?>Filter</button>
    <?php if ($q !== '' || $show !== ''): ?><a class="btn ghost" href="courts.php">Reset</a><?php endif; ?>
  </form>
<?php endif; ?>

<?php if (!$all): ?>
  <div class="empty-hero">
    <?= court_art() ?>
    <h2>Add your first pickleball court</h2>
    <p class="muted">Set its name, address, courts, rates and GCash in one popup. You can add more courts to this account at any time.</p>
    <button type="button" class="btn lg" data-modal-open="addCourt"><?= icon('plus') ?>Add New Court</button>
  </div>
<?php elseif (!$list): ?>
  <div class="panel"><div class="empty-in"><?= icon('search') ?><span>No courts match these filters.</span><a class="btn out sm" href="courts.php">Show all courts</a></div></div>
<?php else: ?>
  <div class="venue-grid">
    <?php foreach ($page as $v): ?>
      <?php
      $id = (int)$v['id'];
      $state = venue_publication($v);
      $suspended = $state === 'suspended';
      $menu = menu_link('Court Settings', 'settings', 'court.php?venue=' . $id)
          . menu_link('Reservations', 'list', 'reservations.php?venue=' . $id)
          . menu_link('Open Play', 'trophy', 'tournaments.php?venue=' . $id);
      if (!$suspended) {
          $menu .= '<hr>' . ($state === 'published'
              ? menu_post('Unpublish', 'eye-off', ['action' => 'unpublish', 'venue_id' => $id], 'Unpublish “' . $v['name'] . '”? Players will no longer see or book it. Existing reservations are kept, and your other courts are not affected.', true)
              : menu_post('Publish', 'globe', ['action' => 'publish', 'venue_id' => $id], 'Publish “' . $v['name'] . '”? Players will be able to find and book its available courts.'));
      }
      ?>
      <article class="vcard<?= $suspended ? ' is-suspended' : '' ?>" id="venue-<?= $id ?>">
        <div class="vcard-cover">
          <?= venue_cover($v) ?>
          <div class="vcard-badges"><?= badge($state) ?><?= badge($v['fee_status'], $v['fee_status'] === 'paid' ? 'Fee paid' : 'Fee unpaid') ?></div>
          <div class="vcard-menu"><?= action_menu($menu, 'Actions for ' . $v['name']) ?></div>
        </div>
        <div class="vcard-body">
          <div class="vcard-id">
            <?= venue_logo($v, 'lg') ?>
            <div>
              <h2><?= e($v['name']) ?></h2>
              <p><?= icon('pin') ?><span><?= e($v['location']) ?></span></p>
            </div>
          </div>

          <dl class="vcard-stats">
            <div><dt>Courts</dt><dd><?= (int)$v['open_courts'] ?><small> / <?= (int)$v['total_courts'] ?> open</small></dd></div>
            <div><dt>Upcoming</dt><dd><?= (int)$v['upcoming'] ?><small> booking<?= $v['upcoming'] == 1 ? '' : 's' ?></small></dd></div>
            <div><dt>Day / Night</dt><dd class="rates"><?= money_short($v['day_price']) ?><small> / <?= money_short($v['night_price']) ?></small></dd></div>
          </dl>

          <?php if ($suspended): ?>
            <div class="unavail-note"><?= icon('ban') ?><span>Suspended by the Main Admin. Players cannot book it; your other courts are not affected.</span></div>
          <?php elseif (!venue_gcash($v)): ?>
            <div class="soft-note"><?= icon('wallet') ?><span>No GCash yet – players can only pay cash.</span></div>
          <?php endif; ?>

          <div class="vcard-actions">
            <?php if ($suspended): ?>
              <button type="button" class="btn out" disabled title="Suspended courts cannot be edited"><?= icon('edit') ?>Edit Court</button>
            <?php else: ?>
              <button type="button" class="btn out" data-modal-open="edit<?= $id ?>"><?= icon('edit') ?>Edit Court</button>
            <?php endif; ?>
            <a class="btn" href="court.php?venue=<?= $id ?>"><?= icon('settings') ?>Manage Court</a>
          </div>
        </div>
      </article>
    <?php endforeach; ?>

    <?php if ($pg['page'] === $pg['pages']): ?>
      <button type="button" class="vcard add-card" data-modal-open="addCourt">
        <span class="add-ic"><?= icon('plus') ?></span>
        <b>Add New Court</b>
        <small class="muted">Another venue under this same account</small>
      </button>
    <?php endif; ?>
  </div>
  <?= pager($pg, count($list)) ?>
<?php endif; ?>


<?php
// ---- Popups ----
echo venue_editor_modal('addCourt', $addIn, $addErrors, [
    'title'  => 'Add New Court',
    'sub'    => 'It will be added to <b>your account</b> with its own rates, GCash and monthly fee.',
    'action' => 'create',
    'open'   => $openAdd,
    'save'   => 'Add Court',
]);

foreach ($page as $v) {
    if ($v['system_status'] === 'suspended') {
        continue;
    }
    $isEdited = (int)$v['id'] === $editId;
    echo venue_editor_modal('edit' . (int)$v['id'],
        $isEdited ? $editIn : venue_form_values($v, $v['total_courts']),
        $isEdited ? $editErrors : [],
        [
            'title'  => 'Edit Court',
            'sub'    => e($v['name']) . ' · changes apply to this court only',
            'venue'  => $v,
            'action' => 'update',
            'open'   => $isEdited,
            'save'   => 'Save Changes',
        ]);
}

echo cropper_dialog();
page_end();
