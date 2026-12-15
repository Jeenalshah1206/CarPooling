<?php
/**
 * logout.php — Safely destroy the user session.
 * Accepts only POST requests (with CSRF) to prevent forced logout via GET.
 */
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    // Store flash BEFORE destroying, then destroy, then restart to carry flash
    $_SESSION['_pending_flash'] = ['type' => 'info', 'message' => 'You have been signed out.'];
    $pending = $_SESSION['_pending_flash'];
    logout_user();          // destroys session fully
    session_start();        // new clean session
    $_SESSION['flash'] = $pending;
    redirect('/login.php');
}

// GET access: just redirect without logging out
redirect('/index.php');
