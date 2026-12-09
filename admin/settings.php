<?php
// =====================================================================================
// Settings (Main Admin): the Main Admin's GCash account for the venues' monthly system fee.
// Court Admins see it on their dashboard. Player payments go to each venue's own GCash
// (set by its Court Admin on My Court), never to this account.
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
require_admin();

$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    [$name, $number, $err] = gcash_read_input($_POST['gcash_name'] ?? '', $_POST['gcash_number'] ?? '');
    if (!$err) {
        save_setting('admin_gcash_name', $name);
        save_setting('admin_gcash_number', $number);
        flash($number ? 'GCash details saved. Court Admins now see ' . gcash_format($number) . ' for the monthly system fee.' : 'GCash details removed.');
        redirect('settings.php');
    }
}

$current = admin_gcash();
$in = $err
    ? ['gcash_name' => $_POST['gcash_name'] ?? '', 'gcash_number' => $_POST['gcash_number'] ?? '']
    : ['gcash_name' => $current['name'] ?? '', 'gcash_number' => $current ? gcash_format($current['number']) : ''];

// Venues without a GCash account for player payments (for information only)
$noGcash = rows("SELECT id, name FROM venues WHERE gcash_number IS NULL OR gcash_number = '' OR gcash_name IS NULL OR gcash_name = '' ORDER BY name");

page_start('Settings', 'settings', null, 'Payment details used by the system.');
?>

<div class="cols">
  <div class="panel">
    <h2>Main Admin GCash (monthly system fee)</h2>
    <p class="muted">Court Admins pay their monthly system fee to this account. It is shown on their dashboard with a Copy Number button.</p>
    <?php if ($err): ?><?= alert_html($err, 'error') ?><?php endif; ?>

    <form method="post">
      <?= csrf_field() ?>
      <div class="grid">
        <div>
          <label for="gName">GCash account name</label>
          <input name="gcash_name" id="gName" maxlength="100" placeholder="e.g. Juan Dela Cruz" value="<?= e($in['gcash_name']) ?>">
        </div>
        <div>
          <label for="gNumber">GCash mobile number</label>
          <input name="gcash_number" id="gNumber" maxlength="16" inputmode="tel" placeholder="09XX XXX XXXX" value="<?= e($in['gcash_number']) ?>">
          <span class="hint">11-digit number starting with 09 (or +63 9…). Leave both empty to remove.</span>
        </div>
      </div>
      <div class="form-actions"><button class="btn"><?= icon('wallet') ?>Save GCash details</button></div>
    </form>

    <?php if ($current): ?>
      <h2 class="sub-h" style="margin-top:22px">Preview</h2>
      <?= gcash_card($current) ?>
    <?php endif; ?>
  </div>

  <div class="panel">
    <h2>Player payments</h2>
    <p class="muted">Players pay reservations and Open Play registrations directly to each court's own GCash account, set by its Court Admin on My Court.</p>
    <?php if ($noGcash): ?>
      <p>These courts have <b>no GCash details</b> yet, so their players can only pay in cash:</p>
      <ul class="plain-list">
        <?php foreach ($noGcash as $v): ?>
          <li><a href="court.php?id=<?= (int)$v['id'] ?>"><?= e($v['name']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <div class="empty-in"><?= icon('check-circle') ?><span>Every court has GCash details.</span></div>
    <?php endif; ?>
  </div>
</div>

<?php page_end();
