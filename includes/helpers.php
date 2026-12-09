<?php
// =====================================================================================
// Small helpers used by every page: output, database shortcuts, security, roles,
// validation, business rules and pagination.
// =====================================================================================


// ---------- Output and formatting ----------

function e($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function redirect($url)
{
    header("Location: $url");
    exit;
}

function flash($msg, $type = 'success')
{
    $_SESSION['flash'] = [$msg, $type];
}

function money($n)
{
    return '₱' . number_format((float)$n, 2);
}

// "₱350" for whole amounts, "₱350.50" otherwise (small cards)
function money_short($n)
{
    $n = (float)$n;
    return '₱' . number_format($n, floor($n) == $n ? 0 : 2);
}

function fmt_d($d)
{
    return $d ? date('M j, Y', strtotime($d)) : '—';
}

function fmt_dt($d)
{
    return $d ? date('M j, Y g:i A', strtotime($d)) : '—';
}

function fmt_t($t)
{
    return date('g:i A', strtotime($t));
}

function fmt_month($d)
{
    return date('F Y', strtotime($d));
}


// ---------- Database shortcuts (always prepared statements) ----------

function scalar($sql, $p = [])
{
    global $pdo;
    $q = $pdo->prepare($sql);
    $q->execute($p);
    return $q->fetchColumn();
}

function rows($sql, $p = [])
{
    global $pdo;
    $q = $pdo->prepare($sql);
    $q->execute($p);
    return $q->fetchAll();
}

function row($sql, $p = [])
{
    global $pdo;
    $q = $pdo->prepare($sql);
    $q->execute($p);
    return $q->fetch();
}


// ---------- Status badges ----------

function badge($s, $label = null)
{
    $colors = [
        'active'      => 'green',
        'available'   => 'green',
        'paid'        => 'green',
        'completed'   => 'green',
        'open'        => 'green',
        'inactive'    => 'gray',
        'unavailable' => 'red',
        'suspended'   => 'red',
        'full'        => 'red',
        'unpaid'      => 'orange',
        'pending'     => 'blue',
        'reserved'    => 'blue',
        'registered'  => 'blue',
        'scheduled'   => 'blue',
        'cancelled'   => 'gray',
        'closed'      => 'gray',
        'ended'       => 'gray',
        'published'   => 'green',
        'unpublished' => 'gray',
    ];
    $c = $colors[$s] ?? 'gray';

    return '<span class="badge ' . $c . '">' . e($label ?? ucfirst($s)) . '</span>';
}


// ---------- Security ----------

// Every form gets the CSRF token. Court Admin forms also carry the venue the page was opened for
// (venue_ctx), so a form sent from an older browser tab is applied to THAT venue, never to the
// venue chosen later in another tab (see require_court_admin()).
function csrf_field()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    $out = '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';

    $u = $_SESSION['user'] ?? [];
    if (($u['role'] ?? '') === 'court_admin' && !empty($u['venue_id'])) {
        $out .= '<input type="hidden" name="venue_ctx" value="' . (int)$u['venue_id'] . '">';
    }
    return $out;
}

function csrf_check()
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        die('Invalid or expired form. Go back, refresh the page and try again.');
    }
}


// ---------- Roles, login status and redirection ----------

const APP_NAME = 'Pickleball Court Scheduling System';

// The three roles: Main Admin, Court Admin (owns and manages one or more venues) and Player.
const ROLES = ['admin', 'court_admin', 'user'];

function role_label($role)
{
    $labels = ['admin' => 'Main Admin', 'court_admin' => 'Court Admin', 'user' => 'Player'];
    return $labels[$role] ?? $role;
}

// Landing page of each role (paths follow the project folders: admin/, court_admin/, user/)
function home_for($role)
{
    $pages = [
        'admin'       => '/admin/dashboard.php',
        'court_admin' => '/court_admin/dashboard.php',
        'user'        => '/user/find_court.php',
    ];
    return BASE . ($pages[$role] ?? '/login.php');
}

// Loads an account. Used at login and on every protected request.
// The venues of a Court Admin are added by court_admin_context() (see require_role()).
function load_account($where, $param)
{
    return row(
        "SELECT u.id, u.name, u.email, u.password, u.role, u.status
         FROM users u
         WHERE $where",
        [$param]
    );
}

// Why an account may not log in / keep a session (null = allowed).
// A Court Admin with no venue yet may log in and add one on My Courts.
// A Court Admin whose venue is SUSPENDED may still log in to view that venue and its existing reservations,
// but cannot change the venue and players cannot book it (see VENUE_SUSPENDED_MSG). Their other venues are not affected.
function account_block_message($u)
{
    if (!in_array($u['role'], ROLES, true)) {
        return 'This account has no valid role. Contact the administrator.';
    }
    if ($u['status'] !== 'active') {
        return 'Your account is inactive. Please contact the administrator.';
    }
    return null;
}

const VENUE_SUSPENDED_MSG = 'Venue Suspended – Please contact the Main Admin regarding your monthly system payment. Your venue is unavailable to players and no new reservations can be made. Your records are kept, and you can still view and update existing reservations.';

// Is the Court Admin's CURRENT venue suspended? (Only that venue: the owner's other venues are separate.)
function venue_is_suspended()
{
    return ($_SESSION['user']['venue_system_status'] ?? '') === 'suspended';
}


// ---------- Court Admin: owned venues and the venue being managed ----------
// A Court Admin can own many venues (venues.owner_id). The Dashboard, Court Settings, Reservations and
// Open Play pages always work on ONE of them: the "current venue", remembered in $_SESSION['active_venue'].
// The list of owned venues is re-read from the database on every request, so a venue moved to another
// owner by the Main Admin disappears from the old owner immediately.

// Adds the owner's venues and the current venue to a Court Admin's session data.
function court_admin_context($u)
{
    $venues = rows(
        "SELECT id, name, location, profile_image, status, system_status
         FROM venues
         WHERE owner_id = ?
         ORDER BY name, id",
        [$u['id']]
    );

    $want = (int)($_SESSION['active_venue'] ?? 0);
    $current = null;
    foreach ($venues as $v) {
        if ((int)$v['id'] === $want) {
            $current = $v;
        }
    }
    $current = $current ?? ($venues[0] ?? null);
    $_SESSION['active_venue'] = $current ? (int)$current['id'] : 0;

    $u['venues']              = $venues;
    $u['venue_id']            = $current ? (int)$current['id'] : 0;
    $u['venue_name']          = $current['name'] ?? '';
    $u['venue_system_status'] = $current['system_status'] ?? '';
    return $u;
}

// true when the logged-in Court Admin owns venue $venueId (checked against the database list of this request)
function owns_venue($venueId)
{
    foreach ($_SESSION['user']['venues'] ?? [] as $v) {
        if ((int)$v['id'] === (int)$venueId) {
            return true;
        }
    }
    return false;
}

function session_user($u)
{
    unset($u['password']);
    return $u;
}

// Protects a page: the visitor must be logged in, have an ACTIVE account and have exactly this role.
// The session is reloaded from the database on every request, so deactivating an account, suspending a venue
// or moving a Court Admin to another venue takes effect immediately, and typing another role's URL never opens that page.
function require_role($role)
{
    // after logout, the Back button must not show protected pages
    header('Cache-Control: no-store, no-cache, must-revalidate');

    if (empty($_SESSION['user']['id'])) {
        flash('Please log in to continue.', 'error');
        redirect(BASE . '/login.php');
    }

    $u = load_account('u.id = ?', $_SESSION['user']['id']);
    $block = $u ? account_block_message($u) : 'Please log in again.';
    if ($block) {
        unset($_SESSION['user']);
        flash($block, 'error');
        redirect(BASE . '/login.php');
    }

    if ($u['role'] === 'court_admin') {
        $u = court_admin_context($u);
    }
    $_SESSION['user'] = session_user($u);

    if ($u['role'] !== $role) {
        // wrong area: send them to their own page
        flash('Access denied. You do not have permission to open that page.', 'error');
        redirect(home_for($u['role']));
    }
}

// Role of the visitor's session, or null. An old/invalid role (e.g. a pre-upgrade 'owner' session) is cleared,
// so the login page never loops. Pages still re-check the account with require_role().
function session_role()
{
    $r = $_SESSION['user']['role'] ?? null;
    if ($r !== null && !in_array($r, ROLES, true)) {
        unset($_SESSION['user']);
        $r = null;
    }
    return $r;
}

function require_admin()
{
    require_role('admin');
}

// Court Admin pages that work on ONE venue (Dashboard, Court Settings, Reservations, Open Play).
// Returns the id of the current venue. The venue can be chosen with ?venue=ID (venue switcher, Manage buttons),
// and every form sends back the venue it was opened for (venue_ctx, added by csrf_field()).
// Either way the id is accepted ONLY if this account owns that venue: typing another owner's venue id
// in the URL or the form is refused, and nothing is shown or changed.
function require_court_admin()
{
    require_role('court_admin');

    $wanted = $_POST['venue_ctx'] ?? $_GET['venue'] ?? null;
    if ($wanted !== null && (int)$wanted !== (int)$_SESSION['user']['venue_id']) {
        if (!ctype_digit((string)$wanted) || !owns_venue($wanted)) {
            flash('Access denied. That pickleball court is not linked to your account.', 'error');
            redirect(BASE . '/court_admin/courts.php');
        }
        $_SESSION['active_venue'] = (int)$wanted;
        $_SESSION['user'] = court_admin_context($_SESSION['user']);
    }

    if (empty($_SESSION['user']['venue_id'])) {
        flash('Add your first pickleball court to start taking reservations.', 'info');
        redirect(BASE . '/court_admin/courts.php');
    }
    return (int)$_SESSION['user']['venue_id'];
}

// Court Admin pages that work on ALL the account's venues (My Courts). Returns the owner's user id.
// Every venue id sent by these pages is checked with owned_venue() / owns_venue().
function require_court_owner()
{
    require_role('court_admin');
    return (int)$_SESSION['user']['id'];
}


// ---------- Validation ----------

function valid_phone($p)
{
    return (bool)preg_match('/^[0-9+\-\s()]{7,20}$/', $p);
}

function valid_price($v)
{
    return is_numeric($v) && $v >= 0 && $v <= 100000;
}

// "2026-10" (from <input type="month">) -> "2026-10-01", or null if invalid
function month_start($m)
{
    $d = DateTime::createFromFormat('!Y-m', (string)$m);
    return ($d && $d->format('Y-m') === $m) ? $d->format('Y-m-01') : null;
}

function valid_date($d)
{
    $x = DateTime::createFromFormat('!Y-m-d', (string)$d);
    return $x && $x->format('Y-m-d') === $d;
}

// "14:30" or "14:30:00" -> "14:30:00", or null if invalid
function valid_time($t)
{
    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:00)?$/', (string)$t, $m)) {
        return null;
    }
    return $m[1] . ':' . $m[2] . ':00';
}

function random_password($len = 10)
{
    $chars = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $out;
}


// ---------- Business rules ----------

// The month the Admin is currently collecting the system fee for.
function this_month()
{
    return date('Y-m-01');
}

// A player can book an individual court only when the court is Available, its venue is Published
// (venues.status = 'available') AND the venue is not suspended by the Main Admin.
// Use with: FROM courts c JOIN venues v ON v.id = c.venue_id WHERE ... AND BOOKABLE_SQL
// The Court Admin can change c.status and v.status, but never v.system_status, so a suspension cannot be bypassed.
const BOOKABLE_SQL = "c.status = 'available' AND v.status = 'available' AND v.system_status = 'active'";

// Venues players can see at all: published and not suspended. Use with FROM venues v.
const PLAYER_VISIBLE_SQL = "v.status = 'available' AND v.system_status = 'active'";

// Same rule for a whole venue: published + not suspended (and at least one available court).
// Find Court and the homepage list only venues that pass PLAYER_VISIBLE_SQL.
function venue_unavailable_reason($venueStatus, $systemStatus, $openCourts = 1)
{
    if ($systemStatus !== 'active') {
        return 'This venue is temporarily unavailable. New reservations are not accepted at the moment.';
    }
    if ($venueStatus !== 'available') {
        return 'This venue is not published at the moment.';
    }
    if ((int)$openCourts < 1) {
        return 'No courts are available at this venue right now.';
    }
    return '';
}

function court_unavailable_reason($courtStatus, $venueStatus, $systemStatus)
{
    $why = venue_unavailable_reason($venueStatus, $systemStatus);
    if ($why !== '') {
        return $why;
    }
    return $courtStatus === 'available' ? '' : 'This court is currently marked unavailable.';
}


// The current page's address with some query values removed (e.g. to redirect back after a POST)
function self_url($drop = [])
{
    $q = array_diff_key($_GET, array_flip(array_merge(['venue'], $drop)));
    return basename($_SERVER['SCRIPT_NAME']) . ($q ? '?' . http_build_query($q) : '');
}


// ---------- Pagination ----------

// $key = the URL parameter of the page number (two lists on one page use different keys)
function paginate($total, $perPage = 15, $key = 'page')
{
    $pages = max(1, (int)ceil($total / $perPage));
    $page  = min($pages, max(1, (int)($_GET[$key] ?? 1)));

    return [
        'page'   => $page,
        'pages'  => $pages,
        'limit'  => (int)$perPage,
        'offset' => ($page - 1) * (int)$perPage,
        'key'    => $key,
    ];
}

// Page links: Previous, 1 … 4 5 6 … 20, Next. $total (optional) adds "Showing 21–40 of 95".
// $hash (optional) is added to every link, e.g. '#joined' to come back to the same tab
function pager($pg, $total = null, $hash = '')
{
    if ($pg['pages'] < 2) {
        return '';
    }

    $q = $_GET;
    $key = $pg['key'] ?? 'page';
    $link = function ($i, $text, $cls = '') use (&$q, $key) {
        $q[$key] = $i;
        return '<a class="' . $cls . '" href="?' . e(http_build_query($q)) . e($hash) . '">' . $text . '</a>';
    };

    $cur = $pg['page'];
    $out = '<nav class="pager" aria-label="Pages">';
    if ($total !== null) {
        $from = $pg['offset'] + 1;
        $to = min($pg['offset'] + $pg['limit'], (int)$total);
        $out .= '<span class="pager-info">Showing ' . $from . '–' . $to . ' of ' . (int)$total . '</span>';
    }
    $out .= $cur > 1 ? $link($cur - 1, '‹ Prev', 'step') : '<span class="step off">‹ Prev</span>';

    $last = 0;
    for ($i = 1; $i <= $pg['pages']; $i++) {
        if ($i !== 1 && $i !== $pg['pages'] && abs($i - $cur) > 1) {
            continue;
        }
        if ($last && $i - $last > 1) {
            $out .= '<span class="gap">…</span>';
        }
        $out .= $i === $cur ? '<span class="cur" aria-current="page">' . $i . '</span>' : $link($i, $i);
        $last = $i;
    }

    $out .= $cur < $pg['pages'] ? $link($cur + 1, 'Next ›', 'step') : '<span class="step off">Next ›</span>';
    return $out . '</nav>';
}
