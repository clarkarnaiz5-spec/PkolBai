<?php
// =====================================================================================
// Court Settings: ONE pickleball court (venue) of this Court Admin - the one chosen in the
// sidebar switcher or with "Manage Court" on My Courts (require_court_admin() checks ownership).
//   Can change: name, location, number of courts, description, publication, day/night rates,
//               opening hours, maximum booking length, GCash account, logo and cover photo
//               (Facebook-style, with crop / zoom / reposition), and each court's name and availability.
//   Set by the Main Admin only: Suspend / Activate and the monthly system payments.
// The venue id always comes from require_court_admin() - an id typed into the form or URL that
// belongs to another owner is refused there. While this venue is suspended everything here is
// view-only (checked on the server, not just hidden); the owner's other venues are not affected.
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
require '../includes/forms.php';
$venueId = require_court_admin();
$ownerId = (int)$_SESSION['user']['id'];

$suspended = venue_is_suspended();
$err = '';
$errCourt = '';
$courtIn = [];
$editIn = [];
$editErrors = [];


// =====================================================================================
// Save
// =====================================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $venue = owned_venue($venueId, $ownerId);

    if (!$venue) {
        flash('Access denied. That pickleball court is not linked to your account.', 'error');
        redirect('courts.php');

    } elseif ($suspended) {
        $err = 'This court is suspended. You cannot change it until the Main Admin activates it again.';

    } elseif ($action === 'update') {
        // ---- Edit Court popup: details, photos, rates & hours, GCash ----
        [$editIn, $editErrors] = owner_venue_read_input($_POST);
        if (!$editErrors) {
            $editErrors = update_owner_venue($venue, $editIn);
        }
        if (!$editErrors) {
            flash('Court information saved. Existing reservations keep the price they were booked with.');
            redirect('court.php' . (isset($_POST['tab']) ? '#' . preg_replace('/[^a-z]/', '', $_POST['tab']) : ''));
        }

    } elseif ($action === 'images') {
        // ---- Logo / cover photo from the header (only this venue) ----
        $err = update_venue_images($venueId);
        if (!$err) {
            flash(!empty($_POST['remove_profile_image']) || !empty($_POST['remove_cover_image']) ? 'Photo removed.' : 'Photo saved.');
            redirect('court.php');
        }

    } elseif ($action === 'publish' || $action === 'unpublish') {
        $err = set_venue_publication($venue, $action === 'publish');
        if (!$err) {
            flash($action === 'publish' ? 'Published: players can now find and book this court.' : 'Unpublished: players cannot see or book this court. Existing reservations are kept.');
            redirect('court.php');
        }

    } elseif ($action === 'court') {
        // ---- Rename / availability of ONE court of this venue ----
        $courtIn = ['court_id' => (int)($_POST['court_id'] ?? 0), 'court_name' => $_POST['court_name'] ?? '', 'status' => $_POST['status'] ?? ''];
        $errCourt = update_court($venueId, $courtIn['court_id'], $courtIn['court_name'], $courtIn['status']);
        if (!$errCourt) {
            flash('Court saved.');
            redirect('court.php#courts');
        }
    }
}


// =====================================================================================
// Page
// =====================================================================================
$v = owned_venue($venueId, $ownerId);
$courts = venue_courts($venueId);
$open = count(array_filter($courts, fn($c) => $c['status'] === 'available'));
$why = venue_unavailable_reason($v['status'], $v['system_status'], $open);
$gcash = venue_gcash($v);
$state = venue_publication($v);
$month = this_month();
$fee = venue_fee_status($venueId, $month);
$adminGcash = admin_gcash();
$upcoming = (int)scalar(
    "SELECT COUNT(*) FROM reservations r JOIN courts c ON c.id = r.court_id
     WHERE c.venue_id = ? AND r.status = 'reserved' AND r.end_at > NOW()",
    [$venueId]
);

// Header buttons
$actions = '';
if (!$suspended) {
    $actions .= '<button type="button" class="btn" data-modal-open="editVenue">' . icon('edit') . 'Edit Court</button>';
    $actions .= '<form method="post" data-confirm="' . e($state === 'published'
            ? 'Unpublish this court? Players will no longer see or book it. Existing reservations are kept.'
            : 'Publish this court? Players will be able to find and book its available courts.') . '">'
        . csrf_field() . '<input type="hidden" name="action" value="' . ($state === 'published' ? 'unpublish' : 'publish') . '">'
        . '<button class="btn out">' . icon($state === 'published' ? 'eye-off' : 'globe') . ($state === 'published' ? 'Unpublish' : 'Publish') . '</button></form>';
}

page_start('Court Settings', 'court', null,
    'Information, rates, hours, payment and courts of <b>' . e($v['name']) . '</b>. Changes here apply to this court only.',
    '<a class="btn ghost" href="courts.php">' . icon('layers') . 'All my courts</a>');
?>

<?php if ($err): ?><?= alert_html($err, 'error') ?><?php endif; ?>

<!-- Profile: cover photo + circular logo (photos editable unless suspended) -->
<?= venue_profile_header($v, [
    'editable' => !$suspended,
    'meta'     => '<div class="fb-meta">' . badge($state) . badge($fee, fmt_month($month) . ' fee ' . $fee)
        . '<span>' . icon('court') . count($courts) . ' court' . (count($courts) == 1 ? '' : 's') . '</span>'
        . '<span>' . icon('clock') . e(hours_text($v)) . '</span></div>',
    'actions'  => $actions,
]) ?>

<div class="avail <?= $why === '' ? 'yes' : 'no' ?> slim">
  <?= icon($why === '' ? 'check-circle' : 'ban') ?>
  <div>
    <?php if ($why === ''): ?>
      <b>Open for player reservations</b>
      <span><?= $open ?> of <?= count($courts) ?> court<?= count($courts) == 1 ? '' : 's' ?> can be booked.</span>
    <?php else: ?>
      <b>Players cannot book right now</b>
      <span><?= e($why) ?></span>
    <?php endif; ?>
  </div>
</div>

<div class="panel tabs-panel" data-tabs data-tabs-hash>
  <div class="tab-list" role="tablist">
    <button type="button" role="tab" data-tab="overview" aria-selected="true"><?= icon('info') ?><span>Overview</span></button>
    <button type="button" role="tab" data-tab="courts" aria-selected="false"><?= icon('court') ?><span>Courts</span><em class="count"><?= count($courts) ?></em></button>
    <button type="button" role="tab" data-tab="rates" aria-selected="false"><?= icon('clock') ?><span>Rates &amp; Hours</span></button>
    <button type="button" role="tab" data-tab="payment" aria-selected="false"><?= icon('wallet') ?><span>Payment</span></button>
  </div>

  <!-- Overview -->
  <section class="tab-panel" role="tabpanel" data-panel="overview">
    <div class="detail">
      <div><span>Pickleball Court Name</span><b><?= e($v['name']) ?></b></div>
      <div><span>Location</span><b><?= icon('pin') ?><?= e($v['location']) ?></b></div>
      <div><span>Publication</span><?= badge($state) ?></div>
      <div><span>Courts</span><b><?= icon('court') ?><?= $open ?> open of <?= count($courts) ?></b></div>
      <div><span>Upcoming bookings</span><b><?= icon('calendar') ?><?= $upcoming ?></b></div>
      <div><span><?= e(fmt_month($month)) ?> system fee</span><?= badge($fee) ?></div>
    </div>
    <h3 class="form-sub">Description</h3>
    <p class="desc-text"><?= $v['description'] ? nl2br(e($v['description'])) : '<span class="muted">No description yet.</span>' ?></p>
    <?php if (!$suspended): ?>
      <div class="panel-foot"><button type="button" class="btn out sm" data-modal-open="editVenue" data-modal-tab="details"><?= icon('edit') ?>Edit details</button></div>
    <?php endif; ?>
  </section>

  <!-- Individual courts -->
  <section class="tab-panel" role="tabpanel" data-panel="courts" id="courts" hidden>
    <p class="muted panel-lead">Each court has its own schedule. Set a court to Unavailable to stop new bookings on it, for example during repairs. Change the number of courts with <b>Edit Court</b>.</p>
    <?php if ($errCourt): ?><?= alert_html($errCourt, 'error') ?><?php endif; ?>
    <?= courts_table($courts, $suspended) ?>
  </section>

  <!-- Rates and hours -->
  <section class="tab-panel" role="tabpanel" data-panel="rates" hidden>
    <div class="rate-cards">
      <div class="rate"><?= icon('sun') ?><span>Day rate</span><b><?= money($v['day_price']) ?><small>/hr</small></b><small class="muted"><?= rate_hours_text('day') ?></small></div>
      <div class="rate night"><?= icon('moon') ?><span>Night rate</span><b><?= money($v['night_price']) ?><small>/hr</small></b><small class="muted"><?= rate_hours_text('night') ?></small></div>
      <div class="rate"><?= icon('clock') ?><span>Opening hours</span><b class="txt"><?= e(hours_text($v)) ?></b><small class="muted"><?= e(max_booking_text($v)) ?></small></div>
    </div>
    <?php if (!$suspended): ?>
      <div class="panel-foot">
        <button type="button" class="btn out sm" data-modal-open="editVenue" data-modal-tab="rates"><?= icon('edit') ?>Edit rates &amp; hours</button>
        <small class="muted">Existing reservations keep their price.</small>
      </div>
    <?php endif; ?>
  </section>

  <!-- Payment -->
  <section class="tab-panel" role="tabpanel" data-panel="payment" hidden>
    <div class="cols">
      <div>
        <h3 class="form-sub" style="margin-top:0">GCash for players of this court</h3>
        <?php if ($gcash): ?>
          <?= gcash_card($gcash) ?>
        <?php else: ?>
          <div class="soft-note"><?= icon('wallet') ?><span>GCash is <b>off</b>: players can only pay cash.</span></div>
        <?php endif; ?>
        <?php if (!$suspended): ?>
          <div class="panel-foot"><button type="button" class="btn out sm" data-modal-open="editVenue" data-modal-tab="payment"><?= icon('edit') ?>Edit GCash</button></div>
        <?php endif; ?>
      </div>
      <div>
        <h3 class="form-sub" style="margin-top:0">Monthly system fee <?= badge($fee) ?></h3>
        <p class="muted" style="margin-top:0"><?= e(fmt_month($month)) ?> for <b><?= e($v['name']) ?></b>: <?= $fee === 'paid' ? 'paid – thank you!' : 'not paid yet. Each court has its own monthly fee; an unpaid court can be suspended without affecting your other courts.' ?></p>
        <?php if ($fee !== 'paid' && $adminGcash): ?>
          <?= gcash_card($adminGcash) ?>
        <?php endif; ?>
      </div>
    </div>
  </section>
</div>

<?php
if (!$suspended) {
    echo venue_editor_modal('editVenue', $editErrors ? $editIn : venue_form_values($v, count($courts)), $editErrors, [
        'title'  => 'Edit Court',
        'sub'    => e($v['name']) . ' · changes apply to this court only',
        'venue'  => $v,
        'action' => 'update',
        'open'   => (bool)$editErrors,
        'save'   => 'Save Changes',
    ]);
    echo court_edit_modal('court', $errCourt, $courtIn);
    echo cropper_dialog();
}

page_end();
