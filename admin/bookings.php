<?php
/**
 * admin/bookings.php — Manage system bookings with pagination
 * Strict role check: admin only.
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_login('admin');

$pdo = db();

$status_filter = $_GET['status'] ?? 'all';
$q             = trim($_GET['q'] ?? '');
$page          = max(1, (int)($_GET['page'] ?? 1));

$conditions = ['1=1'];
$params     = [];

if ($status_filter !== 'all' && in_array($status_filter, ['pending', 'confirmed', 'rejected', 'cancelled', 'completed'], true)) {
    $conditions[]      = "b.status = :status";
    $params[':status'] = $status_filter;
} else {
    $status_filter = 'all';
}

if ($q !== '') {
    $conditions[] = "(r.origin LIKE :q1 OR r.destination LIKE :q2 OR u_pass.name LIKE :q3 OR u_driv.name LIKE :q4)";
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
    $params[':q3'] = '%' . $q . '%';
    $params[':q4'] = '%' . $q . '%';
}

$where = implode(' AND ', $conditions);

$sql = "
    SELECT b.*,
           r.origin, r.destination, r.departure_at,
           u_pass.name AS passenger_name, u_pass.email AS passenger_email,
           u_driv.name AS driver_name, u_driv.email AS driver_email
    FROM bookings b
    JOIN rides r ON b.ride_id = r.id
    JOIN users u_pass ON b.passenger_id = u_pass.id
    JOIN users u_driv ON r.driver_id = u_driv.id
    WHERE $where
    ORDER BY b.id DESC
";

try {
    $result   = paginate($sql, $params, $page, 20);
    $bookings = $result['items'];
} catch (Throwable $e) {
    error_log('[AdminBookings] Query error: ' . $e->getMessage());
    $result   = ['items' => [], 'total' => 0, 'pages' => 1, 'page' => 1, 'per_page' => 20];
    $bookings = [];
    flash_set('error', 'Unable to load bookings.');
}

$page_title = 'Manage Bookings — Admin';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container">
  <div class="mb-6">
    <span class="text-xs font-bold uppercase tracking-wider text-[#DC2626] font-['Sora']">Admin Portal</span>
    <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0B2E25] font-['Sora'] mt-1">All System Bookings</h1>
    <p class="text-[#4A5A54] text-sm mt-1">Audit passenger seat reservations, financial totals, and transaction states.</p>
  </div>

  <?php include __DIR__ . '/_nav.php'; ?>
  <?php render_flash(); ?>

  <div class="card p-4 sm:p-5 mb-6 flex flex-col sm:flex-row gap-4 items-center justify-between">
    <form action="/admin/bookings.php" method="GET" class="flex flex-1 items-center gap-3 w-full sm:w-auto flex-wrap">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search route, passenger, or driver..." class="form-input sm:w-72">
      <select name="status" class="form-input sm:w-44 bg-white">
        <option value="all"       <?= $status_filter === 'all' ? 'selected' : '' ?>>All Statuses</option>
        <option value="pending"   <?= $status_filter === 'pending' ? 'selected' : '' ?>>Pending</option>
        <option value="confirmed" <?= $status_filter === 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
        <option value="completed" <?= $status_filter === 'completed' ? 'selected' : '' ?>>Completed</option>
        <option value="cancelled" <?= $status_filter === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
        <option value="rejected"  <?= $status_filter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
      </select>
      <button type="submit" class="btn-primary py-2.5 px-4 text-xs uppercase tracking-wider">Filter</button>
      <?php if ($q !== '' || $status_filter !== 'all'): ?>
        <a href="/admin/bookings.php" class="text-xs text-[#4A5A54] hover:underline">Clear</a>
      <?php endif; ?>
    </form>
    <div class="text-xs font-semibold text-[#4A5A54]">
      Total: <?= (int)$result['total'] ?> bookings
    </div>
  </div>

  <div class="card p-0 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-left text-sm">
        <thead class="bg-[#FAF6EE] border-b border-[#E5DFD1] text-xs uppercase font-bold text-[#4A5A54] tracking-wider font-['Sora']">
          <tr>
            <th class="px-6 py-3.5">Booking ID / Route</th>
            <th class="px-6 py-3.5">Passenger</th>
            <th class="px-6 py-3.5">Driver</th>
            <th class="px-6 py-3.5">Seats &amp; Total</th>
            <th class="px-6 py-3.5">Status</th>
            <th class="px-6 py-3.5">Date</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-[#E5DFD1]">
          <?php foreach ($bookings as $b): ?>
            <tr class="hover:bg-[#FAF6EE]/60 transition-colors">
              <td class="px-6 py-4">
                <span class="text-xs text-[#7A8D86] font-mono">#<?= $b['id'] ?> (Ride #<?= $b['ride_id'] ?>)</span>
                <div class="font-bold text-[#0B2E25] mt-0.5">
                  <?= e($b['origin']) ?> &rarr; <?= e($b['destination']) ?>
                </div>
                <div class="text-xs text-[#4A5A54] mt-0.5">
                  Trip Date: <?= date('d-m-Y', strtotime($b['departure_at'])) ?>
                </div>
              </td>
              <td class="px-6 py-4">
                <div class="font-semibold text-[#0B2E25]"><?= e($b['passenger_name']) ?></div>
                <div class="text-xs text-[#4A5A54]"><?= e($b['passenger_email']) ?></div>
              </td>
              <td class="px-6 py-4">
                <div class="font-semibold text-[#0B2E25]"><?= e($b['driver_name']) ?></div>
                <div class="text-xs text-[#4A5A54]"><?= e($b['driver_email']) ?></div>
              </td>
              <td class="px-6 py-4 text-xs">
                <div><strong><?= (int)$b['seats_requested'] ?></strong> seat(s)</div>
                <div class="text-[#0B2E25] font-bold mt-0.5"><?= format_currency($b['total_price']) ?></div>
              </td>
              <td class="px-6 py-4">
                <?= render_badge($b['status']) ?>
              </td>
              <td class="px-6 py-4 text-xs text-[#4A5A54]">
                <?= date('d-m-Y h:i A', strtotime($b['created_at'])) ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="px-6 pb-4">
      <?= render_pagination($result['page'], $result['pages'], ['q' => $q, 'status' => $status_filter]) ?>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
