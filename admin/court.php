<?php
// =====================================================================================
// Manage ONE pickleball court (venue): venue details and prices, its individual courts,
// its owner (Court Admin account), Suspend / Activate, and the monthly system payments.
// Suspending changes ONLY this venue: the owner's other venues keep working.
// Reservation records live in the Reservations menu.
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
require '../includes/forms.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);
$venue = row("SELECT * FROM venues WHERE id = ?", [$id]);
if (!$venue) {
    flash('Pickleball court not found.', 'error');
    redirect('courts.php');
}
$owner = $venue['owner_id'] ? row("SELECT * FROM users WHERE id = ? AND role = 'court_admin'", [$venue['owner_id']]) : null;

$errVenue = '';
$errAdmin = '';
$errPay = '';
$errCourt = '';
$courtIn = [];
$vIn = $venue + ['number_of_courts' => (int)scalar("SELECT COUNT(*) FROM courts WHERE venue_id = ?", [$id])];
$aIn = $owner ?: ['name' => '', 'email' => '', 'contact_number' => ''];
$payIn = [];


// =====================================================================================
// Actions
// =====================================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    // ---- Suspend / Activate (only this venue's system_status changes; nothing is deleted) ----
    if ($action === 'status') {
        $to = $_POST['status'] ?? '';
        if (set_venue_system_status($id, $to)) {
            flash($to === 'suspended'
                ? 'Court suspended. Players cannot make new reservations and the owner cannot reopen it. The owner\'s other courts are not affected. No data was deleted.'
                : 'Court activated. Its available courts can be booked again.');
        }
        redirect("court.php?id=$id");
    }

    // ---- Edit venue information (and the number of courts) ----
    if ($action === 'venue') {
        [$vIn, $errVenue] = venue_read_input($_POST);
        $vIn += $venue;
        if (!$errVenue) {
            try {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE venues SET name = ?, location = ?, description = ?, day_price = ?, night_price = ?, status = ? WHERE id = ?")
                    ->execute([$vIn['name'], $vIn['location'], $vIn['description'], $vIn['day_price'], $vIn['night_price'], $vIn['status'], $id]);
                $errVenue = set_court_count($id, $vIn['number_of_courts']);
                if ($errVenue) {
                    $pdo->rollBack();
                } else {
                    $pdo->commit();
                }
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $ex;
            }
            if (!$errVenue) {
                flash('Pickleball court information updated. Changing prices does not change existing reservations.');
                redirect("court.php?id=$id");
            }
        }
    }

    // ---- Owner account (edit, reset password - or create one if the venue has no owner) ----
    if ($action === 'account') {
        [$aIn, $errAdmin] = court_admin_read_input($_POST);
        $pw = (string)($_POST['new_password'] ?? '');

        if (!$errAdmin && ($pw !== '' || !$owner) && strlen($pw) < 8) {
            $errAdmin = 'Password must be at least 8 characters.';
        }
        if (!$errAdmin && scalar("SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?", [$aIn['email'], $owner['id'] ?? 0])) {
            $errAdmin = 'That email is already used by another account. To give this court to that Court Admin, use “Change owner”.';
        }

        if (!$errAdmin) {
            try {
                $pdo->beginTransaction();
                if ($owner) {
                    $pdo->prepare("UPDATE users SET name = ?, email = ?, contact_number = ? WHERE id = ? AND role = 'court_admin'")
                        ->execute([$aIn['name'], $aIn['email'], $aIn['contact_number'], $owner['id']]);
                    if ($pw !== '') {
                        $pdo->prepare("UPDATE users SET password = ? WHERE id = ? AND role = 'court_admin'")
                            ->execute([password_hash($pw, PASSWORD_DEFAULT), $owner['id']]);
                    }
                } else {
                    $pdo->prepare(
                        "INSERT INTO users (name, email, password, role, contact_number, status)
                         VALUES (?, ?, ?, 'court_admin', ?, 'active')"
                    )->execute([$aIn['name'], $aIn['email'], password_hash($pw, PASSWORD_DEFAULT), $aIn['contact_number']]);
                    $pdo->prepare("UPDATE venues SET owner_id = ? WHERE id = ?")->execute([(int)$pdo->lastInsertId(), $id]);
                }
                $pdo->commit();
                flash('Court Admin account saved.' . ($pw !== '' ? ' The new password is active now.' : ''));
                redirect("court.php?id=$id#owner");
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($ex->getCode() != 23000) {
                    throw $ex;
                }
                $errAdmin = 'That email is already used by another account.';
            }
        }
    }

    // ---- Change owner: give this venue (and its records) to another existing Court Admin ----
    if ($action === 'transfer') {
        $to = (int)($_POST['owner_id'] ?? 0);
        $new = row("SELECT id, name FROM users WHERE id = ? AND role = 'court_admin'", [$to]);
        if (!$new) {
            $errAdmin = 'Please choose a Court Admin.';
        } else {
            $pdo->prepare("UPDATE venues SET owner_id = ? WHERE id = ?")->execute([$new['id'], $id]);
            flash("“{$venue['name']}” now belongs to {$new['name']}. Its courts, reservations and payments moved with it.");
            redirect("court.php?id=$id#owner");
        }
    }

    // ---- Rename / Available-Unavailable for ONE individual court ----
    if ($action === 'court') {
        $courtIn = ['court_id' => (int)($_POST['court_id'] ?? 0), 'court_name' => $_POST['court_name'] ?? '', 'status' => $_POST['status'] ?? ''];
        $errCourt = update_court($id, $courtIn['court_id'], $courtIn['court_name'], $courtIn['status']);
        if (!$errCourt) {
            flash('Court saved.');
            redirect("court.php?id=$id#courts");
        }
    }

    // ---- Record / update a monthly system payment (one row per venue per month) ----
    if ($action === 'payment') {
        $payIn = [
            'month'     => $_POST['month'] ?? '',
            'amount'    => $_POST['amount'] ?? '',
            'status'    => $_POST['pay_status'] ?? '',
            'date'      => trim($_POST['payment_date'] ?? ''),
            'reference' => trim($_POST['reference'] ?? ''),
        ];
        $m = month_start($payIn['month']);

        if (!$m) {
            $errPay = 'Please choose a valid month.';
        } elseif (!is_numeric($payIn['amount']) || $payIn['amount'] <= 0 || $payIn['amount'] > 10000000) {
            $errPay = 'Enter a valid amount greater than 0.';
        } elseif (!in_array($payIn['status'], ['paid', 'unpaid'], true)) {
            $errPay = 'Invalid payment status.';
        } elseif ($payIn['date'] !== '' && !valid_date($payIn['date'])) {
            $errPay = 'Invalid payment date.';
        } elseif (strlen($payIn['reference']) > 100) {
            $errPay = 'Reference is too long.';
        }

        if (!$errPay) {
            $paid = $payIn['status'] === 'paid';
            $date = $paid ? ($payIn['date'] ?: date('Y-m-d')) : null;
            $pdo->prepare(
                "INSERT INTO venue_payments (venue_id, amount, payment_month, payment_date, status, reference)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE amount = VALUES(amount), payment_date = VALUES(payment_date),
                                         status = VALUES(status), reference = VALUES(reference)"
            )->execute([$id, $payIn['amount'], $m, $date, $payIn['status'], $payIn['reference'] ?: null]);

            flash('Payment for ' . fmt_month($m) . ' saved as ' . ucfirst($payIn['status']) . '.'
                . ($paid && $venue['system_status'] === 'suspended' ? ' Remember to Activate the court.' : ''));
            redirect("court.php?id=$id#payments");
        }
    }

    // ---- Quick Mark Paid / Unpaid on a payment row ----
    if ($action === 'pay_toggle') {
        $to = ($_POST['status'] ?? '') === 'paid' ? 'paid' : 'unpaid';
        $pdo->prepare("UPDATE venue_payments SET status = ?, payment_date = ? WHERE id = ? AND venue_id = ?")
            ->execute([$to, $to === 'paid' ? date('Y-m-d') : null, (int)($_POST['payment_id'] ?? 0), $id]);
        flash("Payment marked as $to.");
        redirect("court.php?id=$id#payments");
    }
}


// =====================================================================================
// Page
// =====================================================================================
$venue      = row("SELECT * FROM venues WHERE id = ?", [$id]);
$courts     = venue_courts($id);
$payments   = rows("SELECT * FROM venue_payments WHERE venue_id = ? ORDER BY payment_month DESC", [$id]);
$month      = this_month();
$curPaid    = venue_fee_status($id, $month) === 'paid';
$suspended  = $venue['system_status'] === 'suspended';
$lastAmount = $payments ? $payments[0]['amount'] : '';
$resCount   = (int)scalar("SELECT COUNT(*) FROM reservations r JOIN courts c ON c.id = r.court_id WHERE c.venue_id = ?", [$id]);
$eventCount = (int)scalar("SELECT COUNT(*) FROM tournaments WHERE venue_id = ?", [$id]);
$gcash      = venue_gcash($venue);
$ownerVenues = $owner ? rows("SELECT id, name, status, system_status FROM venues WHERE owner_id = ? AND id <> ? ORDER BY name", [$owner['id'], $id]) : [];
$otherAdmins = rows("SELECT id, name, email FROM users WHERE role = 'court_admin' AND id <> ? ORDER BY name", [$owner['id'] ?? 0]);
$tabErr = $errCourt ? 'courts' : ($errAdmin ? 'owner' : ($errPay ? 'payments' : ''));

page_start($venue['name'], 'courts', 'Court Details', icon('pin') . ' ' . e($venue['location']) . ($owner ? ' · owned by ' . e($owner['name']) : ' · no owner yet'),
    '<a class="btn ghost" href="courts.php">' . icon('back') . 'All courts</a>');
?>

<?php if ($suspended): ?>
  <?= alert_html('<b>This court is suspended.</b> Players cannot book any of its courts or register for its Open Play tournaments. Existing records and the owner account are kept; the owner can still log in to view them but cannot reopen it. The owner\'s other courts keep working. Activate it again after payment.', 'error', false, true) ?>
<?php elseif (!$curPaid): ?>
  <?= alert_html('The ' . e(fmt_month($month)) . ' system fee of this court is <b>unpaid</b>. If it is not paid, you can suspend this court only.', 'warn', false, true) ?>
<?php endif; ?>

<!-- Summary -->
<div class="panel summary-bar">
  <div class="name-cell">
    <?= venue_logo($venue, 'lg') ?>
    <div>
      <h2><?= e($venue['name']) ?></h2>
      <div class="fb-meta" style="margin-top:6px">
        <?= publication_badge($venue) ?>
        <?= badge($curPaid ? 'paid' : 'unpaid', fmt_month($month) . ' fee ' . ($curPaid ? 'paid' : 'unpaid')) ?>
        <span><?= icon('court') ?><?= count($courts) ?> court<?= count($courts) == 1 ? '' : 's' ?></span>
        <span><?= icon('list') ?><?= $resCount ?> reservation<?= $resCount == 1 ? '' : 's' ?></span>
        <span><?= icon('trophy') ?><?= $eventCount ?> Open Play</span>
      </div>
    </div>
  </div>
  <div class="page-actions">
    <button type="button" class="btn out" data-modal-open="editVenue"><?= icon('edit') ?>Edit information</button>
    <form method="post" data-confirm="<?= $suspended ? 'Activate this court? Its available courts can be booked again.' : 'Suspend this court? Players cannot make new reservations. The owner\'s other courts are not affected. Nothing is deleted.' ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="status">
      <input type="hidden" name="status" value="<?= $suspended ? 'active' : 'suspended' ?>">
      <button class="btn <?= $suspended ? '' : 'red' ?>"><?= icon($suspended ? 'check-circle' : 'ban') ?><?= $suspended ? 'Activate Court' : 'Suspend Court' ?></button>
    </form>
  </div>
</div>

<div class="panel tabs-panel" data-tabs data-tabs-hash<?= $tabErr ? ' data-tab-initial="' . $tabErr . '"' : '' ?>>
  <div class="tab-list" role="tablist">
    <button type="button" role="tab" data-tab="overview" aria-selected="true"><?= icon('info') ?><span>Overview</span></button>
    <button type="button" role="tab" data-tab="courts" aria-selected="false"><?= icon('court') ?><span>Courts</span><em class="count"><?= count($courts) ?></em></button>
    <button type="button" role="tab" data-tab="owner" aria-selected="false"><?= icon('user') ?><span>Owner</span></button>
    <button type="button" role="tab" data-tab="payments" aria-selected="false"><?= icon('wallet') ?><span>System payments</span></button>
  </div>

  <!-- Overview -->
  <section class="tab-panel" role="tabpanel" data-panel="overview">
    <?php if ($errVenue): ?><?= alert_html($errVenue, 'error') ?><?php endif; ?>
    <div class="detail">
      <div><span>Location</span><b><?= icon('pin') ?><?= e($venue['location']) ?></b></div>
      <div><span>Day rate</span><b><?= icon('sun') ?><?= money($venue['day_price']) ?>/hr</b><small class="muted"><?= rate_hours_text('day') ?></small></div>
      <div><span>Night rate</span><b><?= icon('moon') ?><?= money($venue['night_price']) ?>/hr</b><small class="muted"><?= rate_hours_text('night') ?></small></div>
      <div><span>Opening hours</span><b><?= icon('clock') ?><?= e(hours_text($venue)) ?></b><small class="muted"><?= e(max_booking_text($venue)) ?></small></div>
      <div><span>Player GCash</span><b><?= icon('wallet') ?><?= $gcash ? e(gcash_format($gcash['number'])) : 'Not set' ?></b><small class="muted"><?= $gcash ? e($gcash['name']) : 'Cash only' ?></small></div>
      <div><span>Registered</span><b><?= fmt_d($venue['created_at']) ?></b></div>
    </div>
    <?php if ($venue['description']): ?>
      <h3 class="form-sub">Description</h3>
      <p class="desc-text"><?= nl2br(e($venue['description'])) ?></p>
    <?php endif; ?>
  </section>

  <!-- Individual courts -->
  <section class="tab-panel" role="tabpanel" data-panel="courts" hidden>
    <p class="muted panel-lead">Players choose one of these courts when booking, so each court has its own schedule.</p>
    <?php if ($errCourt): ?><?= alert_html($errCourt, 'error') ?><?php endif; ?>
    <?= courts_table($courts) ?>
  </section>

  <!-- Owner -->
  <section class="tab-panel" role="tabpanel" data-panel="owner" hidden>
    <?php if ($errAdmin): ?><?= alert_html($errAdmin, 'error') ?><?php endif; ?>
    <?php if (!$owner): ?>
      <?= alert_html('This court has no owner yet. Create a Court Admin account below, or give it to an existing Court Admin.', 'warn') ?>
    <?php else: ?>
      <div class="owner-card">
        <span class="avatar lg"><?= e(initials($owner['name'])) ?></span>
        <div>
          <b><?= e($owner['name']) ?></b> <?= badge($owner['status']) ?><br>
          <small class="muted"><?= e($owner['email']) ?> · <?= e($owner['contact_number']) ?> · since <?= fmt_d($owner['created_at']) ?></small>
          <?php if ($ownerVenues): ?>
            <p class="muted" style="margin:8px 0 0">Also owns:
              <?php foreach ($ownerVenues as $i => $ov): ?><?= $i ? ', ' : '' ?><a href="court.php?id=<?= (int)$ov['id'] ?>"><?= e($ov['name']) ?></a><?php endforeach; ?>
            </p>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="accordion">
      <details class="acc" <?= $errAdmin && ($_POST['action'] ?? '') === 'account' || !$owner ? 'open' : '' ?>>
        <summary><?= icon('edit') ?><?= $owner ? 'Edit account / reset password' : 'Create Court Admin account' ?><?= icon('chevron', 'acc-caret') ?></summary>
        <form method="post" class="acc-body">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="account">
          <?php if ($owner && $ownerVenues): ?>
            <p class="hint" style="margin-top:0">This account also manages <?= count($ownerVenues) ?> other court<?= count($ownerVenues) == 1 ? '' : 's' ?>; changes apply to all of them.</p>
          <?php endif; ?>
          <div class="grid">
            <div>
              <label for="aName">Name</label>
              <input name="admin_name" id="aName" required maxlength="100" value="<?= e($aIn['name']) ?>">
            </div>
            <div>
              <label for="aEmail">Email</label>
              <input type="email" name="admin_email" id="aEmail" required maxlength="150" value="<?= e($aIn['email']) ?>">
            </div>
            <div>
              <label for="aContact">Contact Number</label>
              <input name="admin_contact" id="aContact" required maxlength="20" inputmode="tel" value="<?= e($aIn['contact_number']) ?>">
            </div>
            <div>
              <label for="pw_new_password"><?= $owner ? 'Reset password (optional)' : 'Password' ?></label>
              <?= password_input('new_password', 'autocomplete="new-password" ' . ($owner ? 'placeholder="Leave blank to keep current"' : 'required minlength="8"')) ?>
            </div>
          </div>
          <button class="btn"><?= icon('check') ?>Save Court Admin</button>
        </form>
      </details>

      <?php if ($otherAdmins): ?>
        <details class="acc" <?= $errAdmin && ($_POST['action'] ?? '') === 'transfer' ? 'open' : '' ?>>
          <summary><?= icon('swap') ?>Change owner<?= icon('chevron', 'acc-caret') ?></summary>
          <form method="post" class="acc-body" data-confirm="Give “<?= e($venue['name']) ?>” to the selected Court Admin? Its courts, reservations, Open Play and payments move with it. The current owner will no longer see it.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="transfer">
            <div class="grid">
              <div class="full">
                <label for="newOwner">New owner</label>
                <select name="owner_id" id="newOwner" required>
                  <option value="">Choose a Court Admin…</option>
                  <?php foreach ($otherAdmins as $o): ?>
                    <option value="<?= (int)$o['id'] ?>"><?= e($o['name'] . ' – ' . $o['email']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <button class="btn out"><?= icon('swap') ?>Change owner</button>
          </form>
        </details>
      <?php endif; ?>
    </div>
  </section>

  <!-- Monthly system payments -->
  <section class="tab-panel" role="tabpanel" data-panel="payments" hidden>
    <div class="head">
      <p class="muted" style="margin:0"><?= e(fmt_month($month)) ?>: <?= badge($curPaid ? 'paid' : 'unpaid') ?> — the system fee of this court only, not player payments.</p>
      <button type="button" class="btn sm" data-modal-open="payModal"><?= icon('plus') ?>Record payment</button>
    </div>
    <div class="tw">
      <table>
        <thead><tr><th>Month</th><th>Amount</th><th>Status</th><th>Payment Date</th><th>Reference</th><th class="actions-col"><span class="sr">Actions</span></th></tr></thead>
        <tbody>
          <?php foreach ($payments as $p): ?>
            <?php $to = $p['status'] === 'paid' ? 'unpaid' : 'paid'; ?>
            <tr>
              <td><b><?= e(fmt_month($p['payment_month'])) ?></b></td>
              <td><?= money($p['amount']) ?></td>
              <td><?= badge($p['status']) ?></td>
              <td><?= fmt_d($p['payment_date']) ?></td>
              <td><?= e($p['reference'] ?: '—') ?></td>
              <td class="actions">
                <form method="post" class="inline" data-confirm="Mark <?= e(fmt_month($p['payment_month'])) ?> as <?= $to ?>?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="pay_toggle">
                  <input type="hidden" name="payment_id" value="<?= (int)$p['id'] ?>">
                  <input type="hidden" name="status" value="<?= $to ?>">
                  <button class="btn sm <?= $to === 'paid' ? '' : 'out' ?>">Mark <?= ucfirst($to) ?></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$payments) echo empty_row(6, 'No payment records yet. A month with no record counts as unpaid.'); ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<!-- Popups -->
<?php modal_begin('editVenue', 'Edit court information', [
    'size' => 'lg',
    'open' => $errVenue !== '',
    'sub'  => 'Raising the number of courts adds new courts. Lowering it removes the newest courts only if they have no reservations.',
]); ?>
  <input type="hidden" name="action" value="venue">
  <?php if ($errVenue): ?><?= alert_html($errVenue, 'error') ?><?php endif; ?>
  <div class="grid"><?= venue_fields($vIn, 'ed') ?></div>
<?php modal_finish('Save Court Information'); ?>

<?php modal_begin('payModal', 'Record monthly system payment', [
    'open' => $errPay !== '',
    'sub'  => 'Saving a month that already exists updates it.',
]); ?>
  <input type="hidden" name="action" value="payment">
  <?php if ($errPay): ?><?= alert_html($errPay, 'error') ?><?php endif; ?>
  <div class="grid">
    <div>
      <label for="pMonth">Month</label>
      <input type="month" name="month" id="pMonth" required value="<?= e($payIn['month'] ?? date('Y-m')) ?>">
    </div>
    <div>
      <label for="pAmount">Amount</label>
      <input type="number" name="amount" id="pAmount" min="0.01" step="0.01" required value="<?= e($payIn['amount'] ?? $lastAmount) ?>">
    </div>
    <div>
      <label for="pStatus">Payment Status</label>
      <select name="pay_status" id="pStatus">
        <option value="paid" <?= ($payIn['status'] ?? 'paid') === 'paid' ? 'selected' : '' ?>>Paid</option>
        <option value="unpaid" <?= ($payIn['status'] ?? '') === 'unpaid' ? 'selected' : '' ?>>Unpaid</option>
      </select>
    </div>
    <div>
      <label for="pDate">Payment Date (if paid)</label>
      <input type="date" name="payment_date" id="pDate" value="<?= e($payIn['date'] ?? '') ?>">
      <span class="hint">Leave blank to use today.</span>
    </div>
    <div class="full">
      <label for="pRef">Reference (optional)</label>
      <input name="reference" id="pRef" maxlength="100" value="<?= e($payIn['reference'] ?? '') ?>">
    </div>
  </div>
<?php modal_finish('Save Payment'); ?>

<?= court_edit_modal('court', $errCourt, $courtIn) ?>

<?php page_end();
