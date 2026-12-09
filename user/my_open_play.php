<?php
// =====================================================================================
// My Open Play: the sessions this player created or joined, in three tabs.
//   Created by Me     – upcoming events this player organizes: participants, manage, edit, cancel
//   Joined Open Play  – upcoming events this player joined: details, confirmation, payment, leave
//   Completed         – past or cancelled sessions (created or joined)
// Every action is checked on the server: events only by their organizer (player_event_action()),
// registrations only by their own player within the existing 1-hour rule (player_cancel_registration()).
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
require_role('user');

$uid = (int)$_SESSION['user']['id'];


// =====================================================================================
// Actions (confirmed in a popup first)
// =====================================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'cancel_event') {
        // player_event_action() only finds events whose organizer_id is this player
        [$msg, $type] = player_event_action((int)($_POST['id'] ?? 0), $uid, 'cancel');
        flash($msg, $type);
        redirect('my_open_play.php#created');
    }
    if ($action === 'leave') {
        if (player_cancel_registration((int)($_POST['reg_id'] ?? 0), $uid)) {
            flash('You left the Open Play. Your slot is free for another player.');
        } else {
            flash('You can no longer leave this Open Play. Leaving is only allowed within 1 hour after joining, before it starts.', 'error');
        }
        redirect('my_open_play.php#joined');
    }
}


// =====================================================================================
// Data
// =====================================================================================
$isUpcoming = fn($t) => $t['status'] === 'scheduled' && strtotime($t['end_at']) > time();

// ---- Events this player organizes ----
$organized = rows(TOURNAMENT_SELECT_SQL . " WHERE t.organizer_id = ? ORDER BY t.start_at, t.id", [$uid]);

// ---- Events this player joined (their latest registration of each) ----
$joinedRows = rows(
    TOURNAMENT_SELECT_SQL . "
     JOIN tournament_registrations me ON me.tournament_id = t.id AND me.user_id = ?
     WHERE me.status = 'registered'
     ORDER BY t.start_at, t.id",
    [$uid]
);
$myRegs = [];
foreach (rows(
    "SELECT tr.*, c.court_name, (" . REG_CAN_CANCEL_SQL . " AND t.start_at > NOW()) AS can_leave,
            DATE_ADD(tr.registered_at, INTERVAL 60 MINUTE) AS leave_until
     FROM tournament_registrations tr
     JOIN tournaments t ON t.id = tr.tournament_id
     JOIN courts c ON c.id = tr.court_id
     WHERE tr.user_id = ? AND tr.status = 'registered'",
    [$uid]
) as $r) {
    $myRegs[(int)$r['tournament_id']] = $r;
}
$mine = array_map(fn($r) => (int)$r['id'], $myRegs);

$created   = array_values(array_filter($organized, $isUpcoming));
$joined    = array_values(array_filter($joinedRows, $isUpcoming));
$completed = array_values(array_filter(array_merge($organized, $joinedRows), fn($t) => !$isUpcoming($t)));
usort($completed, fn($a, $b) => strcmp($b['start_at'], $a['start_at']));

// ---- Pages of 8 per tab ----
$tabs = [
    'created'   => ['Created by Me', 'plus', $created, 'pc'],
    'joined'    => ['Joined Open Play', 'trophy', $joined, 'pj'],
    'completed' => ['Completed', 'check-circle', $completed, 'pd'],
];
$pages = [];
$shown = [];
foreach ($tabs as $key => [, , $items, $param]) {
    $pg = paginate(count($items), 8, $param);
    $pages[$key] = $pg;
    $shown[$key] = array_slice($items, $pg['offset'], $pg['limit']);
}
$ids = array_column(array_merge(...array_values($shown)), 'id');
$players = open_play_players($ids);
$courts = open_play_courts($ids);

$active = isset($_GET['pj']) ? 'joined' : (isset($_GET['pd']) ? 'completed' : (!$created && $joined ? 'joined' : 'created'));

page_start('My Open Play', 'my_open_play', null,
    'Open Play you organize and the sessions you joined. You have <b>' . count($created) . '</b> created and <b>' . count($joined) . '</b> joined upcoming session' . (count($joined) == 1 ? '' : 's') . '.',
    '<a class="btn" href="tournaments.php?create=1">' . icon('plus') . 'Create Open Play</a>'
    . '<a class="btn out" href="tournaments.php">' . icon('search') . 'Find Open Play</a>');

// One session row. $kind = created | joined | completed
$row = function ($t, $kind) use ($uid, $mine, $myRegs) {
    $id = (int)$t['id'];
    $isMine = is_player_event($t) && (int)$t['organizer_id'] === $uid;
    $reg = $myRegs[$id] ?? null;
    ob_start(); ?>
  <li class="op-row">
    <span class="date-block"><b><?= date('d', strtotime($t['tournament_date'])) ?></b><small><?= date('M', strtotime($t['tournament_date'])) ?></small></span>
    <div class="op-row-main">
      <h3><button type="button" class="link-btn" data-modal-open="<?= $kind === 'created' ? 'people' : 'op' ?><?= $id ?>"><?= e($t['name']) ?></button></h3>
      <p><?= icon('pin', 'sm') ?><?= e($t['venue_name']) ?> · <?= e($t['location']) ?></p>
      <p><?= icon('clock', 'sm') ?><?= e(date('D', strtotime($t['tournament_date']))) ?>, <?= tournament_span($t) ?> · <?= open_play_fee($t) ?><?= $kind === 'completed' ? ' · ' . ($isMine ? 'Created by you' : 'Joined') : '' ?></p>
    </div>
    <div class="op-row-meter"><?= open_play_meter($t) ?></div>
    <div class="op-row-status">
      <?= $kind === 'created' ? tournament_admin_badge($t) : open_play_badge($t) ?>
      <?php if ($kind === 'joined' && $reg && (float)$reg['amount'] > 0): ?><?= payment_badge($reg) ?><?php endif; ?>
    </div>
    <div class="act-row">
      <?php if ($kind === 'created'): ?>
        <button type="button" class="btn sm out" data-modal-open="people<?= $id ?>"><?= icon('users') ?>Participants</button>
        <a class="btn sm" href="open_play_manage.php?id=<?= $id ?>">Manage</a>
        <?php
        $menu = (tournament_editable($t) ? menu_link('Edit Open Play', 'edit', 'open_play_manage.php?id=' . $id . '&edit=1') : '')
            . menu_link('Public page', 'eye', 'tournament.php?id=' . $id);
        if (tournament_editable($t)) {
            $menu .= '<hr>' . menu_post('Cancel Open Play', 'ban', ['action' => 'cancel_event', 'id' => $id],
                'Cancel “' . $t['name'] . '”? Players can no longer join. Your court booking is cancelled too only if it was made less than 1 hour ago. This cannot be undone.', true);
        }
        echo action_menu($menu, 'More actions for ' . $t['name']);
        ?>
      <?php elseif ($kind === 'joined'): ?>
        <button type="button" class="btn sm out" data-modal-open="op<?= $id ?>"><?= icon('eye') ?>View Details</button>
        <?php
        $menu = menu_link('Confirmation', 'receipt', 'receipt.php?registration=' . (int)$reg['id']);
        if ($reg && (float)$reg['amount'] > 0 && $reg['payment_method'] === 'gcash' && $reg['payment_status'] !== 'paid') {
            $menu .= menu_link(payment_state($reg) === 'pending' ? 'Update GCash payment' : 'Submit GCash payment', 'wallet', 'payment.php?type=registration&id=' . (int)$reg['id']);
        }
        $menu .= '<hr>';
        if ($reg && $reg['can_leave']) {
            $menu .= menu_post('Leave Open Play', 'logout', ['action' => 'leave', 'reg_id' => $reg['id']],
                'Leave “' . $t['name'] . '”? Your slot will be given to another player.', true);
        } else {
            $menu .= '<span class="menu-item off" role="menuitem" aria-disabled="true">' . icon('logout') . 'Leaving closed (1-hour rule)</span>';
        }
        echo action_menu($menu, 'More actions for ' . $t['name']);
        ?>
      <?php else: ?>
        <button type="button" class="btn sm out" data-modal-open="op<?= $id ?>"><?= icon('eye') ?>View Details</button>
      <?php endif; ?>
    </div>
  </li>
<?php
    return ob_get_clean();
};
$empty = [
    'created'   => ['You have no upcoming Open Play that you organize.', '<a class="btn sm" href="tournaments.php?create=1">' . icon('plus') . 'Create Open Play</a>'],
    'joined'    => ['You have not joined an upcoming Open Play.', '<a class="btn sm" href="tournaments.php">' . icon('search') . 'Find Open Play</a>'],
    'completed' => ['No past sessions yet.', ''],
];
?>

<div class="panel tabs-panel" data-tabs data-tabs-hash data-tab-initial="<?= $active ?>">
  <div class="tab-list" role="tablist">
    <?php foreach ($tabs as $key => [$label, $ic, $items]): ?>
      <button type="button" role="tab" data-tab="<?= $key ?>" aria-selected="<?= $key === $active ? 'true' : 'false' ?>"><?= icon($ic) ?><span><?= e($label) ?></span><em class="count"><?= count($items) ?></em></button>
    <?php endforeach; ?>
  </div>

  <?php foreach ($tabs as $key => [$label]): ?>
    <section class="tab-panel" role="tabpanel" data-panel="<?= $key ?>"<?= $key === $active ? '' : ' hidden' ?>>
      <?php if ($shown[$key]): ?>
        <ul class="op-rows">
          <?php foreach ($shown[$key] as $t): ?><?= $row($t, $key) ?><?php endforeach; ?>
        </ul>
        <?= pager($pages[$key], count($tabs[$key][2]), '#' . $key) ?>
      <?php else: ?>
        <div class="empty-in"><?= icon('info') ?><span><?= e($empty[$key][0]) ?></span><?= $empty[$key][1] ?></div>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>
</div>

<?php
// ---- Popups ----
$done = [];
foreach ($shown['created'] as $t) {
    echo open_play_participants_modal($t, $players[(int)$t['id']] ?? []);
}
foreach (array_merge($shown['joined'], $shown['completed']) as $t) {
    $tid = (int)$t['id'];
    if (isset($done[$tid])) {
        continue;
    }
    $done[$tid] = true;
    echo open_play_details_modal($t, $players[$tid] ?? [], $courts[$tid] ?? [], open_play_role($t, $uid, $mine), $mine);
}

page_end();
