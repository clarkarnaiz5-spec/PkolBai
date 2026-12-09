<?php
// =====================================================================================
// Log out: clear the session data, remove the session cookie and destroy the session,
// then go back to the login page.
// =====================================================================================
require 'config.php';

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $c = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $c['path'], $c['domain'], $c['secure'], $c['httponly']);
}

session_destroy();
redirect(BASE . '/login.php');
