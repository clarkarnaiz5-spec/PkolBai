<?php
// =====================================================================================
// Public homepage. Visitors see what the system does and the courts they can book;
// logged-in users get a button back to their own area (the login redirection rules are unchanged).
// =====================================================================================
require 'config.php';

$role = session_role();
$u = $role ? load_account('u.id = ?', $_SESSION['user']['id']) : null;
if ($u && account_block_message($u)) {
    unset($_SESSION['user']);
    $u = null;
    $role = null;
}
if ($u) {
    $u = session_user($u);
}

// Courts that players can book right now (published, not suspended, with at least one open court),
// shown with the logo and cover photo their owner uploaded
$venues = rows(
    "SELECT v.id, v.name, v.location, v.day_price, v.night_price, v.profile_image, v.cover_image,
            COUNT(c.id) AS open_courts
     FROM venues v
     JOIN courts c ON c.venue_id = v.id AND c.status = 'available'
     WHERE " . PLAYER_VISIBLE_SQL . "
     GROUP BY v.id, v.name, v.location, v.day_price, v.night_price, v.profile_image, v.cover_image
     ORDER BY open_courts DESC, v.name
     LIMIT 6"
);

// Where the buttons go for each kind of visitor
$find = BASE . '/user/find_court.php';
if (!$u) {
    $primary   = [BASE . '/login.php', 'Find a Court'];
    $secondary = [BASE . '/register.php', 'Book a Game'];
} elseif ($role === 'user') {
    $primary   = [$find, 'Find a Court'];
    $secondary = [BASE . '/user/reservations.php', 'My Reservations'];
} else {
    $primary   = [home_for($role), 'Go to Dashboard'];
    $secondary = null;
}
$bookLink = fn($id) => $u && $role === 'user' ? BASE . '/user/reserve.php?venue=' . (int)$id : BASE . '/login.php';

html_head(APP_NAME, 'home');
site_nav($u, 'home');
?>
<main id="content">

  <!-- Hero -->
  <section class="hero">
    <div class="wrap hero-in">
      <div>
        <h1><span>Your court.</span><span>Your game.</span><span>Your time.</span></h1>
        <p>
          Search pickleball courts by name or location, pick the court and the hours you want, and reserve it in a few clicks.
          See day and night prices before you book, and keep your receipt.
        </p>
        <div class="cta">
          <a class="btn lg" href="<?= e($primary[0]) ?>"><?= icon($u && $role !== 'user' ? 'dashboard' : 'search') ?><?= e($primary[1]) ?></a>
          <?php if ($secondary): ?>
            <a class="btn lg out" href="<?= e($secondary[0]) ?>"><?= icon('calendar') ?><?= e($secondary[1]) ?></a>
          <?php endif; ?>
        </div>
        <?php if (!$u): ?>
          <p class="muted" style="font-size:.95rem;margin:16px 0 0">New here? <a href="<?= BASE ?>/register.php">Create a free player account</a> to book.</p>
        <?php endif; ?>
      </div>
      <div class="hero-art"><?= logo_img('full') ?></div>
    </div>
  </section>

  <!-- How it works -->
  <section class="band">
    <div class="wrap">
      <h2>How booking works</h2>
      <p class="sub">Every court has its own schedule, so you always book a specific court for the hours you choose.</p>
      <ol class="steps">
        <li><h3>Find a court</h3><p>Search pickleball courts by name or location and see which ones are open for booking.</p></li>
        <li><h3>Pick your court and time</h3><p>Choose a court, a date and consecutive hours. Taken hours are marked, so you only see what is free.</p></li>
        <li><h3>Pay and play</h3><p>Pay with GCash or cash at the venue. You can cancel within one hour after booking.</p></li>
      </ol>
      <div class="facts">
        <div><?= icon('sun') ?><div><b>Day and night rates</b><span>Day price from <?= hour_label(OPEN_HOUR) ?>, night price from <?= hour_label(NIGHT_START_HOUR) ?> to <?= hour_label(OPEN_HOUR) ?>.</span></div></div>
        <div><?= icon('clock') ?><div><b>Hours set by each court</b><span>Some courts stay open past midnight. Book up to <?= MAX_ADVANCE_DAYS ?> days ahead.</span></div></div>
        <div><?= icon('wallet') ?><div><b>GCash or cash</b><span>The venue marks your booking paid once it receives payment.</span></div></div>
        <div><?= icon('receipt') ?><div><b>Receipts</b><span>View, print or download a receipt for every booking.</span></div></div>
      </div>
    </div>
  </section>

  <!-- Courts -->
  <section class="band">
    <div class="wrap">
      <div class="section-title">
        <h2>Courts you can book</h2>
        <?php if ($venues): ?>
          <a class="btn out sm" href="<?= e($u && $role === 'user' ? $find : BASE . '/login.php') ?>">See all courts</a>
        <?php endif; ?>
      </div>

      <?php if ($venues): ?>
        <div class="court-grid">
          <?php foreach ($venues as $v): ?>
            <div class="court fb-card">
              <div class="img has-cover"><?= venue_cover($v) ?></div>
              <div class="body">
                <div class="fb-card-id">
                  <span class="fb-card-logo"><?= venue_logo($v, 'lg') ?></span>
                  <div>
                    <strong><?= e($v['name']) ?></strong>
                    <p><?= icon('pin') ?><?= e($v['location']) ?></p>
                  </div>
                </div>
                <p><?= icon('court') ?><?= (int)$v['open_courts'] ?> court<?= $v['open_courts'] == 1 ? '' : 's' ?> available</p>
                <div class="prices">
                  <span class="price-chip"><?= icon('sun') ?>Day <b><?= money($v['day_price']) ?>/hr</b></span>
                  <span class="price-chip"><?= icon('moon') ?>Night <b><?= money($v['night_price']) ?>/hr</b></span>
                </div>
                <?php if (!$u || $role === 'user'): ?>
                  <div class="actions"><a class="btn" href="<?= e($bookLink($v['id'])) ?>"><?= icon('calendar') ?>Book this court</a></div>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="panel"><div class="empty-in"><?= icon('info') ?><span>No courts are open for booking yet. Please check back soon.</span></div></div>
      <?php endif; ?>
    </div>
  </section>

</main>
<?php
site_footer($u);
page_scripts();
?>
</body>
</html>
