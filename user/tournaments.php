<?php
// =====================================================================================
// Open Play: upcoming Open Play sessions of every published court – events organized by courts
// and by players. Compact cards, search and filters, pages of 9.
//   * View Details  – popup with the court photos, details and joined players
//   * Join          – confirmation popup; registers through tournament.php (register_player())
//   * Create Open Play – 4-step popup; books the court through create_player_event()
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
require_role('user');

$uid = (int)$_SESSION['user']['id'];
$createIn = [];
$createErr = '';
$createStep = 1;


// =====================================================================================
// Create Open Play (popup)
// =====================================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    csrf_check();
    [$eventId, $resId, $qt, $createErr, $createStep] = create_open_play_from_form($uid, $_POST);

    if (!$createErr) {
        $pm = $_POST['payment_method'];
        if ($pm === 'cash') {
            $how = 'please pay the court in cash at the venue.';
        } elseif (trim($_POST['payment_reference'] ?? '') !== '' || !empty($_FILES['payment_proof']['name'])) {
            $how = 'your GCash payment is pending verification by the Court Admin.';
        } else {
            $how = 'send your GCash payment and add the reference number from My Reservations.';
        }
        flash('Open Play ' . tournament_code($eventId) . ' created and open for players. '
            . 'Court booking ' . res_code($resId) . ': ' . money($qt['total']) . ' – ' . $how);
        redirect('my_open_play.php');
    }
    $createIn = $_POST;
}


// =====================================================================================
// List
// =====================================================================================
$q     = trim($_GET['q'] ?? '');
$vid   = (int)($_GET['venue'] ?? 0);
$date  = $_GET['date'] ?? '';
$slots = $_GET['slots'] ?? '';
$skill = $_GET['skill'] ?? '';
if ($date !== '' && !valid_date($date)) {
    $date = '';
}
if (!isset(SKILL_LEVELS[$skill])) {
    $skill = '';
}
if (!in_array($slots, ['', 'open', '3', '5', '10'], true)) {
    $slots = '';
}

// Only sessions at venues players can see (published and not suspended)
$where = "t.status = 'scheduled' AND t.end_at > NOW() AND " . PLAYER_VISIBLE_SQL;
$p = [];
if ($q !== '') {
    $where .= " AND (t.name LIKE ? OR v.name LIKE ? OR v.location LIKE ? OR o.name LIKE ?)";
    array_push($p, "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($vid) {
    $where .= " AND v.id = ?";
    $p[] = $vid;
}
if ($date !== '') {
    $where .= " AND t.tournament_date = ?";
    $p[] = $date;
}
if ($skill !== '') {
    $where .= " AND t.skill_level = ?";
    $p[] = $skill;
}
$list = rows(TOURNAMENT_SELECT_SQL . " WHERE $where ORDER BY t.start_at, t.id", $p);

// Available slots filter
if ($slots !== '') {
    $min = $slots === 'open' ? 1 : (int)$slots;
    $list = array_values(array_filter($list, fn($t) => slots_left($t) >= $min && tournament_player_state($t)[0] === 'open'));
}

// Open ones first (keeps the date order inside each group)
usort($list, function ($a, $b) {
    $ao = tournament_player_state($a)[0] === 'open' ? 0 : 1;
    $bo = tournament_player_state($b)[0] === 'open' ? 0 : 1;
    return $ao <=> $bo ?: strcmp($a['start_at'], $b['start_at']);
});

$total = count($list);
$pg = paginate($total, 9);
$page = array_slice($list, $pg['offset'], $pg['limit']);
$cards = $page;

// ?view=ID opens that session's details (e.g. after an error while joining), even if it is on another page
$viewId = (int)($_GET['view'] ?? 0);
if ($viewId && !in_array($viewId, array_map('intval', array_column($page, 'id')), true)) {
    $extra = row(TOURNAMENT_SELECT_SQL . " WHERE t.id = ? AND " . PLAYER_VISIBLE_SQL, [$viewId]);
    if ($extra) {
        $page[] = $extra;
    }
}

// Sessions this player joined: [tournament_id => registration id]
$mine = array_column(
    rows("SELECT tournament_id, id FROM tournament_registrations WHERE user_id = ? AND status = 'registered'", [$uid]),
    'id',
    'tournament_id'
);
$ids = array_column($page, 'id');
$players = open_play_players($ids);
$courts = open_play_courts($ids);

$venues = rows("SELECT v.id, v.name, v.location FROM venues v WHERE " . PLAYER_VISIBLE_SQL . " ORDER BY v.name");
$filtered = $q !== '' || $vid || $date !== '' || $slots !== '' || $skill !== '';
$preVenue = (int)($_GET['court_venue'] ?? 0);

page_start('Open Play', 'tournaments', 'Open Play',
    'Find a game near you, join other players, or organize your own Open Play at any published court.',
    '<button type="button" class="btn" data-modal-open="createOpenPlay">' . icon('plus') . 'Create Open Play</button>'
    . '<a class="btn out" href="my_open_play.php">' . icon('users') . 'My Open Play</a>');
?>

<form class="filters op-filters" method="get" role="search">
  <div class="search">
    <?= icon('search') ?>
    <input type="search" name="q" aria-label="Search Open Play" placeholder="Search title, court or organizer" value="<?= e($q) ?>">
  </div>
  <select name="venue" aria-label="Court location">
    <option value="">All courts &amp; locations</option>
    <?php foreach ($venues as $v): ?>
      <option value="<?= (int)$v['id'] ?>" <?= $vid === (int)$v['id'] ? 'selected' : '' ?>><?= e($v['name'] . ' – ' . $v['location']) ?></option>
    <?php endforeach; ?>
  </select>
  <input type="date" name="date" aria-label="Date" value="<?= e($date) ?>" min="<?= date('Y-m-d') ?>">
  <select name="slots" aria-label="Available slots">
    <option value="">Any availability</option>
    <option value="open" <?= $slots === 'open' ? 'selected' : '' ?>>Open slots</option>
    <?php foreach (['3', '5', '10'] as $n): ?>
      <option value="<?= $n ?>" <?= $slots === $n ? 'selected' : '' ?>><?= $n ?>+ slots left</option>
    <?php endforeach; ?>
  </select>
  <select name="skill" aria-label="Skill level">
    <option value="">Any skill level</option>
    <?php foreach (SKILL_LEVELS as $k => $label): ?>
      <option value="<?= $k ?>" <?= $skill === $k ? 'selected' : '' ?>><?= e($label) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn out"><?= icon('filter') ?>Filter</button>
  <?php if ($filtered): ?><a class="btn ghost" href="tournaments.php">Reset</a><?php endif; ?>
</form>

<?php if ($filtered): ?>
  <p class="muted small" style="margin:-6px 0 14px"><?= $total ?> session<?= $total == 1 ? '' : 's' ?> found</p>
<?php endif; ?>

<?php if ($cards): ?>
  <div class="op-grid">
    <?php foreach ($cards as $t): ?>
      <?= open_play_card($t, open_play_role($t, $uid, $mine), $mine) ?>
    <?php endforeach; ?>
  </div>
  <?= pager($pg, $total) ?>
<?php else: ?>
  <div class="empty-hero">
    <?= court_art() ?>
    <h2><?= $filtered ? 'No Open Play matches these filters' : 'No Open Play scheduled yet' ?></h2>
    <p class="muted"><?= $filtered ? 'Try another date or court, or create your own session.' : 'Be the first: pick a court and a time, and invite other players to join.' ?></p>
    <button type="button" class="btn lg" data-modal-open="createOpenPlay"><?= icon('plus') ?>Create Open Play</button>
  </div>
<?php endif; ?>

<?php
// ---- Popups: details and join for the sessions on this page, and Create Open Play ----
foreach ($page as $t) {
    $tid = (int)$t['id'];
    $role = open_play_role($t, $uid, $mine);
    echo open_play_details_modal($t, $players[$tid] ?? [], $courts[$tid] ?? [], $role, $mine, $tid === $viewId);
    if ($role === '' && tournament_player_state($t)[0] === 'open') {
        echo open_play_join_modal($t, $courts[$tid] ?? []);
    }
}
echo open_play_create_modal($createIn, $createErr, $createStep, $createErr !== '' || isset($_GET['create']), $preVenue);

page_end();
