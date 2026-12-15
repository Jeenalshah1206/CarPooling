<?php
/**
 * admin/index.php — Administrator Dashboard
 * Includes recent activity block (latest 10 logs) and links to Logs & Messages.
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_login('admin');

$pdo = db();

try {
    $stats = [
        'total_users'      => (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(),
        'drivers'          => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'driver'")->fetchColumn(),
        'passengers'       => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'passenger'")->fetchColumn(),
        'total_rides'      => (int)$pdo->query("SELECT COUNT(*) FROM rides")->fetchColumn(),
        'published_rides'  => (int)$pdo->query("SELECT COUNT(*) FROM rides WHERE status = 'published'")->fetchColumn(),
        'total_bookings'   => (int)$pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn(),
        'confirmed_b'      => (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'confirmed'")->fetchColumn(),
        'contact_messages' => (int)$pdo->query("SELECT COUNT(*) FROM contact_messages")->fetchColumn(),
        'unread_messages'  => (int)$pdo->query("SELECT COUNT(*) FROM contact_messages WHERE is_read = 0")->fetchColumn(),
    ];

    $recent_users = $pdo->query("SELECT id, name, email, role, status, created_at FROM users ORDER BY id DESC LIMIT 5")->fetchAll();

    $recent_rides = $pdo->query("
        SELECT r.id, r.origin, r.destination, r.departure_at, r.status, r.price_per_seat, u.name AS driver_name
        FROM rides r
        JOIN users u ON r.driver_id = u.id
        ORDER BY r.id DESC LIMIT 5
    ")->fetchAll();

    $recent_logs = $pdo->query("
        SELECT al.*, u.name AS actor_name
        FROM activity_logs al
        LEFT JOIN users u ON al.actor_id = u.id
        ORDER BY al.created_at DESC, al.id DESC
        LIMIT 10
    ")->fetchAll();
} catch (Throwable $e) {
    error_log('[AdminIndex] Load failed: ' . $e->getMessage());
    $stats = ['total_users' => 0, 'drivers' => 0, 'passengers' => 0, 'total_rides' => 0, 'published_rides' => 0, 'total_bookings' => 0, 'confirmed_b' => 0, 'contact_messages' => 0, 'unread_messages' => 0];
    $recent_users = [];
    $recent_rides = [];
    $recent_logs  = [];
}

$page_title = 'Admin Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
    <div>
      <div class="flex items-center gap-2 mb-1">
        <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-[#FEE2E2] text-[#991B1B] uppercase tracking-wide font-['Sora']">Admin Portal</span>
        <span class="text-xs text-[#4A5A54]">System Monitoring &amp; Control</span>
      </div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0B2E25] font-['Sora']">Platform Overview</h1>
    </div>
  </div>

  <?php include __DIR__ . '/_nav.php'; ?>
  <?php render_flash(); ?>

  <!-- Global Metrics -->
  <div class="grid grid-cols-2 sm:grid-cols-4 gap-5 mb-10">
    <div class="card p-5">
      <span class="text-xs font-bold text-[#7A8D86] uppercase tracking-wider font-['Sora']">Total Users</span>
      <p class="text-3xl font-extrabold text-[#0B2E25] font-['Sora'] mt-2 tabular-nums"><?= $stats['total_users'] ?></p>
      <span class="text-xs text-[#4A5A54] mt-1 block"><?= $stats['drivers'] ?> drivers &middot; <?= $stats['passengers'] ?> passengers</span>
    </div>

    <div class="card p-5">
      <span class="text-xs font-bold text-[#7A8D86] uppercase tracking-wider font-['Sora']">Published Rides</span>
      <p class="text-3xl font-extrabold text-[#0F3D2E] font-['Sora'] mt-2 tabular-nums"><?= $stats['published_rides'] ?></p>
      <span class="text-xs text-[#4A5A54] mt-1 block">Total all-time: <?= $stats['total_rides'] ?></span>
    </div>

    <div class="card p-5">
      <span class="text-xs font-bold text-[#7A8D86] uppercase tracking-wider font-['Sora']">Total Bookings</span>
      <p class="text-3xl font-extrabold text-[#15803D] font-['Sora'] mt-2 tabular-nums"><?= $stats['total_bookings'] ?></p>
      <span class="text-xs text-[#4A5A54] mt-1 block"><?= $stats['confirmed_b'] ?> confirmed</span>
    </div>

    <a href="/admin/messages.php" class="card p-5 hover:border-[#0F3D2E] block">
      <span class="text-xs font-bold text-[#7A8D86] uppercase tracking-wider font-['Sora']">Support Messages</span>
      <p class="text-3xl font-extrabold text-[#FF6B4A] font-['Sora'] mt-2 tabular-nums"><?= $stats['contact_messages'] ?></p>
      <span class="text-xs text-[#4A5A54] mt-1 block"><?= $stats['unread_messages'] ?> unread &rarr; View</span>
    </a>
  </div>

  <!-- Recent Activity (Latest 10) -->
  <div class="card p-0 overflow-hidden mb-8">
    <div class="px-6 py-4 bg-[#FAF6EE] border-b border-[#E5DFD1] flex items-center justify-between">
      <h2 class="font-bold text-[#0B2E25] text-sm font-['Sora']">Recent Activity (Latest 10)</h2>
      <a href="/admin/logs.php" class="text-xs font-bold text-[#0F3D2E] hover:text-[#FF6B4A]">View All &amp; Export &rarr;</a>
    </div>
    <?php if (empty($recent_logs)): ?>
      <div class="p-6 text-center text-xs text-[#7A8D86]">No activity logs recorded yet.</div>
    <?php else: ?>
      <div class="divide-y divide-[#E5DFD1]">
        <?php foreach ($recent_logs as $log): ?>
          <div class="px-6 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
            <div class="flex items-center gap-2.5 flex-wrap">
              <span class="px-2 py-0.5 rounded bg-[#FFF6DB] border border-[#FFE699] text-[#0F3D2E] font-mono font-bold text-[10px]">
                <?= e($log['action']) ?>
              </span>
              <span class="text-[#1A2421] font-medium"><?= e($log['description']) ?></span>
            </div>
            <div class="text-[#7A8D86] whitespace-nowrap tabular-nums">
              <?= e($log['actor_name'] ?: 'System') ?> (<?= e($log['actor_role']) ?>) &middot; <?= e(fmt_log_datetime($log['created_at'])) ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- Recent Tables Section -->
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
    <div class="card p-0 overflow-hidden">
      <div class="px-6 py-4 bg-[#FAF6EE] border-b border-[#E5DFD1] flex items-center justify-between">
        <h3 class="font-bold text-[#0B2E25] text-sm font-['Sora']">Recent Registered Users</h3>
        <a href="/admin/users.php" class="text-xs font-bold text-[#0F3D2E] hover:text-[#FF6B4A]">View all &rarr;</a>
      </div>
      <div class="divide-y divide-[#E5DFD1]">
        <?php foreach ($recent_users as $u): ?>
          <div class="p-4 flex items-center justify-between text-sm">
            <div>
              <p class="font-semibold text-[#0B2E25]"><?= e($u['name']) ?></p>
              <p class="text-xs text-[#4A5A54]"><?= e($u['email']) ?></p>
            </div>
            <div class="flex items-center gap-2">
              <?= render_badge($u['role']) ?>
              <?= render_badge($u['status']) ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="card p-0 overflow-hidden">
      <div class="px-6 py-4 bg-[#FAF6EE] border-b border-[#E5DFD1] flex items-center justify-between">
        <h3 class="font-bold text-[#0B2E25] text-sm font-['Sora']">Recent Ride Listings</h3>
        <a href="/admin/rides.php" class="text-xs font-bold text-[#0F3D2E] hover:text-[#FF6B4A]">View all &rarr;</a>
      </div>
      <div class="divide-y divide-[#E5DFD1]">
        <?php foreach ($recent_rides as $r): ?>
          <div class="p-4 flex items-center justify-between text-sm">
            <div>
              <p class="font-semibold text-[#0B2E25]"><?= e($r['origin']) ?> &rarr; <?= e($r['destination']) ?></p>
              <p class="text-xs text-[#4A5A54]">Driver: <?= e($r['driver_name']) ?> &middot; <?= date('M j, Y', strtotime($r['departure_at'])) ?></p>
            </div>
            <div class="flex items-center gap-2">
              <?= render_badge($r['status']) ?>
              <span class="text-xs font-bold text-[#0B2E25]"><?= format_currency($r['price_per_seat']) ?></span>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
