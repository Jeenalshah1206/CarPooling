<?php
/**
 * ride-requests.php — Review & manage booking requests for driver's rides
 * Atomic seat reservation with FOR UPDATE row-locking, transaction-wrapped activity logs,
 * and pagination.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login('driver');

$pdo = db();
expire_past_rides($pdo);
$driver_id   = current_user_id();
$driver_name = $_SESSION['user_name'] ?? 'Driver';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();

    $booking_id = (int)($_POST['booking_id'] ?? 0);
    $action     = $_POST['action'] ?? '';

    if ($booking_id > 0 && in_array($action, ['accept', 'reject'], true)) {
        try {
            $pdo->beginTransaction();

            $b_stmt = $pdo->prepare("
                SELECT b.id, b.ride_id, b.seats_requested, b.total_price, b.status AS booking_status,
                       r.driver_id, r.available_seats, r.status AS ride_status, r.origin, r.destination,
                       u.name AS passenger_name
                FROM bookings b
                JOIN rides r ON b.ride_id = r.id
                JOIN users u ON b.passenger_id = u.id
                WHERE b.id = :bid AND r.driver_id = :did
                FOR UPDATE
            ");
            $b_stmt->execute([':bid' => $booking_id, ':did' => $driver_id]);
            $b = $b_stmt->fetch();

            if (!$b) {
                $pdo->rollBack();
                flash_set('error', 'Booking request not found or not owned by you.');
            } elseif ($b['booking_status'] !== 'pending') {
                $pdo->rollBack();
                flash_set('error', 'This request has already been processed (current status: ' . $b['booking_status'] . ').');
            } elseif ($b['ride_status'] !== 'published') {
                $pdo->rollBack();
                flash_set('error', 'Cannot process request because this ride is ' . $b['ride_status'] . '.');
            } elseif ($action === 'accept') {
                $seats_req = (int)$b['seats_requested'];
                $avail     = (int)$b['available_seats'];

                if ($avail < $seats_req) {
                    $pdo->rollBack();
                    flash_set('error', 'Cannot accept request: Not enough remaining seats available (' . $avail . ' available, ' . $seats_req . ' requested).');
                } else {
                    $upd_b = $pdo->prepare("UPDATE bookings SET status = 'confirmed' WHERE id = :bid");
                    $upd_b->execute([':bid' => $booking_id]);

                    $upd_r = $pdo->prepare("UPDATE rides SET available_seats = available_seats - :seats WHERE id = :rid");
                    $upd_r->execute([':seats' => $seats_req, ':rid' => $b['ride_id']]);

                    log_activity(
                        $pdo,
                        $driver_id,
                        'driver',
                        'booking_accepted',
                        'booking',
                        $booking_id,
                        "Driver {$driver_name} accepted {$b['passenger_name']}: {$b['origin']} -> {$b['destination']}, {$seats_req} seats, Rs " . number_format((float)$b['total_price'], 2)
                    );

                    $pdo->commit();
                    flash_set('success', 'Booking request #' . $booking_id . ' accepted! Seats reserved.');
                }
            } elseif ($action === 'reject') {
                $upd_b = $pdo->prepare("UPDATE bookings SET status = 'rejected' WHERE id = :bid");
                $upd_b->execute([':bid' => $booking_id]);

                log_activity(
                    $pdo,
                    $driver_id,
                    'driver',
                    'booking_rejected',
                    'booking',
                    $booking_id,
                    "Driver {$driver_name} rejected {$b['passenger_name']} on {$b['origin']} -> {$b['destination']}"
                );

                $pdo->commit();
                flash_set('success', 'Booking request #' . $booking_id . ' has been rejected.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[RideRequests] Action error: ' . $e->getMessage());
            flash_set('error', 'Database error while processing booking request.');
        }
    }
    redirect('/ride-requests.php' . (isset($_GET['ride_id']) ? '?ride_id=' . (int)$_GET['ride_id'] : ''));
}

// Filter parameters
$ride_filter      = (int)($_GET['ride_id'] ?? 0);
$status_filter    = $_GET['status'] ?? 'pending';
$page             = max(1, (int)($_GET['page'] ?? 1));
$allowed_statuses = ['all', 'pending', 'confirmed', 'rejected', 'cancelled'];
if (!in_array($status_filter, $allowed_statuses, true)) {
    $status_filter = 'pending';
}

$sql = "
    SELECT b.*,
           r.origin, r.destination, r.departure_at, r.available_seats, r.total_seats, r.status AS ride_status,
           u.name AS passenger_name, u.email AS passenger_email, u.phone AS passenger_phone
    FROM bookings b
    JOIN rides r ON b.ride_id = r.id
    JOIN users u ON b.passenger_id = u.id
    WHERE r.driver_id = :did
";
$params = [':did' => $driver_id];

if ($ride_filter > 0) {
    $sql .= " AND r.id = :rid";
    $params[':rid'] = $ride_filter;
}
if ($status_filter !== 'all') {
    $sql .= " AND b.status = :status";
    $params[':status'] = $status_filter;
}
$sql .= " ORDER BY b.created_at DESC, b.id DESC";

try {
    $result   = paginate($sql, $params, $page, 10);
    $requests = $result['items'];

    $rides_list_stmt = $pdo->prepare("SELECT id, origin, destination, departure_at FROM rides WHERE driver_id = :did ORDER BY departure_at DESC LIMIT 20");
    $rides_list_stmt->execute([':did' => $driver_id]);
    $driver_rides_list = $rides_list_stmt->fetchAll();
} catch (Throwable $e) {
    error_log('[RideRequests] Fetch error: ' . $e->getMessage());
    $result = ['items' => [], 'total' => 0, 'pages' => 1, 'page' => 1, 'per_page' => 10];
    $requests = [];
    $driver_rides_list = [];
    flash_set('error', 'Unable to load booking requests right now.');
}

$page_title = 'Ride Requests';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-container">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
    <div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0B2E25] font-['Sora']">Passenger Ride Requests</h1>
      <p class="text-[#4A5A54] text-sm mt-1">Review passenger booking requests, approve travelers, or decline requests.</p>
    </div>
    <div class="flex items-center gap-2">
      <a href="/driver-logs.php" class="btn-secondary py-2 px-4 text-xs font-semibold">Trip Logs</a>
      <a href="/my-rides.php" class="btn-secondary py-2 px-4 text-xs font-semibold">&larr; My Rides</a>
    </div>
  </div>

  <?php render_flash(); ?>

  <!-- Filters Row -->
  <div class="card p-4 sm:p-5 mb-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
    <div class="flex items-center gap-1 overflow-x-auto">
      <?php
      $tabs = ['pending' => 'Pending', 'confirmed' => 'Confirmed', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled', 'all' => 'All'];
      foreach ($tabs as $sKey => $sLabel):
      ?>
        <a href="/ride-requests.php?status=<?= $sKey ?><?= $ride_filter ? '&ride_id=' . $ride_filter : '' ?>"
           class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition <?= $status_filter === $sKey ? 'bg-[#0F3D2E] text-white' : 'text-[#4A5A54] hover:bg-[#FAF6EE]' ?>">
          <?= e($sLabel) ?>
        </a>
      <?php endforeach; ?>
    </div>

    <div class="flex items-center gap-2">
      <span class="text-xs font-semibold text-[#7A8D86] uppercase">Ride:</span>
      <select onchange="window.location.href = '/ride-requests.php?status=<?= e($status_filter) ?>&ride_id=' + this.value"
              class="form-input py-1.5 text-xs max-w-xs bg-white">
        <option value="0">All My Rides</option>
        <?php foreach ($driver_rides_list as $dr): ?>
          <option value="<?= $dr['id'] ?>" <?= $ride_filter === (int)$dr['id'] ? 'selected' : '' ?>>
            #<?= $dr['id'] ?>: <?= e($dr['origin']) ?> &rarr; <?= e($dr['destination']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>

  <?php if (empty($requests)): ?>
    <div class="card p-12 text-center">
      <h3 class="text-lg font-bold text-[#0B2E25] font-['Sora'] mb-1">No requests found</h3>
      <p class="text-sm text-[#4A5A54]">There are no passenger requests matching this filter.</p>
    </div>
  <?php else: ?>
    <div class="space-y-4">
      <?php foreach ($requests as $req): ?>
        <div class="card p-5 sm:p-6">
          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">

            <div class="space-y-3 flex-1">
              <div class="flex items-center gap-3 flex-wrap">
                <span class="font-bold text-base text-[#0B2E25] font-['Sora']"><?= e($req['passenger_name']) ?></span>
                <span class="text-xs text-[#7A8D86]">requested</span>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-[#FFF6DB] text-[#9A6700] border border-[#FFE699]">
                  <?= (int)$req['seats_requested'] ?> <?= (int)$req['seats_requested'] === 1 ? 'seat' : 'seats' ?>
                </span>
                <?= render_badge($req['status']) ?>
              </div>

              <div class="flex flex-wrap items-center gap-x-6 gap-y-1 text-xs sm:text-sm text-[#4A5A54]">
                <span class="font-semibold text-[#0B2E25]"><?= e($req['origin']) ?> &rarr; <?= e($req['destination']) ?></span>
                <span><?= date('D, M j, Y · g:i A', strtotime($req['departure_at'])) ?></span>
                <span>Remaining capacity: <strong><?= (int)$req['available_seats'] ?></strong> seats</span>
              </div>

              <?php if (!empty($req['message'])): ?>
                <div class="text-xs text-[#4A5A54] bg-[#FAF6EE] p-3 rounded-xl border border-[#E5DFD1]">
                  <span class="font-bold text-[#0B2E25]">Passenger note:</span>
                  <p class="mt-0.5 italic">"<?= e($req['message']) ?>"</p>
                </div>
              <?php endif; ?>

              <div class="flex items-center gap-4 flex-wrap text-xs font-semibold text-[#0F3D2E] bg-[#FAF6EE] p-2.5 rounded-xl border border-[#E5DFD1]">
                <span>📞 Phone: <?= e($req['passenger_phone'] ?: 'No phone provided') ?></span>
                <span>✉️ Email: <?= e($req['passenger_email']) ?></span>
              </div>

              <?php if ($req['status'] === 'pending'): ?>
                <div class="text-xs text-[#7A8D86] bg-[#FAF6EE] px-3 py-2 rounded-xl border border-[#E5DFD1]">
                  📍 Pickup location will be shared after you accept
                </div>
              <?php elseif ($req['status'] === 'confirmed' && $req['ride_status'] === 'published'): ?>
                <?php $navUrl = pickup_directions_url($req['pickup_lat'] ?? null, $req['pickup_lng'] ?? null, $req['pickup_maps_url'] ?? null); ?>
                <div class="p-3.5 rounded-xl bg-[#E8F5E9] border border-[#C8E6C9] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                  <div class="space-y-1 text-xs text-[#1B5E20]">
                    <div class="font-bold">📍 Exact Pickup Location</div>
                    <?php if (!empty($req['pickup_address'])): ?>
                      <div>Landmark: <strong><?= e($req['pickup_address']) ?></strong></div>
                    <?php endif; ?>
                    <?php if ($navUrl === null): ?>
                      <div class="text-[#4A5A54] font-medium">Pickup location not shared</div>
                    <?php endif; ?>
                  </div>
                  <?php if ($navUrl !== null): ?>
                    <a href="<?= e($navUrl) ?>" target="_blank" rel="noopener"
                       class="btn-primary py-2.5 px-5 text-xs uppercase tracking-wider shrink-0 inline-flex items-center gap-2">
                      🧭 Navigate to Pickup &rarr;
                    </a>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </div>

            <div class="flex items-center justify-between lg:justify-end gap-6 pt-3 lg:pt-0 border-t lg:border-t-0 border-[#E5DFD1] shrink-0">
              <div class="text-left lg:text-right">
                <span class="text-xs text-[#7A8D86] block">Total Fare</span>
                <span class="text-xl font-extrabold text-[#0B2E25] font-['Sora']"><?= format_currency($req['total_price']) ?></span>
                <span class="text-xs text-[#7A8D86] block"><?= format_currency($req['price_per_seat_snapshot']) ?>/seat</span>
              </div>

              <?php if ($req['status'] === 'pending'): ?>
                <div class="flex items-center gap-2">
                  <form action="/ride-requests.php<?= $ride_filter ? '?ride_id=' . $ride_filter : '' ?>" method="POST" onsubmit="return confirm('Accept this passenger and reserve <?= (int)$req['seats_requested'] ?> seat(s)?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="booking_id" value="<?= $req['id'] ?>">
                    <input type="hidden" name="action" value="accept">
                    <button type="submit" class="btn-pine py-2 px-4 text-xs">
                      Accept &amp; Reserve
                    </button>
                  </form>

                  <form action="/ride-requests.php<?= $ride_filter ? '?ride_id=' . $ride_filter : '' ?>" method="POST" onsubmit="return confirm('Reject this booking request?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="booking_id" value="<?= $req['id'] ?>">
                    <input type="hidden" name="action" value="reject">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-red-50 hover:bg-red-100 text-red-700 text-xs font-bold transition border border-red-200">
                      Reject
                    </button>
                  </form>
                </div>
              <?php endif; ?>
            </div>

          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <?= render_pagination($result['page'], $result['pages'], [
        'status'  => $status_filter,
        'ride_id' => $ride_filter ?: null,
    ]) ?>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
