<?php
/**
 * dashboard.php — Role-aware dashboard with live statistics and recent activity
 * Styled with Pine & Cream design tokens, tactile stat cards, and modern quick actions.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();

$user_id   = current_user_id();
$user_role = current_role();
$user_name = e($_SESSION['user_name'] ?? 'User');

$page_title = 'Dashboard';

$pdo = db();

// Fetch role-specific statistics safely
$stats = [
    'rides_count'     => 0,
    'bookings_count'  => 0,
    'pending_count'   => 0,
    'completed_count' => 0,
];
$recent_items = [];

try {
    if ($user_role === 'driver') {
        // Driver stats
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM rides WHERE driver_id = :uid");
        $stmt->execute([':uid' => $user_id]);
        $stats['rides_count'] = (int)$stmt->fetchColumn();

        $stmt = $pdo->prepare("
            SELECT COUNT(*) 
            FROM bookings b
            JOIN rides r ON b.ride_id = r.id
            WHERE r.driver_id = :uid AND b.status = 'pending'
        ");
        $stmt->execute([':uid' => $user_id]);
        $stats['pending_count'] = (int)$stmt->fetchColumn();

        $stmt = $pdo->prepare("
            SELECT COUNT(*) 
            FROM bookings b
            JOIN rides r ON b.ride_id = r.id
            WHERE r.driver_id = :uid AND b.status = 'confirmed'
        ");
        $stmt->execute([':uid' => $user_id]);
        $stats['bookings_count'] = (int)$stmt->fetchColumn();

        // Recent rides offered
        $stmt = $pdo->prepare("
            SELECT id, origin, destination, departure_at, available_seats, price_per_seat, status
            FROM rides
            WHERE driver_id = :uid
            ORDER BY departure_at DESC
            LIMIT 5
        ");
        $stmt->execute([':uid' => $user_id]);
        $recent_items = $stmt->fetchAll();

    } elseif ($user_role === 'passenger') {
        // Passenger stats
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE passenger_id = :uid");
        $stmt->execute([':uid' => $user_id]);
        $stats['bookings_count'] = (int)$stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE passenger_id = :uid AND status = 'pending'");
        $stmt->execute([':uid' => $user_id]);
        $stats['pending_count'] = (int)$stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE passenger_id = :uid AND status = 'confirmed'");
        $stmt->execute([':uid' => $user_id]);
        $stats['completed_count'] = (int)$stmt->fetchColumn();

        // Recent bookings
        $stmt = $pdo->prepare("
            SELECT b.id, b.seats_requested, b.total_price, b.status, r.origin, r.destination, r.departure_at
            FROM bookings b
            JOIN rides r ON b.ride_id = r.id
            WHERE b.passenger_id = :uid
            ORDER BY b.created_at DESC
            LIMIT 5
        ");
        $stmt->execute([':uid' => $user_id]);
        $recent_items = $stmt->fetchAll();

    } elseif ($user_role === 'admin') {
        // Platform wide counts
        $stats['users_count']    = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
        $stats['rides_count']    = (int)$pdo->query("SELECT COUNT(*) FROM rides")->fetchColumn();
        $stats['bookings_count'] = (int)$pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn();
        $stats['messages_count'] = (int)$pdo->query("SELECT COUNT(*) FROM contact_messages")->fetchColumn();
    }
} catch (PDOException $e) {
    // Graceful degradation
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">

  <!-- Welcome Header Banner -->
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-10 pb-6 border-b border-[#E5DFD1]">
    <div>
      <span class="text-xs font-bold uppercase tracking-wider text-[#FF6B4A] font-['Sora']">Personal Overview</span>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0B2E25] font-['Sora'] mt-1">Welcome back, <?= $user_name ?>!</h1>
      <p class="text-sm text-[#4A5A54] mt-1">Track your upcoming commuter journeys, seat requests, and vehicle listings.</p>
    </div>
    
    <div class="flex items-center gap-3">
      <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold font-['Sora'] uppercase bg-[#0F3D2E] text-[#FAF6EE] shadow-sm">
        <span class="w-2 h-2 rounded-full bg-[#FFC531]"></span>
        <?= e($user_role ?? 'passenger') ?> Profile
      </span>
    </div>
  </div>

  <!-- Role-specific Metrics Cards -->
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-12">
    <?php if ($user_role === 'driver'): ?>
      <div class="card p-6 border-[#E5DFD1]">
        <p class="text-[11px] font-bold text-[#7A8D86] uppercase tracking-wider font-['Sora']">Published Trips</p>
        <p class="text-3xl font-extrabold text-[#0B2E25] font-['Sora'] mt-2 tabular-nums"><?= $stats['rides_count'] ?></p>
        <p class="text-xs text-[#4A5A54] mt-1">Rides listed across corridors</p>
      </div>

      <div class="card p-6 border-[#E5DFD1]">
        <p class="text-[11px] font-bold text-[#7A8D86] uppercase tracking-wider font-['Sora']">Incoming Requests</p>
        <p class="text-3xl font-extrabold text-[#FF6B4A] font-['Sora'] mt-2 tabular-nums"><?= $stats['pending_count'] ?></p>
        <p class="text-xs text-[#4A5A54] mt-1">Awaiting your approval</p>
      </div>

      <div class="card p-6 border-[#E5DFD1]">
        <p class="text-[11px] font-bold text-[#7A8D86] uppercase tracking-wider font-['Sora']">Confirmed Seats</p>
        <p class="text-3xl font-extrabold text-[#15803D] font-['Sora'] mt-2 tabular-nums"><?= $stats['bookings_count'] ?></p>
        <p class="text-xs text-[#4A5A54] mt-1">Active traveling passengers</p>
      </div>

      <div class="card p-6 bg-gradient-to-br from-[#0F3D2E] to-[#0B2E25] text-white border-transparent flex flex-col justify-between">
        <div>
          <span class="text-[10px] font-bold uppercase tracking-widest text-[#FFC531] font-['Sora']">Quick Publish</span>
          <p class="text-sm font-bold mt-1">Heading to another city?</p>
        </div>
        <a href="/offer-ride.php" class="btn-primary py-2.5 px-4 text-xs uppercase tracking-wider w-full text-center mt-3 font-bold font-['Sora']">
          + Offer a Ride
        </a>
      </div>

    <?php elseif ($user_role === 'passenger'): ?>
      <div class="card p-6 border-[#E5DFD1]">
        <p class="text-[11px] font-bold text-[#7A8D86] uppercase tracking-wider font-['Sora']">Total Reservations</p>
        <p class="text-3xl font-extrabold text-[#0B2E25] font-['Sora'] mt-2 tabular-nums"><?= $stats['bookings_count'] ?></p>
        <p class="text-xs text-[#4A5A54] mt-1">All requested journeys</p>
      </div>

      <div class="card p-6 border-[#E5DFD1]">
        <p class="text-[11px] font-bold text-[#7A8D86] uppercase tracking-wider font-['Sora']">Pending Confirmation</p>
        <p class="text-3xl font-extrabold text-[#FF6B4A] font-['Sora'] mt-2 tabular-nums"><?= $stats['pending_count'] ?></p>
        <p class="text-xs text-[#4A5A54] mt-1">Waiting on driver reply</p>
      </div>

      <div class="card p-6 border-[#E5DFD1]">
        <p class="text-[11px] font-bold text-[#7A8D86] uppercase tracking-wider font-['Sora']">Confirmed Bookings</p>
        <p class="text-3xl font-extrabold text-[#15803D] font-['Sora'] mt-2 tabular-nums"><?= $stats['completed_count'] ?></p>
        <p class="text-xs text-[#4A5A54] mt-1">Ready for departure</p>
      </div>

      <div class="card p-6 bg-gradient-to-br from-[#0F3D2E] to-[#0B2E25] text-white border-transparent flex flex-col justify-between">
        <div>
          <span class="text-[10px] font-bold uppercase tracking-widest text-[#FFC531] font-['Sora']">Plan Travel</span>
          <p class="text-sm font-bold mt-1">Need an economical ride?</p>
        </div>
        <a href="/find-rides.php" class="btn-primary py-2.5 px-4 text-xs uppercase tracking-wider w-full text-center mt-3 font-bold font-['Sora']">
          Find Rides ➔
        </a>
      </div>

    <?php elseif ($user_role === 'admin'): ?>
      <div class="card p-6 border-[#E5DFD1]">
        <p class="text-[11px] font-bold text-[#7A8D86] uppercase tracking-wider font-['Sora']">Platform Users</p>
        <p class="text-3xl font-extrabold text-[#0B2E25] font-['Sora'] mt-2 tabular-nums"><?= $stats['users_count'] ?? 0 ?></p>
      </div>
      <div class="card p-6 border-[#E5DFD1]">
        <p class="text-[11px] font-bold text-[#7A8D86] uppercase tracking-wider font-['Sora']">Total Rides</p>
        <p class="text-3xl font-extrabold text-[#0F3D2E] font-['Sora'] mt-2 tabular-nums"><?= $stats['rides_count'] ?? 0 ?></p>
      </div>
      <div class="card p-6 border-[#E5DFD1]">
        <p class="text-[11px] font-bold text-[#7A8D86] uppercase tracking-wider font-['Sora']">Total Bookings</p>
        <p class="text-3xl font-extrabold text-[#FF6B4A] font-['Sora'] mt-2 tabular-nums"><?= $stats['bookings_count'] ?? 0 ?></p>
      </div>
      <div class="card p-6 border-[#E5DFD1]">
        <p class="text-[11px] font-bold text-[#7A8D86] uppercase tracking-wider font-['Sora']">Contact Inquiries</p>
        <p class="text-3xl font-extrabold text-[#9A6700] font-['Sora'] mt-2 tabular-nums"><?= $stats['messages_count'] ?? 0 ?></p>
      </div>
    <?php endif; ?>
  </div>

  <!-- Quick Shortcuts Grid -->
  <div class="mb-12">
    <div class="flex items-center justify-between mb-4">
      <h2 class="text-lg font-bold font-['Sora'] text-[#0B2E25]">Frequent Actions</h2>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">

      <a href="/find-rides.php" class="card p-6 group hover:border-[#0F3D2E]">
        <div class="flex items-start gap-4">
          <div class="w-12 h-12 rounded-2xl bg-[#FFF6DB] text-[#0F3D2E] flex items-center justify-center shrink-0 border border-[#FFE699] group-hover:scale-105 transition-transform">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/>
            </svg>
          </div>
          <div>
            <h3 class="font-bold text-[#0B2E25] font-['Sora']">Search Rides</h3>
            <p class="text-xs text-[#4A5A54] mt-1">Filter active shared trips by route corridors &amp; dates.</p>
          </div>
        </div>
      </a>

      <?php if ($user_role === 'passenger'): ?>
        <a href="/my-bookings.php" class="card p-6 group hover:border-[#0F3D2E]">
          <div class="flex items-start gap-4">
            <div class="w-12 h-12 rounded-2xl bg-[#E8F5E9] text-[#1B5E20] flex items-center justify-center shrink-0 border border-[#C8E6C9] group-hover:scale-105 transition-transform">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
              </svg>
            </div>
            <div>
              <h3 class="font-bold text-[#0B2E25] font-['Sora']">My Bookings</h3>
              <p class="text-xs text-[#4A5A54] mt-1">Review your reservations and driver contact information.</p>
            </div>
          </div>
        </a>
      <?php endif; ?>

      <?php if ($user_role === 'driver'): ?>
        <a href="/offer-ride.php" class="card p-6 group hover:border-[#0F3D2E]">
          <div class="flex items-start gap-4">
            <div class="w-12 h-12 rounded-2xl bg-[#FFF6DB] text-[#FF6B4A] flex items-center justify-center shrink-0 border border-[#FFE699] group-hover:scale-105 transition-transform">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
            </div>
            <div>
              <h3 class="font-bold text-[#0B2E25] font-['Sora']">Publish Trip</h3>
              <p class="text-xs text-[#4A5A54] mt-1">Set route, departure time, and per-seat fuel contribution.</p>
            </div>
          </div>
        </a>

        <a href="/my-rides.php" class="card p-6 group hover:border-[#0F3D2E]">
          <div class="flex items-start gap-4">
            <div class="w-12 h-12 rounded-2xl bg-[#E8F5E9] text-[#0F3D2E] flex items-center justify-center shrink-0 border border-[#C8E6C9] group-hover:scale-105 transition-transform">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
              </svg>
            </div>
            <div>
              <h3 class="font-bold text-[#0B2E25] font-['Sora']">My Rides</h3>
              <p class="text-xs text-[#4A5A54] mt-1">Manage active listings and available seat capacities.</p>
            </div>
          </div>
        </a>

        <a href="/ride-requests.php" class="card p-6 group hover:border-[#0F3D2E]">
          <div class="flex items-start gap-4">
            <div class="w-12 h-12 rounded-2xl bg-[#FEE2E2] text-[#991B1B] flex items-center justify-center shrink-0 border border-[#FECACA] group-hover:scale-105 transition-transform">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
              </svg>
            </div>
            <div>
              <h3 class="font-bold text-[#0B2E25] font-['Sora']">Ride Requests</h3>
              <p class="text-xs text-[#4A5A54] mt-1">Approve or reject incoming passenger seat requests.</p>
            </div>
          </div>
        </a>

        <a href="/driver-logs.php" class="card p-6 group hover:border-[#0F3D2E]">
          <div class="flex items-start gap-4">
            <div class="w-12 h-12 rounded-2xl bg-[#FAF6EE] text-[#0F3D2E] flex items-center justify-center shrink-0 border border-[#E5DFD1] group-hover:scale-105 transition-transform">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
              </svg>
            </div>
            <div>
              <h3 class="font-bold text-[#0B2E25] font-['Sora']">Trip &amp; Pickup Logs</h3>
              <p class="text-xs text-[#4A5A54] mt-1">Review all passengers booked or picked up with date filters.</p>
            </div>
          </div>
        </a>
      <?php endif; ?>

      <?php if ($user_role === 'admin'): ?>
        <a href="/admin/index.php" class="card p-6 group hover:border-red-400">
          <div class="flex items-start gap-4">
            <div class="w-12 h-12 rounded-2xl bg-[#FEE2E2] text-[#991B1B] flex items-center justify-center shrink-0 border border-[#FECACA]">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
              </svg>
            </div>
            <div>
              <h3 class="font-bold text-[#991B1B] font-['Sora']">Admin Panel</h3>
              <p class="text-xs text-[#4A5A54] mt-1">Manage users, rides, bookings, and platform logs.</p>
            </div>
          </div>
        </a>

        <a href="/admin/logs.php" class="card p-6 group hover:border-[#0F3D2E]">
          <div class="flex items-start gap-4">
            <div class="w-12 h-12 rounded-2xl bg-[#FFF6DB] text-[#0F3D2E] flex items-center justify-center shrink-0 border border-[#FFE699]">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
              </svg>
            </div>
            <div>
              <h3 class="font-bold text-[#0B2E25] font-['Sora']">Activity Audit Logs</h3>
              <p class="text-xs text-[#4A5A54] mt-1">Filter audit trails and export CSV or PDF reports.</p>
            </div>
          </div>
        </a>

        <a href="/admin/messages.php" class="card p-6 group hover:border-[#0F3D2E]">
          <div class="flex items-start gap-4">
            <div class="w-12 h-12 rounded-2xl bg-[#E8F5E9] text-[#0F3D2E] flex items-center justify-center shrink-0 border border-[#C8E6C9]">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
              </svg>
            </div>
            <div>
              <h3 class="font-bold text-[#0B2E25] font-['Sora']">Contact Inquiries</h3>
              <p class="text-xs text-[#4A5A54] mt-1">Read user support messages from the contact form.</p>
            </div>
          </div>
        </a>
      <?php endif; ?>

      <a href="/profile.php" class="card p-6 group hover:border-[#0F3D2E]">
        <div class="flex items-start gap-4">
          <div class="w-12 h-12 rounded-2xl bg-[#FAF6EE] text-[#0F3D2E] flex items-center justify-center shrink-0 border border-[#E5DFD1] group-hover:scale-105 transition-transform">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
            </svg>
          </div>
          <div>
            <h3 class="font-bold text-[#0B2E25] font-['Sora']">Profile &amp; Vehicles</h3>
            <p class="text-xs text-[#4A5A54] mt-1">Update phone, password, and driver vehicle registration.</p>
          </div>
        </div>
      </a>

    </div>
  </div>

  <!-- Recent Activity Ledger Card -->
  <div class="card p-0 overflow-hidden mb-8 border-[#E5DFD1]">
    <div class="px-6 py-4.5 bg-[#FAF6EE] border-b border-[#E5DFD1] flex items-center justify-between">
      <h2 class="text-sm font-bold font-['Sora'] text-[#0B2E25]">
        <?= $user_role === 'driver' ? 'Recent Offered Trips' : ($user_role === 'passenger' ? 'Recent Trip Reservations' : 'Platform Activity Log') ?>
      </h2>
      <?php if ($user_role === 'driver'): ?>
        <a href="/my-rides.php" class="text-xs font-bold text-[#0F3D2E] hover:text-[#FF6B4A] font-['Sora']">View All Rides &rarr;</a>
      <?php elseif ($user_role === 'passenger'): ?>
        <a href="/my-bookings.php" class="text-xs font-bold text-[#0F3D2E] hover:text-[#FF6B4A] font-['Sora']">View All Bookings &rarr;</a>
      <?php endif; ?>
    </div>

    <div class="p-6">
      <?php if (empty($recent_items)): ?>
        <div class="text-center py-10">
          <p class="text-sm text-[#7A8D86]">No recent activity recorded yet.</p>
          <?php if ($user_role === 'passenger'): ?>
            <a href="/find-rides.php" class="btn-primary mt-4 py-2 px-4 text-xs uppercase">
              Search Your First Ride
            </a>
          <?php elseif ($user_role === 'driver'): ?>
            <a href="/offer-ride.php" class="btn-primary mt-4 py-2 px-4 text-xs uppercase">
              Publish Your First Trip
            </a>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <div class="divide-y divide-[#E5DFD1]">
          <?php foreach ($recent_items as $item): ?>
            <div class="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div>
                <p class="font-bold text-[#0B2E25] text-sm font-['Sora'] flex items-center gap-2">
                  <span><?= e($item['origin']) ?></span>
                  <span class="text-[#FF6B4A]">&rarr;</span>
                  <span><?= e($item['destination']) ?></span>
                </p>
                <p class="text-xs text-[#7A8D86] mt-0.5">
                  Departure: <?= date('D, M j, Y · g:i A', strtotime($item['departure_at'])) ?>
                </p>
              </div>
              <div class="flex items-center gap-3">
                <?= render_badge($item['status']) ?>
                <?php if (isset($item['price_per_seat'])): ?>
                  <span class="text-xs font-bold text-[#0B2E25] font-['Sora'] tabular-nums"><?= format_currency($item['price_per_seat']) ?>/seat</span>
                <?php elseif (isset($item['total_price'])): ?>
                  <span class="text-xs font-bold text-[#0B2E25] font-['Sora'] tabular-nums"><?= format_currency($item['total_price']) ?></span>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
