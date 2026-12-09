<?php
// =====================================================================================
// Page frame for logged-in pages: left sidebar (menu by role), top bar, page title,
// notifications, footer. Same frame for the Main Admin, Court Admins and players.
//   $title   = page heading            $active  = menu slug of the current page
//   $tab     = browser-tab name (defaults to $title)
//   $lead    = optional short line under the heading (HTML)
//   $actions = optional HTML shown at the right of the heading
// Browser-tab title follows the role: "Admin Dashboard | ...", "Court Admin Dashboard | ...", "Find Court | ...".
// =====================================================================================

function page_start($title, $active, $tab = null, $lead = null, $actions = '')
{
    global $pdo;

    $u = $_SESSION['user'];
    $role = $u['role'];

    // Past reservations that were not cancelled become Completed automatically
    // (uses the real end date-time, so a reservation that runs past midnight is completed only after it really ends)
    $pdo->exec("UPDATE reservations SET status = 'completed' WHERE status = 'reserved' AND end_at < NOW()");

    $prefix   = ['admin' => 'Admin ', 'court_admin' => 'Court Admin '][$role] ?? '';
    $tabTitle = $prefix . ($tab ?? $title) . ' | ' . APP_NAME;
    $menu     = role_menu($role);

    html_head($tabTitle, 'app role-' . $role);
    ?>
<div class="shell">
<?php app_sidebar($u, $active); ?>
<div class="main">
  <header class="topbar">
    <button type="button" class="icon-btn side-open" data-side-open aria-controls="side" aria-expanded="false" aria-label="Open menu"><?= icon('menu') ?></button>
    <nav class="crumbs" aria-label="Breadcrumb">
      <span><?= e(role_label($role)) ?></span>
      <?php if ($role === 'court_admin' && !empty($u['venue_name']) && in_array($active, ['dashboard', 'court', 'reservations', 'tournaments'], true)): ?>
        <?= icon('chevron-right') ?><span><?= e($u['venue_name']) ?></span>
      <?php endif; ?>
      <?= icon('chevron-right') ?><b><?= e($menu[$active][0] ?? $title) ?></b>
    </nav>
    <a class="top-brand" href="<?= home_for($role) ?>"><?= logo_img('nav') ?></a>
  </header>

  <main id="content" class="page">
    <div class="page-head">
      <div>
        <h1><?= e($title) ?></h1>
        <?php if ($lead !== null && $lead !== ''): ?>
          <p class="lead"><?= $lead ?></p>
        <?php endif; ?>
      </div>
      <?php if ($actions): ?>
        <div class="page-actions"><?= $actions ?></div>
      <?php endif; ?>
    </div>
<?php
    echo flash_html();

    if ($role === 'court_admin' && venue_is_suspended() && $active !== 'courts') {
        $msg = '<b>' . e($u['venue_name']) . ' is suspended.</b> ' . e(substr(VENUE_SUSPENDED_MSG, strlen('Venue Suspended – ')))
            . (count($u['venues'] ?? []) > 1 ? ' Your other courts are not affected.' : '');
        echo alert_html($msg, 'error', false, true);
    }
}

function page_end()
{
    ?>
  </main>
  <footer class="app-foot">
    <span>© <?= date('Y') ?> <?= e(APP_NAME) ?></span>
  </footer>
</div>
</div>
<?php
    page_scripts();
    echo '</body></html>';
}
