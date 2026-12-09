<?php
// =====================================================================================
// Payments: GCash account details, payment status and payment screenshots
// =====================================================================================
// Who receives which payment:
//   * Player reservations and Open Play registrations  -> the VENUE's GCash
//     (venues.gcash_name / gcash_number, set by its Court Admin on My Court)
//   * Registrations for a PLAYER-organized event        -> the ORGANIZER's GCash
//     (tournaments.organizer_gcash_name / number; the organizer verifies them)
//   * The venue's monthly system fee                    -> the MAIN ADMIN's GCash
//     (settings: admin_gcash_name / admin_gcash_number, set on Main Admin > Settings)
// No GCash number is written in the source code.
//
// Payment workflow (unchanged): a player's payment is saved as Unpaid. When the player sends
// a GCash reference number or screenshot it is shown as "Pending verification" until the
// Court Admin checks it and marks it Paid. Cash stays Unpaid until the Court Admin marks it Paid.
// =====================================================================================


// ---------- GCash numbers ----------

// "0917 123 4567", "+63 917-123-4567", "639171234567" -> "09171234567"; null when it is not a PH mobile number.
function gcash_normalize($n)
{
    $n = preg_replace('/[\s\-().]/', '', (string)$n);
    if (preg_match('/^\+?639(\d{9})$/', $n, $m)) {
        $n = '09' . $m[1];
    }
    return preg_match('/^09\d{9}$/', $n) ? $n : null;
}

// "09171234567" -> "0917 123 4567"
function gcash_format($n)
{
    return preg_match('/^(\d{4})(\d{3})(\d{4})$/', (string)$n, $m) ? "$m[1] $m[2] $m[3]" : (string)$n;
}

// Validates a GCash name + number pair from a form. Both empty = "GCash turned off".
// Returns [name, number, error].
function gcash_read_input($name, $number)
{
    $name   = trim((string)$name);
    $number = trim((string)$number);

    if ($name === '' && $number === '') {
        return [null, null, ''];
    }
    if ($name === '' || mb_strlen($name) > 100) {
        return [$name, $number, 'Please enter the GCash account name (up to 100 characters).'];
    }
    $normal = gcash_normalize($number);
    if ($normal === null) {
        return [$name, $number, 'Please enter a valid GCash mobile number, for example 0917 123 4567.'];
    }
    return [$name, $normal, ''];
}

// GCash details of a venue, or null when the Court Admin has not set them (GCash cannot be used then).
function venue_gcash($v)
{
    $number = gcash_normalize($v['gcash_number'] ?? '');
    $name   = trim((string)($v['gcash_name'] ?? ''));
    return ($number && $name !== '') ? ['name' => $name, 'number' => $number] : null;
}


// ---------- System settings ----------

function setting($key, $default = null)
{
    $v = scalar("SELECT setting_value FROM settings WHERE setting_key = ?", [$key]);
    return $v === false || $v === null ? $default : $v;
}

function save_setting($key, $value)
{
    global $pdo;
    $pdo->prepare(
        "INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
    )->execute([$key, $value]);
}

// The Main Admin's GCash (monthly system fee), or null when not set.
function admin_gcash()
{
    return venue_gcash([
        'gcash_name'   => setting('admin_gcash_name'),
        'gcash_number' => setting('admin_gcash_number'),
    ]);
}


// ---------- Payment status ----------

// paid / pending / unpaid for a reservation or registration row
// (pending = GCash, not yet verified, but the player already sent a reference or screenshot).
function payment_state($r)
{
    if (($r['payment_status'] ?? '') === 'paid') {
        return 'paid';
    }
    if (($r['payment_method'] ?? '') === 'gcash' && (!empty($r['payment_reference']) || !empty($r['payment_proof']))) {
        return 'pending';
    }
    return 'unpaid';
}

function payment_badge($r)
{
    $state = payment_state($r);
    $labels = ['paid' => 'Paid', 'pending' => 'Pending verification', 'unpaid' => 'Unpaid'];
    return badge($state, $labels[$state]);
}

function payment_state_label($r)
{
    return ['paid' => 'Paid', 'pending' => 'Pending verification', 'unpaid' => 'Unpaid'][payment_state($r)];
}

function valid_reference($ref)
{
    return (bool)preg_match('/^[A-Za-z0-9\- ]{6,30}$/', $ref);
}


// ---------- Shown on payment pages ----------

// The GCash account box with a Copy Number button.
//   $gc     = venue_gcash() / admin_gcash() result
//   $amount = amount to send (null = not shown); $amountId = id of the amount element (updated by JS)
function gcash_card($gc, $amount = null, $amountId = '')
{
    ob_start(); ?>
<div class="gcash-card">
  <div class="gcash-head"><?= icon('wallet') ?><b>Send your payment by GCash</b></div>
  <dl>
    <div><dt>Account name</dt><dd><?= e($gc['name']) ?></dd></div>
    <div>
      <dt>GCash number</dt>
      <dd class="gcash-number">
        <span><?= e(gcash_format($gc['number'])) ?></span>
        <button type="button" class="btn sm out" data-copy="<?= e($gc['number']) ?>"><?= icon('copy') ?>Copy Number</button>
      </dd>
    </div>
    <?php if ($amount !== null): ?>
      <div><dt>Amount</dt><dd class="gcash-amount"<?= $amountId ? ' id="' . e($amountId) . '"' : '' ?>><?= money($amount) ?></dd></div>
    <?php endif; ?>
  </dl>
</div>
<?php
    return ob_get_clean();
}

// Payment method choice + GCash instructions (reference number, screenshot) + Cash note.
// Used by the reservation page and the Open Play pages (the form needs enctype="multipart/form-data").
//   $gc     = GCash of whoever is paid (null = GCash not available), $amount = fixed amount or null
//   $payee  = 'court' or 'organizer' (who receives and verifies the payment; changes the wording only)
function payment_fields($gc, $amount = null, $amountId = '', $cashNote = 'Pay in cash at the venue.', $payee = 'court')
{
    $who = $payee === 'organizer' ? 'the organizer' : 'the court';
    ob_start(); ?>
<h2 class="sub-h">Payment method</h2>
<div class="pay-opts" role="radiogroup" aria-label="Payment method">
  <label class="pay">
    <input type="radio" name="payment_method" value="gcash" required <?= $gc ? '' : 'disabled' ?>>
    <span><?= icon('wallet') ?>GCash</span>
  </label>
  <label class="pay">
    <input type="radio" name="payment_method" value="cash" required>
    <span><?= icon('wallet') ?>Cash</span>
  </label>
</div>

<?php if (!$gc): ?>
  <div class="notice warn"><?= icon('alert') ?><div>GCash is not available here yet: <?= $payee === 'organizer' ? 'the organizer has not added GCash details' : 'this court has not added its GCash account details' ?>. Please choose <b>Cash</b>.</div></div>
<?php else: ?>
  <div id="gcash-box" class="notice" hidden>
    <?= icon('info') ?>
    <div class="grow">
      <?= gcash_card($gc, $amount, $amountId) ?>
      <ol class="pay-steps">
        <li>Open GCash and send the exact amount to the number above.</li>
        <li>Enter the reference number from your GCash receipt below, and attach a screenshot if you like.</li>
        <li>Confirm. Your payment shows as <b>Pending verification</b> until <?= $who ?> checks it and marks it <b>Paid</b>.</li>
      </ol>
      <div class="grid tight">
        <div>
          <label for="ref">GCash reference number</label>
          <input name="payment_reference" id="ref" maxlength="30" placeholder="e.g. 1234 567 890123">
          <span class="hint">Optional now. You can add it later from My Reservations.</span>
        </div>
        <div>
          <label for="proof">Payment screenshot (optional)</label>
          <input type="file" name="payment_proof" id="proof" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-max="<?= PAYMENT_PROOF_MAX_MB * 1048576 ?>">
          <span class="hint">JPG, PNG or WebP, up to <?= PAYMENT_PROOF_MAX_MB ?> MB.</span>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<div id="cash-box" class="notice" hidden><?= icon('info') ?><div><?= e($cashNote) ?> Your booking shows as <b>Unpaid</b> until <?= $who ?> marks it as paid.</div></div>
<?php
    return ob_get_clean();
}

// Reads the payment part of a booking form. Returns [method, reference|null, error].
function payment_read_input($gc)
{
    $pm  = $_POST['payment_method'] ?? '';
    $ref = trim($_POST['payment_reference'] ?? '');

    if (!in_array($pm, ['cash', 'gcash'], true)) {
        return [null, null, 'Please select a payment method.'];
    }
    if ($pm === 'gcash' && !$gc) {
        return [null, null, 'GCash is not available here because the GCash details are missing. Please choose Cash.'];
    }
    if ($pm === 'gcash' && $ref !== '' && !valid_reference($ref)) {
        return [null, null, 'GCash reference number should be 6–30 letters/numbers.'];
    }
    if ($pm !== 'gcash' || $ref === '') {
        $ref = null;
    }
    return [$pm, $ref, ''];
}


// ---------- Payment screenshots (private files) ----------

// Sends a stored payment screenshot to the browser. The caller has already checked who may see it.
function send_payment_proof($path)
{
    $abs = dirname(__DIR__) . '/' . $path;
    if (!preg_match('#^uploads/payments/[a-f0-9]{32}\.(jpg|png|webp)$#', (string)$path, $m) || !is_file($abs)) {
        http_response_code(404);
        exit('Screenshot not found.');
    }

    $types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    header('Content-Type: ' . $types[$m[1]]);
    header('Content-Length: ' . filesize($abs));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    header('Content-Disposition: inline; filename="payment-proof.' . $m[1] . '"');
    readfile($abs);
    exit;
}

// Link to view a payment screenshot. $area = 'user' or 'court_admin', $type = 'reservation' or 'registration'.
function proof_link($area, $type, $id)
{
    $url = BASE . '/' . $area . '/payment_proof.php?type=' . $type . '&id=' . (int)$id;
    return '<a class="proof-link" href="' . e($url) . '" target="_blank" rel="noopener">' . icon('image') . 'Screenshot</a>';
}

// Small text under a payment: method, reference and screenshot link.
function payment_details_html($r, $area, $type)
{
    $out = pay_method_label($r['payment_method']);
    if (!empty($r['payment_reference'])) {
        $out .= '<br><small class="muted">Ref: ' . e($r['payment_reference']) . '</small>';
    }
    if (!empty($r['payment_proof'])) {
        $out .= '<br><small>' . proof_link($area, $type, $r['id']) . '</small>';
    }
    return $out;
}
