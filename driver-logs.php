 <?php
/**
 * driver-logs.php — Driver trip & pickup log
 * Lists every confirmed, completed, or cancelled booking across the driver's rides.
 * Built directly from bookings JOIN rides JOIN users (passenger & driver).
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login('driver');

$driver_id = current_user_id();
$day       = trim($_GET['day'] ?? '');
$date_from = trim($_GET['date_from'] ?? '');
$date_to   = trim($_GET['date_to'] ?? '');
$status    = $_GET['status'] ?? 'all';
$page      = max(1, (int)($_GET['page'] ?? 1));

$allowed_statuses = ['all', 'confirmed', 'completed', 'cancelled'];
if (!in_array($status, $allowed_statuses, true)) {
    $status = 'all';
}

$conditions = [
    "r.driver_id = :did",
    "b.status IN ('confirmed', 'completed', 'cancelled')"
];
$params = [':did' => $driver_id];

if ($status !== 'all') {
    $conditions[] = "b.status = :status";
    $params[':status'] = $status;
}
if ($day !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
    $conditions[] = "DATE(r.departure_at) = :day";
    $params[':day'] = $day;
    $date_from = '';
    $date_to   = '';
} else {
    $day = '';
    if ($date_from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from)) {
        $conditions[] = "DATE(r.departure_at) >= :date_from";
        $params[':date_from'] = $date_from;
    } else {
        $date_from = '';
    }
    if ($date_to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to)) {
        $conditions[] = "DATE(r.departure_at) <= :date_to";
        $params[':date_to'] = $date_to;
    } else {
        $date_to = '';
    }
}

$where = implode(' AND ', $conditions);

$sql = "
    SELECT b.id AS booking_id,
           b.seats_requested,
           b.total_price,
           b.status AS booking_status,
           b.passenger_confirmed_at,
           b.created_at AS booked_at,
           r.id AS ride_id,
           r.origin,
           r.destination,
           r.departure_at,
           p.name AS passenger_name,
           p.phone AS passenger_phone,
           d.name AS driver_name,
           dr.rating AS review_rating,
           dr.review_text
    FROM bookings b
    JOIN rides r ON b.ride_id = r.id
    JOIN users p ON b.passenger_id = p.id
    JOIN users d ON r.driver_id = d.id
    LEFT JOIN driver_reviews dr ON dr.booking_id = b.id
    WHERE $where
    ORDER BY r.departure_at DESC, b.id DESC
";

try {
    $result = paginate($sql, $params, $page, 15);
    $logs   = $result['items'];

    // Daily / filtered summary: Total Income & Total Rides
    $sum_conditions = $conditions;
    $sum_params     = $params;
    if ($day !== '') {
        $summary_label = 'Day: ' . date('d-m-Y', strtotime($day));
    } elseif ($date_from !== '' || $date_to !== '') {
        $summary_label = 'Filtered Range';
    } else {
        $sum_conditions[] = "DATE(r.departure_at) = CURDATE()";
        $summary_label = 'Today (' . date('d-m-Y') . ')';
    }
    $sum_where = implode(' AND ', $sum_conditions);
    $ride_expr = ($status === 'cancelled')
        ? "COUNT(DISTINCT r.id)"
        : "COUNT(DISTINCT CASE WHEN b.status IN ('confirmed', 'completed') THEN r.id END)";
    $sum_stmt = db()->prepare("
        SELECT COALESCE(SUM(CASE WHEN b.status IN ('confirmed', 'completed') THEN b.total_price ELSE 0 END), 0) AS total_income,
               $ride_expr AS total_rides,
               SUM(CASE WHEN b.status IN ('confirmed', 'completed') THEN 1 ELSE 0 END) AS active_bookings,
               SUM(CASE WHEN b.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_bookings
        FROM bookings b
        JOIN rides r ON b.ride_id = r.id
        WHERE $sum_where
    ");
    $sum_stmt->execute($sum_params);
    $summary = $sum_stmt->fetch() ?: ['total_income' => 0, 'total_rides' => 0, 'active_bookings' => 0, 'cancelled_bookings' => 0];
} catch (Throwable $e) {
    error_log('[DriverLogs] Query failed: ' . $e->getMessage());
    $result  = ['items' => [], 'total' => 0, 'pages' => 1, 'page' => 1, 'per_page' => 15];
    $logs    = [];
    $summary = ['total_income' => 0, 'total_rides' => 0, 'active_bookings' => 0, 'cancelled_bookings' => 0];
    $summary_label = 'Today (' . date('d-m-Y') . ')';
    flash_set('error', 'Unable to load trip logs right now.');
}

$page_title = 'Trip & Pickup Logs';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-container">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
    <div>
      <a href="/my-rides.php" class="text-xs uppercase font-bold tracking-wider text-[#0F3D2E] hover:text-[#FF6B4A] inline-flex items-center gap-1.5 font-['Sora'] mb-1">
        &larr; Back to My Rides
      </a>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0B2E25] font-['Sora']">Trip &amp; Pickup Logs</h1>
      <p class="text-sm text-[#4A5A54] mt-1">Record of every passenger pickup and booking across your rides (confirmed, completed, and cancelled).</p>
    </div>
    <a href="/ride-requests.php" class="btn-secondary py-2 px-4 text-xs font-semibold">
      Pending Requests
    </a>
  </div>

  <!-- Daily Summary Cards -->
  <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
    <div class="card p-5">
      <span class="text-[11px] font-bold uppercase tracking-wider text-[#7A8D86] font-['Sora'] block">Total Income &middot; <?= e($summary_label) ?></span>
      <div class="text-2xl font-extrabold text-[#0F3D2E] font-['Sora'] mt-1 tabular-nums">
        <?= format_currency((float)$summary['total_income']) ?>
      </div>
      <span class="text-xs text-[#4A5A54] mt-0.5 block">From confirmed &amp; completed bookings</span>
    </div>
    <div class="card p-5">
      <span class="text-[11px] font-bold uppercase tracking-wider text-[#7A8D86] font-['Sora'] block">Total Rides &middot; <?= e($summary_label) ?></span>
      <div class="text-2xl font-extrabold text-[#0B2E25] font-['Sora'] mt-1 tabular-nums">
        <?= (int)$summary['total_rides'] ?>
      </div>
      <span class="text-xs text-[#4A5A54] mt-0.5 block"><?= (int)$summary['active_bookings'] ?> passenger booking(s)</span>
    </div>
    <div class="card p-5">
      <span class="text-[11px] font-bold uppercase tracking-wider text-[#7A8D86] font-['Sora'] block">Cancelled &middot; <?= e($summary_label) ?></span>
      <div class="text-2xl font-extrabold text-[#9A6700] font-['Sora'] mt-1 tabular-nums">
        <?= (int)$summary['cancelled_bookings'] ?>
      </div>
      <span class="text-xs text-[#4A5A54] mt-0.5 block">Cancelled booking(s)</span>
    </div>
  </div>

  <!-- Filter Bar -->
  <div class="card p-5 mb-6">
    <form action="/driver-logs.php" method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4 items-end">
      <div>
        <label for="day" class="form-label">Specific Day</label>
        <input type="date" id="day" name="day" value="<?= e($day) ?>" class="form-input">
      </div>
      <div>
        <label for="date_from" class="form-label">Departure From</label>
        <input type="date" id="date_from" name="date_from" value="<?= e($date_from) ?>" class="form-input">
      </div>
      <div>
        <label for="date_to" class="form-label">Departure To</label>
        <input type="date" id="date_to" name="date_to" value="<?= e($date_to) ?>" class="form-input">
      </div>
      <div>
        <label for="status" class="form-label">Status</label>
        <select id="status" name="status" class="form-input bg-white">
          <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All (Confirmed / Completed / Cancelled)</option>
          <option value="confirmed" <?= $status === 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
          <option value="completed" <?= $status === 'completed' ? 'selected' : '' ?>>Completed</option>
          <option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
        </select>
      </div>
      <div class="flex flex-wrap items-center gap-2 lg:col-span-2">
        <button type="submit" class="btn-primary py-2.5 px-4 text-xs uppercase tracking-wider">Filter</button>
        <a href="/driver-logs.php?day=<?= date('Y-m-d') ?><?= $status !== 'all' ? '&status=' . urlencode($status) : '' ?>" class="btn-secondary py-2.5 px-3 text-xs font-semibold">Today</a>
        <?php if ($day !== '' || $date_from !== '' || $date_to !== '' || $status !== 'all'): ?>
          <a href="/driver-logs.php" class="btn-secondary py-2.5 px-3 text-xs">Reset</a>
        <?php endif; ?>
        <span class="ml-auto text-xs font-semibold text-[#4A5A54]"><?= (int)$result['total'] ?> record(s)</span>
      </div>
    </form>
  </div>

  <!-- Trip Logs Table -->
  <div class="card p-0 overflow-hidden">
    <?php if (empty($logs)): ?>
      <div class="p-12 text-center">
        <h3 class="text-lg font-bold text-[#0B2E25] font-['Sora'] mb-1">No Trip Records Found</h3>
        <p class="text-sm text-[#4A5A54]">No confirmed, completed, or cancelled passenger bookings match your filter.</p>
      </div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="bg-[#FAF6EE] border-b border-[#E5DFD1] text-xs uppercase font-bold text-[#4A5A54] tracking-wider font-['Sora']">
            <tr>
              <th class="px-5 py-3.5">Booking</th>
              <th class="px-5 py-3.5">Passenger</th>
              <th class="px-5 py-3.5">Pickup &rarr; Drop</th>
              <th class="px-5 py-3.5">Departure</th>
              <th class="px-5 py-3.5">Seats</th>
              <th class="px-5 py-3.5">Total Amount</th>
              <th class="px-5 py-3.5">Status</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[#E5DFD1]">
            <?php foreach ($logs as $row): ?>
              <tr class="hover:bg-[#FAF6EE]/60 transition-colors">
                <td class="px-5 py-4 text-xs font-mono text-[#7A8D86]">
                  #<?= (int)$row['booking_id'] ?>
                </td>
                <td class="px-5 py-4">
                  <div class="font-bold text-[#0B2E25]"><?= e($row['passenger_name']) ?></div>
                  <div class="text-xs text-[#4A5A54]">
                    📞 <?= !empty($row['passenger_phone']) ? e($row['passenger_phone']) : '<span class="text-[#7A8D86]">No phone provided</span>' ?>
                  </div>
                </td>
                <td class="px-5 py-4 font-semibold text-[#0B2E25]">
                  <?= e($row['origin']) ?> <span class="text-[#FF6B4A]">&rarr;</span> <?= e($row['destination']) ?>
                </td>
                <td class="px-5 py-4 text-xs text-[#4A5A54] tabular-nums">
                  <?= date('d-m-Y h:i A', strtotime($row['departure_at'])) ?>
                </td>
                <td class="px-5 py-4 font-bold text-[#0B2E25] tabular-nums">
                  <?= (int)$row['seats_requested'] ?>
                </td>
                <td class="px-5 py-4 font-bold text-[#0F3D2E] tabular-nums">
                  <?= format_currency($row['total_price']) ?>
                </td>
                <td class="px-5 py-4">
                  <?= render_badge($row['booking_status']) ?>
                  <?php if ($row['booking_status'] === 'completed'): ?>
                    <div class="mt-1 text-[11px]">
                      <?php if (!empty($row['passenger_confirmed_at'])): ?>
                        <span class="text-[#15803D] font-semibold">✓ Confirmed by passenger</span>
                      <?php else: ?>
                        <span class="text-[#7A8D86]">Awaiting passenger confirm</span>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                  <?php if (!empty($row['review_rating'])): ?>
                    <div class="mt-1 text-xs font-bold text-[#9A6700]">
                      ★ <?= (int)$row['review_rating'] ?>/5
                      <?php if (!empty($row['review_text'])): ?>
                        <span class="font-normal text-[#4A5A54] italic">"<?= e($row['review_text']) ?>"</span>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="px-5 pb-4">
        <?= render_pagination($result['page'], $result['pages'], [
            'day'       => $day,
            'date_from' => $date_from,
            'date_to'   => $date_to,
            'status'    => $status,
        ]) ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
