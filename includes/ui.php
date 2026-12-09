<?php
// =====================================================================================
// Shared UI pieces: icons, logo, page head, navigation, footer, alerts
// =====================================================================================


// ---------- Icons ----------

// Simple line icons (24x24, drawn with the text colour). Usage: icon('calendar')
function icon($name, $class = '')
{
    static $p = [
        'dashboard'    => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'users'        => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'user'         => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'court'        => '<rect x="2" y="5" width="20" height="14" rx="1.5"/><path d="M12 5v14"/><path d="M8.5 5v14"/><path d="M15.5 5v14"/><path d="M2 12h6.5"/><path d="M15.5 12H22"/>',
        'calendar'     => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/>',
        'list'         => '<path d="M8 6h13"/><path d="M8 12h13"/><path d="M8 18h13"/><path d="M3 6h.01"/><path d="M3 12h.01"/><path d="M3 18h.01"/>',
        'logout'       => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        'login'        => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="m10 17 5-5-5-5"/><path d="M15 12H3"/>',
        'search'       => '<circle cx="11" cy="11" r="7.5"/><path d="m21 21-4.3-4.3"/>',
        'sun'          => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>',
        'moon'         => '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
        'pin'          => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
        'clock'        => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'check'        => '<path d="M20 6 9 17l-5-5"/>',
        'check-circle' => '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
        'x'            => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'alert'        => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        'info'         => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
        'ban'          => '<circle cx="12" cy="12" r="10"/><path d="m4.9 4.9 14.2 14.2"/>',
        'eye'          => '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off'      => '<path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.4 10.4 0 0 1 12 5c7 0 10 7 10 7a13.2 13.2 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.5 13.5 0 0 0 2 12s3 7 10 7a9.7 9.7 0 0 0 5.39-1.61"/><path d="m2 2 20 20"/>',
        'menu'         => '<path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h16"/>',
        'plus'         => '<path d="M12 5v14"/><path d="M5 12h14"/>',
        'receipt'      => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/>',
        'download'     => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/>',
        'wallet'       => '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
        'back'         => '<path d="M19 12H5"/><path d="m12 19-7-7 7-7"/>',
        'edit'         => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'shield'       => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/>',
        'printer'      => '<path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        'key'          => '<circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/>',
        'filter'       => '<path d="M22 3H2l8 9.46V19l4 2v-8.54L22 3Z"/>',
        'home'         => '<path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/><path d="M9 22V12h6v10"/>',
        'image'        => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.09-3.09a2 2 0 0 0-2.82 0L6 21"/>',
        'upload'       => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/>',
        'trophy'       => '<path d="M8 21h8"/><path d="M12 17v4"/><path d="M7 4h10v5a5 5 0 0 1-10 0Z"/><path d="M17 5h3v2a3 3 0 0 1-3 3"/><path d="M7 5H4v2a3 3 0 0 0 3 3"/>',
        'copy'         => '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        'camera'       => '<path d="M14.5 4h-5L7.5 6.5H4a2 2 0 0 0-2 2V18a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8.5a2 2 0 0 0-2-2h-3.5Z"/><circle cx="12" cy="13" r="3.5"/>',
        'dots'         => '<circle cx="12" cy="5" r="1.4"/><circle cx="12" cy="12" r="1.4"/><circle cx="12" cy="19" r="1.4"/>',
        'chevron'      => '<path d="m6 9 6 6 6-6"/>',
        'chevron-right'=> '<path d="m9 6 6 6-6 6"/>',
        'globe'        => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10Z"/>',
        'layers'       => '<path d="m12 2 10 5-10 5L2 7Z"/><path d="m2 17 10 5 10-5"/><path d="m2 12 10 5 10-5"/>',
        'swap'         => '<path d="m16 3 4 4-4 4"/><path d="M20 7H4"/><path d="m8 21-4-4 4-4"/><path d="M4 17h16"/>',
        'settings'     => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/>',
    ];

    return '<svg class="ic' . ($class ? ' ' . e($class) : '') . '" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
        . ' stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
        . ($p[$name] ?? '') . '</svg>';
}


// ---------- Logo ----------

// The official logo image (assets/img/logo.png is the uploaded logo, cropped, with a transparent background).
const LOGO_ALT = 'Pickleball – Your court, your game, your time';

function logo_img($variant = 'full', $class = '')
{
    $file = $variant === 'nav' ? 'logo-nav.png' : 'logo.png';
    [$w, $h] = $variant === 'nav' ? [293, 160] : [1227, 671];

    return '<img class="logo ' . e($class) . '" src="' . BASE . '/assets/img/' . $file . '"'
        . ' width="' . $w . '" height="' . $h . '" alt="' . e(LOGO_ALT) . '">';
}


// ---------- Page head ----------

// <head> for every page. $bodyClass styles the page type (e.g. 'auth', 'home').
function html_head($title, $bodyClass = '')
{
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= e($title) ?></title>
  <meta name="theme-color" content="#05070A">
  <link rel="icon" type="image/png" href="<?= BASE ?>/assets/img/favicon.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow:wght@400;500;600;700&family=Montserrat:ital,wght@0,700;0,800;1,700;1,800&display=swap">
  <link rel="stylesheet" href="<?= BASE ?>/assets/css/style.css">
</head>
<body class="<?= e($bodyClass) ?>">
<a class="skip" href="#content">Skip to content</a>
<?php
}


// ---------- Navigation ----------

// Menu of each role: slug => [label, icon, group]. Links point to the role's own folder.
// Court Admin: "My Courts" lists every venue of the account; the "Current court" pages work on the venue
// chosen in the sidebar switcher.
function role_menu($role)
{
    $menus = [
        'admin' => [
            'dashboard'    => ['Dashboard', 'dashboard', 'Menu'],
            'users'        => ['Users', 'users', 'Menu'],
            'courts'       => ['Courts', 'court', 'Menu'],
            'reservations' => ['Reservations', 'list', 'Menu'],
            'settings'     => ['Settings', 'settings', 'Menu'],
        ],
        'court_admin' => [
            'dashboard'    => ['Dashboard', 'dashboard', 'Overview'],
            'courts'       => ['My Courts', 'layers', 'Overview'],
            'court'        => ['Court Settings', 'settings', 'Current court'],
            'reservations' => ['Reservations', 'list', 'Current court'],
            'tournaments'  => ['Open Play', 'trophy', 'Current court'],
        ],
        'user' => [
            'find_court'   => ['Find Court', 'search', 'Menu'],
            'tournaments'  => ['Open Play', 'trophy', 'Menu'],
            'my_open_play' => ['My Open Play', 'users', 'Menu'],
            'reservations' => ['My Reservations', 'calendar', 'Menu'],
        ],
    ];
    return $menus[$role] ?? [];
}

// Top navigation bar. $u = logged-in user (or null for visitors), $active = current menu slug.
function site_nav($u, $active = '')
{
    $home = BASE . '/index.php';
    ?>
<header class="nav">
  <div class="nav-in wrap">
    <a class="brand" href="<?= $home ?>"><?= logo_img('nav') ?></a>
    <button class="nav-toggle" type="button" id="navToggle" aria-expanded="false" aria-controls="navMenu">
      <?= icon('menu') ?><span class="sr">Menu</span>
    </button>

    <div class="nav-menu" id="navMenu">
      <?php if ($u): ?>
        <nav class="nav-links" aria-label="Main">
          <?php foreach (role_menu($u['role']) as $slug => [$label, $ic]): ?>
            <a href="<?= BASE . '/' . $u['role'] . '/' . $slug ?>.php"<?= $slug === $active ? ' class="active" aria-current="page"' : '' ?>>
              <?= icon($ic) ?><span><?= e($label) ?></span>
            </a>
          <?php endforeach; ?>
        </nav>
        <div class="nav-user">
          <div class="who">
            <b><?= e($u['name']) ?></b>
            <small><?= e(role_label($u['role'])) ?></small>
          </div>
          <a class="btn ghost sm" href="<?= BASE ?>/logout.php"><?= icon('logout') ?>Log out</a>
        </div>
      <?php else: ?>
        <nav class="nav-links" aria-label="Main">
          <a href="<?= $home ?>"<?= $active === 'home' ? ' class="active" aria-current="page"' : '' ?>><?= icon('home') ?><span>Home</span></a>
          <a href="<?= BASE ?>/user/find_court.php"><?= icon('search') ?><span>Find Court</span></a>
        </nav>
        <div class="nav-user">
          <a class="btn ghost sm<?= $active === 'login' ? ' current' : '' ?>" href="<?= BASE ?>/login.php"><?= icon('login') ?>Log in</a>
          <a class="btn sm" href="<?= BASE ?>/register.php">Create account</a>
        </div>
      <?php endif; ?>
    </div>
  </div>
</header>
<?php
}


// ---------- Sidebar (logged-in pages) ----------

// Initials for the round avatar: "Ana Reyes" -> "AR"
function initials($name)
{
    $parts = preg_split('/\s+/', trim((string)$name));
    $out = '';
    foreach (array_slice($parts, 0, 2) as $w) {
        $out .= mb_strtoupper(mb_substr($w, 0, 1));
    }
    return $out ?: '?';
}

// Court Admin: the venue being managed, with a list to switch to another owned venue.
// Switching keeps the same kind of page (Reservations stays Reservations); the server checks ownership.
function venue_switcher($u, $active)
{
    $venues = $u['venues'] ?? [];
    $page = in_array($active, ['dashboard', 'court', 'reservations', 'tournaments'], true) ? $active : 'court';
    $current = null;
    foreach ($venues as $v) {
        if ((int)$v['id'] === (int)($u['venue_id'] ?? 0)) {
            $current = $v;
        }
    }

    ob_start();
    if (!$current): ?>
  <a class="switcher empty" href="<?= BASE ?>/court_admin/courts.php?add=1"><?= icon('plus') ?><span>Add your first court</span></a>
<?php else: ?>
  <details class="switcher">
    <summary>
      <?= venue_logo($current, 'sm') ?>
      <span class="sw-text"><small>Managing</small><b><?= e($current['name']) ?></b></span>
      <?= count($venues) > 1 ? icon('chevron', 'sw-caret') : '' ?>
    </summary>
    <div class="sw-list">
      <?php foreach ($venues as $v): ?>
        <a href="<?= BASE ?>/court_admin/<?= $page ?>.php?venue=<?= (int)$v['id'] ?>"<?= $v === $current ? ' class="on" aria-current="true"' : '' ?>>
          <?= venue_logo($v, 'sm') ?>
          <span><b><?= e($v['name']) ?></b><small><?= e($v['location']) ?></small></span>
          <?= badge(venue_publication($v)) ?>
        </a>
      <?php endforeach; ?>
      <a class="sw-all" href="<?= BASE ?>/court_admin/courts.php"><?= icon('layers') ?>Manage all courts</a>
    </div>
  </details>
<?php endif;
    return ob_get_clean();
}

// Left sidebar: logo, (Court Admin) venue switcher, grouped menu, account and Log out.
function app_sidebar($u, $active)
{
    $groups = [];
    foreach (role_menu($u['role']) as $slug => $item) {
        $groups[$item[2]][$slug] = $item;
    }
    ?>
<aside class="side" id="side" aria-label="Sidebar">
  <div class="side-top">
    <a class="brand" href="<?= home_for($u['role']) ?>"><?= logo_img('nav') ?></a>
    <button type="button" class="icon-btn side-close" data-side-close aria-label="Close menu"><?= icon('x') ?></button>
  </div>

  <?php if ($u['role'] === 'court_admin'): ?>
    <?= venue_switcher($u, $active) ?>
  <?php endif; ?>

  <nav class="side-nav" aria-label="Main">
    <?php foreach ($groups as $group => $items): ?>
      <?php if (count($groups) > 1): ?><span class="side-label"><?= e($group) ?></span><?php endif; ?>
      <?php foreach ($items as $slug => [$label, $ic]): ?>
        <a href="<?= BASE . '/' . $u['role'] . '/' . $slug ?>.php"<?= $slug === $active ? ' class="active" aria-current="page"' : '' ?>>
          <?= icon($ic) ?><span><?= e($label) ?></span>
        </a>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>

  <div class="side-foot">
    <span class="avatar" aria-hidden="true"><?= e(initials($u['name'])) ?></span>
    <span class="who-s"><b><?= e($u['name']) ?></b><small><?= e(role_label($u['role'])) ?></small></span>
    <a class="icon-btn" href="<?= BASE ?>/logout.php" title="Log out" aria-label="Log out"><?= icon('logout') ?></a>
  </div>
</aside>
<div class="side-scrim" data-side-close></div>
<?php
}


// ---------- Popups (modals) ----------
// A popup is a <dialog class="modal"> with a <form> inside: header with title and close button,
// a scrolling body and a footer with Cancel / Save. Open it with any <button data-modal-open="ID">
// (data-fill='{"field":"value"}' fills the form first). Clicking outside or inside never closes it;
// only Cancel, the X or Esc do (Esc asks first when something was typed). See assets/js/app.js.
//
//   modal_begin('addCourt', 'Add New Court', ['sub' => '…', 'size' => 'lg', 'open' => $hasErrors,
//                                              'form' => 'method="post" enctype="multipart/form-data"']);
//     … fields …
//   modal_finish('Save Court');

function modal_begin($id, $title, $opts = [])
{
    $size = $opts['size'] ?? '';
    $form = $opts['form'] ?? 'method="post"';
    ?>
<dialog class="modal<?= $size ? ' ' . e($size) : '' ?>" id="<?= e($id) ?>" aria-labelledby="<?= e($id) ?>Title"<?= !empty($opts['open']) ? ' data-open-on-load' : '' ?>>
  <form <?= $form ?> class="modal-card">
    <?= csrf_field() ?>
    <header class="modal-head">
      <div>
        <h2 id="<?= e($id) ?>Title"><?= e($title) ?></h2>
        <?php if (!empty($opts['sub'])): ?><p><?= $opts['sub'] ?></p><?php endif; ?>
      </div>
      <button type="button" class="icon-btn modal-x" data-modal-close aria-label="Close"><?= icon('x') ?></button>
    </header>
    <div class="modal-body">
<?php
}

// $label = Save button text. $opts: 'icon', 'danger' (red Save button), 'cancel' (Cancel text),
// 'wizard' (step-by-step form: Previous / Next buttons, Save only on the last step - see app.js)
function modal_finish($label = 'Save', $opts = [])
{
    ?>
    </div>
    <footer class="modal-foot">
      <button type="button" class="btn out" data-modal-close><?= e($opts['cancel'] ?? 'Cancel') ?></button>
      <?php if (!empty($opts['wizard'])): ?>
        <span class="grow"></span>
        <button type="button" class="btn ghost" data-prev hidden><?= icon('back') ?>Previous</button>
        <button type="button" class="btn" data-next>Next<?= icon('chevron-right') ?></button>
        <button class="btn" data-finish hidden><?= icon($opts['icon'] ?? 'check') ?><?= e($label) ?></button>
      <?php else: ?>
        <button class="btn<?= !empty($opts['danger']) ? ' red' : '' ?>"><?= icon($opts['icon'] ?? 'check') ?><?= e($label) ?></button>
      <?php endif; ?>
    </footer>
  </form>
</dialog>
<?php
}


// ---------- Action menu (⋯) ----------
// $items = HTML of the menu entries: links (<a class="menu-item">) and small forms with a <button class="menu-item">.
function action_menu($items, $label = 'More actions')
{
    return '<div class="menu">'
        . '<button type="button" class="icon-btn menu-btn" data-menu aria-haspopup="true" aria-expanded="false" aria-label="' . e($label) . '">' . icon('dots') . '</button>'
        . '<div class="menu-list" role="menu" hidden>' . $items . '</div></div>';
}

// One entry of an action menu that POSTs (with CSRF and an optional confirmation)
function menu_post($label, $icon, $fields, $confirm = '', $danger = false)
{
    $h = '<form method="post"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field();
    foreach ($fields as $k => $v) {
        $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
    return $h . '<button class="menu-item' . ($danger ? ' red' : '') . '" role="menuitem">' . icon($icon) . e($label) . '</button></form>';
}

function menu_link($label, $icon, $href, $attrs = '')
{
    return '<a class="menu-item" role="menuitem" href="' . e($href) . '" ' . $attrs . '>' . icon($icon) . e($label) . '</a>';
}


// ---------- Footer and scripts ----------

function site_footer($u = null)
{
    ?>
<footer class="foot">
  <div class="wrap foot-in">
    <a class="foot-brand" href="<?= BASE ?>/index.php"><?= logo_img('nav') ?></a>
    <nav class="foot-links" aria-label="Footer">
      <?php if ($u): ?>
        <?php foreach (role_menu($u['role']) as $slug => [$label]): ?>
          <a href="<?= BASE . '/' . $u['role'] . '/' . $slug ?>.php"><?= e($label) ?></a>
        <?php endforeach; ?>
      <?php else: ?>
        <a href="<?= BASE ?>/index.php">Home</a>
        <a href="<?= BASE ?>/user/find_court.php">Find Court</a>
        <a href="<?= BASE ?>/login.php">Log in</a>
        <a href="<?= BASE ?>/register.php">Create account</a>
      <?php endif; ?>
    </nav>
    <p class="copy">© <?= date('Y') ?> <?= e(APP_NAME) ?></p>
  </div>
</footer>
<?php
}

// The confirm dialog used by every <form data-confirm="..."> (see assets/js/app.js), then the scripts.
function page_scripts()
{
    ?>
<dialog class="modal sm confirm" id="confirmDlg" aria-labelledby="confirmTitle">
  <form method="dialog" class="modal-card">
    <div class="modal-body confirm-body">
      <span class="confirm-ic" id="confirmIc"><?= icon('alert') ?></span>
      <div>
        <h2 id="confirmTitle">Please confirm</h2>
        <p id="confirmMsg"></p>
      </div>
    </div>
    <footer class="modal-foot">
      <button class="btn out" value="cancel">Go back</button>
      <button class="btn" value="ok" id="confirmOk">Confirm</button>
    </footer>
  </form>
</dialog>
<script src="<?= BASE ?>/assets/js/app.js"></script>
<?php
}


// ---------- Alerts and empty states ----------

// Flash message (success / error / warn / info) shown as a notification in the corner.
// Success messages fade out after a few seconds; errors stay until closed (assets/js/app.js).
function flash_html()
{
    if (empty($_SESSION['flash'])) {
        return '';
    }
    [$m, $t] = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return '<div class="toasts" aria-live="polite">' . str_replace('class="alert ', 'class="alert toast ', alert_html($m, $t, true)) . '</div>';
}

function alert_html($msg, $type = 'info', $dismiss = false, $raw = false)
{
    $ic = ['success' => 'check-circle', 'error' => 'alert', 'warn' => 'alert'][$type] ?? 'info';
    $role = $type === 'error' ? 'alert' : 'status';
    $close = $dismiss ? '<button type="button" class="alert-x" aria-label="Dismiss">' . icon('x') . '</button>' : '';

    return '<div class="alert ' . e($type) . '" role="' . $role . '">' . icon($ic)
        . '<div>' . ($raw ? $msg : e($msg)) . '</div>' . $close . '</div>';
}

// Empty table row with a short hint of what to do next.
function empty_row($cols, $text, $actionHtml = '')
{
    return '<tr class="empty"><td colspan="' . (int)$cols . '"><div class="empty-in">' . icon('info')
        . '<span>' . e($text) . '</span>' . $actionHtml . '</div></td></tr>';
}


// ---------- Form pieces and imagery ----------

// Password input with a show / hide button
function password_input($name, $attrs = '', $id = null)
{
    $id = $id ?? 'pw_' . $name;
    return '<div class="pw"><input type="password" name="' . e($name) . '" id="' . e($id) . '" ' . $attrs . '>'
        . '<button type="button" class="pw-toggle" data-target="' . e($id) . '" aria-label="Show password" aria-pressed="false">'
        . icon('eye') . icon('eye-off', 'off') . '</button></div>';
}

// Top-down pickleball court drawing (lines only, lime). Used as imagery on court cards, the homepage and login.
// A real court is 44 ft x 20 ft with a 7 ft non-volley zone ("kitchen") on each side of the net.
function court_art($class = '')
{
    return '<svg class="court-art ' . e($class) . '" viewBox="0 0 48 24" preserveAspectRatio="xMidYMid meet" aria-hidden="true" focusable="false" fill="none" stroke="#91C900" stroke-linecap="square">'
        . '<rect x="2" y="2" width="44" height="20" stroke-width="1.6" vector-effect="non-scaling-stroke"/>'
        . '<path d="M17 2v20M31 2v20M2 12h15M31 12h15" stroke-width="1.2" vector-effect="non-scaling-stroke"/>'
        . '<path d="M24 0.8v22.4" stroke="#FFFFFF" stroke-width="2.4" stroke-dasharray="1 .6" vector-effect="non-scaling-stroke"/></svg>';
}
