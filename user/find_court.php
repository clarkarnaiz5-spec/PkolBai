<?php
// =====================================================================================
// Find Court: search pickleball courts (venues) and see which ones can be reserved right now.
// Only PUBLISHED venues that are not suspended are listed (PLAYER_VISIBLE_SQL); unpublished venues,
// for example a court owner's new venue that is still being set up, stay hidden from players.
// Each card shows the court's cover photo and circular logo (Facebook-style).
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
require_role('user');

$s = trim($_GET['q'] ?? '');
$like = "%$s%";

$venues = rows(
    "SELECT v.*,
            COUNT(c.id) AS total_courts,
            COALESCE(SUM(c.status = 'available'), 0) AS open_courts,
            (SELECT COUNT(*) FROM tournaments t
              WHERE t.venue_id = v.id AND t.status = 'scheduled' AND t.end_at > NOW()) AS open_play
     FROM venues v
     LEFT JOIN courts c ON c.venue_id = v.id
     WHERE " . PLAYER_VISIBLE_SQL . " AND (v.name LIKE ? OR v.location LIKE ? OR v.description LIKE ?)
     GROUP BY v.id
     ORDER BY (COALESCE(SUM(c.status = 'available'), 0) > 0) DESC, v.name",
    [$like, $like, $like]
);

page_start('Find a Court', 'find_court', 'Find Court', 'Search pickleball courts by name or location, then pick a court and time.');
?>

<form class="filters" method="get" role="search" style="max-width:640px">
  <div class="search">
    <?= icon('search') ?>
    <input type="search" name="q" aria-label="Search courts" value="<?= e($s) ?>" placeholder="Search by court name or location">
  </div>
  <button class="btn">Search</button>
  <?php if ($s !== ''): ?>
    <a class="btn ghost" href="find_court.php">Clear</a>
  <?php endif; ?>
</form>

<?php if ($s !== ''): ?>
  <p class="muted" style="margin:-6px 0 18px">
    <?= count($venues) ?> result<?= count($venues) == 1 ? '' : 's' ?> for “<?= e($s) ?>”
  </p>
<?php endif; ?>

<div class="court-grid">
  <?php foreach ($venues as $v): ?>
    <?php
    $why = venue_unavailable_reason($v['status'], $v['system_status'], $v['open_courts']);
    $ok = $why === '';
    $url = 'court.php?id=' . (int)$v['id'];
    ?>
    <article class="court fb-card<?= $ok ? '' : ' off' ?>">
      <a class="img has-cover" href="<?= $url ?>" tabindex="-1" aria-hidden="true">
        <?= venue_cover($v) ?>
        <span class="cover-badge"><?= badge($ok ? 'available' : 'unavailable') ?></span>
      </a>

      <div class="body">
        <div class="fb-card-id">
          <a class="fb-card-logo" href="<?= $url ?>" tabindex="-1" aria-hidden="true"><?= venue_logo($v, 'lg') ?></a>
          <div>
            <strong><a href="<?= $url ?>"><?= e($v['name']) ?></a></strong>
            <p><?= icon('pin') ?><?= e($v['location']) ?></p>
          </div>
        </div>

        <p>
          <?= icon('court') ?>
          <?= (int)$v['total_courts'] ?> court<?= $v['total_courts'] == 1 ? '' : 's' ?><?= $ok ? ', ' . (int)$v['open_courts'] . ' available' : '' ?>
        </p>
        <p><?= icon('clock') ?><?= e(hours_text($v)) ?></p>
        <?php if ($v['open_play'] > 0): ?>
          <p class="hl"><?= icon('trophy') ?><?= (int)$v['open_play'] ?> upcoming Open Play tournament<?= $v['open_play'] == 1 ? '' : 's' ?></p>
        <?php endif; ?>

        <div class="prices">
          <span class="price-chip"><?= icon('sun') ?>Day <b><?= money($v['day_price']) ?>/hr</b></span>
          <span class="price-chip"><?= icon('moon') ?>Night <b><?= money($v['night_price']) ?>/hr</b></span>
        </div>

        <?php if (!$ok): ?>
          <div class="unavail-note"><?= icon('ban') ?><span><?= e($why) ?></span></div>
        <?php endif; ?>

        <div class="actions">
          <a class="btn out" href="<?= $url ?>">Details</a>
          <?php if ($ok): ?>
            <a class="btn" href="reserve.php?venue=<?= (int)$v['id'] ?>"><?= icon('calendar') ?>Reserve</a>
          <?php else: ?>
            <button class="btn" disabled>Unavailable</button>
          <?php endif; ?>
        </div>
      </div>
    </article>
  <?php endforeach; ?>
</div>

<?php if (!$venues): ?>
  <div class="panel">
    <div class="empty-in">
      <?= icon('search') ?>
      <span>
        <?= $s !== '' ? 'No pickleball courts match “' . e($s) . '”. Try another name or location.' : 'No pickleball courts are registered yet.' ?>
      </span>
      <?php if ($s !== ''): ?>
        <a class="btn out sm" href="find_court.php">Show all courts</a>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<?php page_end();
