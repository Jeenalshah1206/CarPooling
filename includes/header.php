<?php
/**
 * Site-wide header.
 * Expects $page_title to be set by the including page.
 * Requires: includes/auth.php (already started session), includes/functions.php
 */

if (!isset($page_title)) $page_title = 'RideShare';
$site_name = 'RideShare';
if (function_exists('sync_session_user')) {
    sync_session_user();
}
$nav_user_id   = current_user_id();
$nav_user_name = e($_SESSION['user_name'] ?? '');
$nav_role      = current_role();
?>
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#0F3D2E">
  <meta name="description" content="<?= e($page_description ?? 'RideShare — Share rides, save money together across daily Indian commuter corridors.') ?>">
  <title><?= e($page_title) ?> — <?= e($site_name) ?></title>
  
  <link rel="icon" type="image/svg+xml" href="/assets/images/logo-mark.svg">
  <link rel="stylesheet" href="/assets/css/app.css">
  
  <!-- Google Fonts: Sora (Headings) & Inter (Body) -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@500;600;700;800&display=swap" rel="stylesheet">
</head>
<body class="flex flex-col min-h-full bg-[#FAF6EE] text-[#1A2421]">

<!-- ── Navigation ──────────────────────────────────────────────── -->
<header class="bg-[#FFFFFF] border-b border-[#E5DFD1] sticky top-0 z-50 shadow-sm backdrop-blur-md bg-opacity-95">
  <nav class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">

    <!-- Brand Logo -->
    <a href="/index.php" class="flex items-center gap-3 shrink-0 group">
      <img src="/assets/images/logo-mark.svg" alt="RideShare Logo" class="w-10 h-10 transition-transform duration-200 group-hover:scale-105">
      <div class="flex flex-col">
        <span class="font-extrabold text-2xl tracking-tight text-[#0B2E25] font-['Sora'] leading-none">
          Ride<span class="text-[#FF6B4A]">Share</span><span class="text-[#FFC531]">.</span>
        </span>
        <span class="text-[10px] font-semibold text-[#7A8D86] tracking-wider uppercase hidden sm:block mt-0.5">Commute Together</span>
      </div>
    </a>

    <!-- Desktop Nav Links -->
    <div class="hidden md:flex items-center gap-1.5 bg-[#FAF6EE] p-1.5 rounded-xl border border-[#E5DFD1]">
      <a href="/index.php"       class="nav-link <?= (basename($_SERVER['PHP_SELF']) == 'index.php') ? 'active' : '' ?>">Home</a>
      <a href="/find-rides.php"  class="nav-link <?= (basename($_SERVER['PHP_SELF']) == 'find-rides.php') ? 'active' : '' ?>">Find Rides</a>
      <a href="/about.php"       class="nav-link <?= (basename($_SERVER['PHP_SELF']) == 'about.php') ? 'active' : '' ?>">About</a>
      <a href="/contact.php"     class="nav-link <?= (basename($_SERVER['PHP_SELF']) == 'contact.php') ? 'active' : '' ?>">Contact</a>
    </div>

    <!-- Right Side Actions -->
    <div class="flex items-center gap-3">
      <?php if ($nav_user_id): ?>
        <!-- Offer Ride CTA (Driver only) -->
        <?php if ($nav_role === 'driver'): ?>
          <a href="/offer-ride.php" class="hidden sm:inline-flex btn-primary py-2 px-4 text-xs uppercase tracking-wider">
            + Offer a Ride
          </a>
        <?php endif; ?>

        <!-- User Menu Dropdown -->
        <div class="relative" id="userMenu">
          <button id="userMenuBtn"
                  class="flex items-center gap-2.5 p-1.5 pr-3 rounded-full border border-[#E5DFD1] hover:border-[#0F3D2E] bg-white transition-all duration-150"
                  aria-expanded="false" aria-haspopup="true">
            <span class="w-8 h-8 rounded-full bg-[#0F3D2E] text-[#FAF6EE] flex items-center justify-center font-bold text-xs font-['Sora'] shadow-sm">
              <?= mb_substr($_SESSION['user_name'] ?? 'U', 0, 1) ?>
            </span>
            <span class="hidden sm:inline font-semibold text-xs text-[#0B2E25] max-w-[120px] truncate"><?= $nav_user_name ?></span>
            <svg class="w-3.5 h-3.5 text-[#7A8D86]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
            </svg>
          </button>

          <!-- Dropdown List -->
          <div id="userMenuDropdown"
               class="hidden absolute right-0 mt-2.5 w-56 bg-white rounded-2xl shadow-xl border border-[#E5DFD1] py-2 z-50 animate-fadeIn">
            <div class="px-4 py-2.5 border-b border-[#E5DFD1] bg-[#FAF6EE] rounded-t-2xl">
              <p class="text-[10px] uppercase font-bold text-[#7A8D86] tracking-wider">Signed in as</p>
              <p class="text-sm font-bold text-[#0B2E25] truncate"><?= $nav_user_name ?></p>
              <span class="inline-block mt-0.5 px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-[#0F3D2E] text-[#FAF6EE]">
                <?= e($nav_role ?? '') ?>
              </span>
            </div>
            
            <a href="/dashboard.php" class="dropdown-item mt-1">
              <svg class="w-4 h-4 text-[#0F3D2E]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
              Dashboard
            </a>
            <a href="/profile.php" class="dropdown-item">
              <svg class="w-4 h-4 text-[#0F3D2E]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
              Profile Settings
            </a>

            <?php if ($nav_role === 'passenger'): ?>
              <a href="/my-bookings.php" class="dropdown-item">
                <svg class="w-4 h-4 text-[#FF6B4A]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                My Bookings
              </a>
            <?php elseif ($nav_role === 'driver'): ?>
              <a href="/my-rides.php" class="dropdown-item">
                <svg class="w-4 h-4 text-[#0F3D2E]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                My Rides
              </a>
              <a href="/ride-requests.php" class="dropdown-item">
                <svg class="w-4 h-4 text-[#FF6B4A]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                Incoming Requests
              </a>
              <a href="/driver-logs.php" class="dropdown-item">
                <svg class="w-4 h-4 text-[#0F3D2E]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Trip Logs
              </a>
            <?php elseif ($nav_role === 'admin'): ?>
              <a href="/admin/index.php" class="dropdown-item font-bold text-[#DC2626]">
                <svg class="w-4 h-4 text-[#DC2626]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                Admin Panel
              </a>
              <a href="/admin/logs.php" class="dropdown-item">
                <svg class="w-4 h-4 text-[#0F3D2E]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                Activity Logs
              </a>
              <a href="/admin/messages.php" class="dropdown-item">
                <svg class="w-4 h-4 text-[#0F3D2E]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                Contact Messages
              </a>
            <?php endif; ?>

            <div class="border-t border-[#E5DFD1] my-1"></div>
            <form action="/logout.php" method="POST" class="m-0">
              <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
              <button type="submit" class="dropdown-item text-red-600 hover:bg-red-50 hover:text-red-700">
                <svg class="w-4 h-4 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                Sign Out
              </button>
            </form>
          </div>
        </div>

      <?php else: ?>
        <!-- Guest Links -->
        <a href="/login.php" class="btn-secondary py-2 px-3.5 text-xs font-['Sora']">
          Log In
        </a>
        <a href="/register.php" class="btn-primary py-2 px-4 text-xs uppercase tracking-wider">
          Sign Up
        </a>
      <?php endif; ?>

      <!-- Mobile Hamburger Button -->
      <button id="mobileMenuBtn"
              class="md:hidden p-2 rounded-xl text-[#0B2E25] hover:bg-[#F2EDE0] border border-[#E5DFD1] transition-colors"
              aria-label="Toggle navigation menu">
        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
        </svg>
      </button>
    </div>
  </nav>

  <!-- Mobile Dropdown Navigation -->
  <div id="mobileMenu" class="hidden md:hidden border-t border-[#E5DFD1] bg-[#FFFFFF] px-4 pt-3 pb-5 space-y-2">
    <a href="/index.php"       class="block px-3 py-2 rounded-lg font-semibold text-sm <?= (basename($_SERVER['PHP_SELF']) == 'index.php') ? 'bg-[#F2EDE0] text-[#0F3D2E]' : 'text-[#4A5A54]' ?>">Home</a>
    <a href="/find-rides.php"  class="block px-3 py-2 rounded-lg font-semibold text-sm <?= (basename($_SERVER['PHP_SELF']) == 'find-rides.php') ? 'bg-[#F2EDE0] text-[#0F3D2E]' : 'text-[#4A5A54]' ?>">Find Rides</a>
    <a href="/about.php"       class="block px-3 py-2 rounded-lg font-semibold text-sm <?= (basename($_SERVER['PHP_SELF']) == 'about.php') ? 'bg-[#F2EDE0] text-[#0F3D2E]' : 'text-[#4A5A54]' ?>">About</a>
    <a href="/contact.php"     class="block px-3 py-2 rounded-lg font-semibold text-sm <?= (basename($_SERVER['PHP_SELF']) == 'contact.php') ? 'bg-[#F2EDE0] text-[#0F3D2E]' : 'text-[#4A5A54]' ?>">Contact</a>
    <?php if ($nav_role === 'driver'): ?>
      <div class="pt-2 space-y-2">
        <a href="/driver-logs.php" class="block px-3 py-2 rounded-lg font-semibold text-sm text-[#4A5A54]">Trip Logs</a>
        <a href="/offer-ride.php" class="block w-full text-center btn-primary py-2.5 text-xs uppercase">
          + Offer a Ride
        </a>
      </div>
    <?php elseif ($nav_role === 'admin'): ?>
      <div class="pt-2 space-y-1">
        <a href="/admin/index.php" class="block px-3 py-2 rounded-lg font-semibold text-sm text-[#DC2626]">Admin Panel</a>
        <a href="/admin/logs.php" class="block px-3 py-2 rounded-lg font-semibold text-sm text-[#4A5A54]">Activity Logs</a>
        <a href="/admin/messages.php" class="block px-3 py-2 rounded-lg font-semibold text-sm text-[#4A5A54]">Contact Messages</a>
      </div>
    <?php endif; ?>
  </div>
</header>

<!-- Flash Alerts Container -->
<?php if (!empty($_SESSION['flash'])): ?>
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mt-4">
    <?php render_flash(); ?>
  </div>
<?php endif; ?>

<!-- ── Main Content Container ──────────────────────────────────── -->
<main class="flex-1">
