<?php
/**
 * my-rides.php — Manage driver's own published rides
 * Clears urgent_until on cancel/complete, logs ride_cancelled / booking_cancelled_by_driver / ride_completed,
 * and paginates results.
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

    $action  = $_POST['action'] ?? '';
    $ride_id = (int)($_POST['ride_id'] ?? 0);

    if ($ride_id > 0 && in_array($action, ['cancel', 'complete'], true)) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT id, origin, destination, status, available_seats, total_seats
                FROM rides
                WHERE id = :id AND driver_id = :did
                FOR UPDATE
            ");
            $stmt->execute([':id' => $ride_id, ':did' => $driver_id]);
            $ride = $stmt->fetch();

            if (!$ride) {
                $pdo->rollBack();
                flash_set('error', 'Ride listing not found or access denied.');
            } elseif ($ride['status'] !== 'published') {
                $pdo->rollBack();
                flash_set('error', 'Only published rides can be updated.');
            } elseif ($action === 'cancel') {
                // Clear urgent_until when cancelling the whole ride
                $u_stmt = $pdo->prepare("UPDATE rides SET status = 'cancelled', urgent_until = NULL WHERE id = :id");
                $u_stmt->execute([':id' => $ride_id]);

                // Fetch pending/confirmed bookings to log individual cancellations
                $b_list = $pdo->prepare("
                    SELECT b.id, b.seats_requested, u.name AS passenger_name
                    FROM bookings b
                    JOIN users u ON b.passenger_id = u.id
                    WHERE b.ride_id = :id AND b.status IN ('pending', 'confirmed')
                    FOR UPDATE
                ");
                $b_list->execute([':id' => $ride_id]);
                $affected_bookings = $b_list->fetchAll();

                $b_stmt = $pdo->prepare("
                    UPDATE bookings
                    SET status = 'cancelled'
                    WHERE ride_id = :id AND status IN ('pending', 'confirmed')
                ");
                $b_stmt->execute([':id' => $ride_id]);

                log_activity(
                    $pdo,
                    $driver_id,
                    'driver',
                    'ride_cancelled',
                    'ride',
                    $ride_id,
                    "Driver {$driver_name} cancelled ride #{$ride_id}: {$ride['origin']} -> {$ride['destination']}"
                );

                foreach ($affected_bookings as $ab) {
                    log_activity(
                        $pdo,
                        $driver_id,
                        'driver',
                        'booking_cancelled_by_driver',
                        'booking',
                        (int)$ab['id'],
                        "Driver {$driver_name} cancelled booking #{$ab['id']} for {$ab['passenger_name']}: {$ride['origin']} -> {$ride['destination']}"
                    );
                }

                $pdo->commit();
                flash_set('success', 'Ride listing #' . $ride_id . ' has been cancelled.');
            } elseif ($action === 'complete') {
                $u_stmt = $pdo->prepare("UPDATE rides SET status = 'completed', urgent_until = NULL WHERE id = :id");
                $u_stmt->execute([':id' => $ride_id]);

                // Fetch confirmed bookings to record passenger pickups in activity logs
                $b_list = $pdo->prepare("
                    SELECT b.id, b.seats_requested, b.total_price, u.name AS passenger_name
                    FROM bookings b
                    JOIN users u ON b.passenger_id = u.id
                    WHERE b.ride_id = :id AND b.status = 'confirmed'
                    FOR UPDATE
                ");
                $b_list->execute([':id' => $ride_id]);
                $confirmed_bookings = $b_list->fetchAll();

                $b_stmt = $pdo->prepare("
                    UPDATE bookings
                    SET status = 'completed'
                    WHERE ride_id = :id AND status = 'confirmed'
                ");
                $b_stmt->execute([':id' => $ride_id]);

                if (!empty($confirmed_bookings)) {
                    foreach ($confirmed_bookings as $cb) {
                        log_activity(
                            $pdo,
                            $driver_id,
                            'driver',
                            'ride_completed',
                            'ride',
                            $ride_id,
                            "Driver {$driver_name} completed ride with {$cb['passenger_name']}: {$ride['origin']} -> {$ride['destination']}, {$cb['seats_requested']} seats, Rs " . number_format((float)$cb['total_price'], 2)
                        );
                    }
                } else {
                    log_activity(
                        $pdo,
                        $driver_id,
                        'driver',
                        'ride_completed',
                        'ride',
                        $ride_id,
                        "Driver {$driver_name} completed ride #{$ride_id}: {$ride['origin']} -> {$ride['destination']} (no confirmed passengers)"
                    );
                }

                $pdo->commit();
                flash_set('success', 'Ride #' . $ride_id . ' marked as completed.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[MyRides] Action failed: ' . $e->getMessage());
            flash_set('error', 'Failed to update ride status. Please try again.');
        }
    }
    redirect('/my-rides.php');
}

$tab  = $_GET['tab'] ?? 'all';
$page = max(1, (int)($_GET['page'] ?? 1));
$allowed_tabs = ['all', 'published', 'completed', 'cancelled'];
if (!in_array($tab, $allowed_tabs, true)) {
    $tab = 'all';
}

$sql = "
    SELECT r.*,
           v.make_model AS vehicle_name,
           v.vehicle_category,
           v.registration_number,
           (SELECT COUNT(*) FROM bookings b WHERE b.ride_id = r.id AND b.status = 'pending') AS pending_requests_count,
           (SELECT COUNT(*) FROM bookings b WHERE b.ride_id = r.id AND b.status = 'confirmed') AS confirmed_passengers_count
    FROM rides r
    LEFT JOIN vehicles v ON r.vehicle_id = v.id
    WHERE r.driver_id = :did
";
$params = [':did' => $driver_id];

if ($tab !== 'all') {
    $sql .= " AND r.status = :status";
    $params[':status'] = $tab;
}
$sql .= " ORDER BY r.departure_at DESC, r.id DESC";

try {
    $result = paginate($sql, $params, $page, 10);
    $rides  = $result['items'];
} catch (Throwable $e) {
    error_log('[MyRides] Fetch error: ' . $e->getMessage());
    $result = ['items' => [], 'total' => 0, 'pages' => 1, 'page' => 1, 'per_page' => 10];
    $rides  = [];
    flash_set('error', 'Unable to load your rides right now.');
}

$page_title = 'My Rides';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-container">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
    <div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0B2E25] font-['Sora']">My Offered Rides</h1>
      <p class="text-[#4A5A54] text-sm mt-1">Review your published journeys, manage passenger bookings, or complete/cancel trips.</p>
    </div>
    <div class="flex items-center gap-2">
      <a href="/driver-logs.php" class="btn-secondary py-2.5 px-4 text-xs font-semibold">Trip Logs</a>
      <a href="/offer-ride.php" class="btn-primary py-2.5 px-5 text-xs uppercase tracking-wider">+ Offer a New Ride</a>
    </div>
  </div>

  <?php render_flash(); ?>

  <!-- Tabs Navigation -->
  <div class="flex items-center gap-2 border-b border-[#E5DFD1] mb-6 overflow-x-auto">
    <?php
    $tabLabels = [
        'all'       => 'All Rides',
        'published' => 'Active / Published',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];
    foreach ($tabLabels as $tKey => $tLabel):
    ?>
      <a href="/my-rides.php?tab=<?= $tKey ?>"
         class="px-4 py-2.5 text-sm font-semibold border-b-2 whitespace-nowrap <?= $tab === $tKey ? 'border-[#0F3D2E] text-[#0F3D2E]' : 'border-transparent text-[#7A8D86] hover:text-[#0B2E25]' ?>">
        <?= e($tLabel) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if (empty($rides)): ?>
    <div class="card p-12 text-center">
      <h3 class="text-lg font-bold text-[#0B2E25] font-['Sora'] mb-1">No rides found</h3>
      <p class="text-sm text-[#4A5A54] mb-6">You don't have any ride listings matching this category yet.</p>
      <a href="/offer-ride.php" class="btn-primary py-2.5 px-5 text-xs uppercase tracking-wider">Publish Your First Ride</a>
    </div>
  <?php else: ?>
    <div class="space-y-4">
      <?php foreach ($rides as $r): ?>
        <div class="card p-5 sm:p-6">
          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">

            <div class="space-y-2">
              <div class="flex items-center gap-3 flex-wrap">
                <span class="text-base sm:text-lg font-bold text-[#0B2E25] font-['Sora']"><?= e($r['origin']) ?></span>
                <span class="text-[#FF6B4A]">&rarr;</span>
                <span class="text-base sm:text-lg font-bold text-[#0B2E25] font-['Sora']"><?= e($r['destination']) ?></span>
                <?= render_badge($r['status']) ?>
                <?php if (($r['gender_preference'] ?? 'any') !== 'any'): ?>
                  <span class="px-2 py-0.5 rounded-full text-xs font-bold bg-[#FFF6DB] text-[#9A6700]">
                    <?= e(gender_preference_label($r['gender_preference'])) ?>
                  </span>
                <?php endif; ?>
              </div>

              <div class="flex flex-wrap items-center gap-x-6 gap-y-1 text-xs sm:text-sm text-[#4A5A54]">
                <span><?= date('D, M j, Y · g:i A', strtotime($r['departure_at'])) ?></span>
                <span><strong><?= (int)$r['available_seats'] ?></strong> of <?= (int)$r['total_seats'] ?> seats left</span>
                <?php if ($r['vehicle_name']): ?>
                  <span><?= e(vehicle_category_label($r['vehicle_category'] ?? 'four_wheeler')) ?> &mdash; <?= e($r['vehicle_name']) ?></span>
                <?php endif; ?>
              </div>

              <?php if ((int)$r['pending_requests_count'] > 0): ?>
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-[#FFF6DB] border border-[#FFE699] text-[#9A6700] text-xs font-semibold">
                  <span>🔔 <?= (int)$r['pending_requests_count'] ?> pending booking request(s) waiting</span>
                  <a href="/ride-requests.php?ride_id=<?= $r['id'] ?>" class="underline ml-1 text-[#0F3D2E]">Review now &rarr;</a>
                </div>
              <?php endif; ?>
            </div>

            <div class="flex items-center justify-between lg:justify-end gap-4 pt-3 lg:pt-0 border-t lg:border-t-0 border-[#E5DFD1]">
              <div class="text-left lg:text-right">
                <span class="text-xs text-[#7A8D86] block">Seat Price</span>
                <span class="text-lg font-extrabold text-[#0B2E25] font-['Sora']"><?= format_currency($r['price_per_seat']) ?></span>
              </div>

              <div class="flex items-center gap-2">
                <a href="/ride-details.php?id=<?= $r['id'] ?>" class="btn-secondary py-2 px-3.5 text-xs">Details</a>

                <?php if ($r['status'] === 'published'): ?>
                  <form action="/my-rides.php" method="POST" onsubmit="return confirm('Mark this ride as completed?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="ride_id" value="<?= $r['id'] ?>">
                    <input type="hidden" name="action" value="complete">
                    <button type="submit" class="px-3 py-2 rounded-xl bg-green-50 text-green-700 hover:bg-green-100 text-xs font-semibold transition border border-green-200">
                      Complete
                    </button>
                  </form>

                  <form action="/my-rides.php" method="POST" onsubmit="return confirm('Cancel this ride listing? Confirmed bookings will also be cancelled.');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="ride_id" value="<?= $r['id'] ?>">
                    <input type="hidden" name="action" value="cancel">
                    <button type="submit" class="px-3 py-2 rounded-xl bg-red-50 text-red-700 hover:bg-red-100 text-xs font-semibold transition border border-red-200">
                      Cancel
                    </button>
                  </form>
                <?php endif; ?>
              </div>
            </div>

          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <?= render_pagination($result['page'], $result['pages'], ['tab' => $tab]) ?>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
