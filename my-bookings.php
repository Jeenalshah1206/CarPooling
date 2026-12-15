<?php
/**
 * my-bookings.php — Manage passenger's ride bookings
 * Handles atomic cancellation, urgent re-listing within URGENT_WINDOW_MINUTES,
 * activity logging, and pagination.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login('passenger');

$pdo = db();
expire_past_rides($pdo);
$passenger_id   = current_user_id();
$passenger_name = $_SESSION['user_name'] ?? 'Passenger';

// Handle passenger actions: cancel, confirm_completion, submit_review
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();

    $booking_id = (int)($_POST['booking_id'] ?? 0);
    $action     = $_POST['action'] ?? '';

    if ($booking_id > 0 && $action === 'confirm_completion') {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT b.id, b.ride_id, b.status, b.passenger_confirmed_at,
                       r.origin, r.destination
                FROM bookings b
                JOIN rides r ON b.ride_id = r.id
                WHERE b.id = :bid AND b.passenger_id = :pid
                FOR UPDATE
            ");
            $stmt->execute([':bid' => $booking_id, ':pid' => $passenger_id]);
            $b = $stmt->fetch();

            if (!$b) {
                $pdo->rollBack();
                flash_set('error', 'Booking not found or access denied.');
            } elseif ($b['status'] !== 'completed') {
                $pdo->rollBack();
                flash_set('error', 'You can only confirm completion once the ride is marked completed.');
            } elseif (!empty($b['passenger_confirmed_at'])) {
                $pdo->rollBack();
                flash_set('info', 'You have already confirmed this completed ride.');
            } else {
                $upd = $pdo->prepare("UPDATE bookings SET passenger_confirmed_at = NOW() WHERE id = :bid");
                $upd->execute([':bid' => $booking_id]);

                log_activity(
                    $pdo,
                    $passenger_id,
                    'passenger',
                    'passenger_confirmed_ride',
                    'booking',
                    $booking_id,
                    "Passenger {$passenger_name} confirmed completion of ride #{$b['ride_id']} ({$b['origin']} -> {$b['destination']})"
                );

                $pdo->commit();
                flash_set('success', 'Ride completion confirmed! You can now rate and review your driver.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[MyBookings] Confirm completion error: ' . $e->getMessage());
            flash_set('error', 'Unable to confirm ride completion right now.');
        }
        redirect('/my-bookings.php?tab=completed');
    }

    if ($booking_id > 0 && $action === 'submit_review') {
        $rating      = (int)($_POST['rating'] ?? 0);
        $review_text = trim($_POST['review_text'] ?? '');

        if ($rating < 1 || $rating > 5) {
            flash_set('error', 'Please select a valid rating between 1 and 5 stars.');
            redirect('/my-bookings.php?tab=completed');
        }
        if (mb_strlen($review_text) > 1000) {
            flash_set('error', 'Review text must not exceed 1000 characters.');
            redirect('/my-bookings.php?tab=completed');
        }

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT b.id, b.ride_id, b.status, b.passenger_confirmed_at,
                       r.driver_id, r.origin, r.destination,
                       u.name AS driver_name
                FROM bookings b
                JOIN rides r ON b.ride_id = r.id
                JOIN users u ON r.driver_id = u.id
                WHERE b.id = :bid AND b.passenger_id = :pid
                FOR UPDATE
            ");
            $stmt->execute([':bid' => $booking_id, ':pid' => $passenger_id]);
            $b = $stmt->fetch();

            if (!$b) {
                $pdo->rollBack();
                flash_set('error', 'Booking not found or access denied.');
            } elseif ($b['status'] !== 'completed') {
                $pdo->rollBack();
                flash_set('error', 'Only completed rides can be rated.');
            } elseif (empty($b['passenger_confirmed_at'])) {
                $pdo->rollBack();
                flash_set('error', 'Please confirm ride completion before submitting a rating and review.');
            } else {
                $dup = $pdo->prepare("SELECT id FROM driver_reviews WHERE booking_id = :bid LIMIT 1 FOR UPDATE");
                $dup->execute([':bid' => $booking_id]);
                if ($dup->fetch()) {
                    $pdo->rollBack();
                    flash_set('info', 'You have already submitted a review for this booking.');
                } else {
                    $ins = $pdo->prepare("
                        INSERT INTO driver_reviews (booking_id, ride_id, driver_id, passenger_id, rating, review_text, created_at)
                        VALUES (:bid, :rid, :did, :pid, :rat, :rev, NOW())
                    ");
                    $ins->execute([
                        ':bid' => $booking_id,
                        ':rid' => (int)$b['ride_id'],
                        ':did' => (int)$b['driver_id'],
                        ':pid' => $passenger_id,
                        ':rat' => $rating,
                        ':rev' => $review_text !== '' ? $review_text : null,
                    ]);

                    log_activity(
                        $pdo,
                        $passenger_id,
                        'passenger',
                        'driver_reviewed',
                        'booking',
                        $booking_id,
                        "Passenger {$passenger_name} rated driver {$b['driver_name']} {$rating}/5 on {$b['origin']} -> {$b['destination']}"
                    );

                    $pdo->commit();
                    flash_set('success', "Thank you! Your {$rating}-star review for {$b['driver_name']} has been saved.");
                }
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[MyBookings] Review submit error: ' . $e->getMessage());
            flash_set('error', 'Unable to save your review right now.');
        }
        redirect('/my-bookings.php?tab=completed');
    }

    if ($booking_id > 0 && $action === 'update_pickup') {
        $pickupCheck = validate_pickup_location(
            (string)($_POST['pickup_lat'] ?? ''),
            (string)($_POST['pickup_lng'] ?? ''),
            (string)($_POST['pickup_maps_url'] ?? ''),
            (string)($_POST['pickup_address'] ?? '')
        );
        if (!$pickupCheck['ok']) {
            flash_set('error', $pickupCheck['error']);
            redirect('/my-bookings.php');
        }

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT b.id, b.ride_id, b.status, r.origin, r.destination, r.departure_at, r.status AS ride_status
                FROM bookings b
                JOIN rides r ON b.ride_id = r.id
                WHERE b.id = :bid AND b.passenger_id = :pid
                FOR UPDATE
            ");
            $stmt->execute([':bid' => $booking_id, ':pid' => $passenger_id]);
            $b = $stmt->fetch();

            if (!$b) {
                $pdo->rollBack();
                flash_set('error', 'Booking not found.');
            } elseif (!in_array($b['status'], ['pending', 'confirmed'], true)) {
                $pdo->rollBack();
                flash_set('error', 'Pickup location can only be updated for pending or confirmed bookings.');
            } elseif ($b['ride_status'] !== 'published' || strtotime($b['departure_at']) <= time()) {
                $pdo->rollBack();
                flash_set('error', 'Cannot update pickup location after the ride has departed or closed.');
            } else {
                $upd = $pdo->prepare("
                    UPDATE bookings
                    SET pickup_lat = :plat,
                        pickup_lng = :plng,
                        pickup_maps_url = :purl,
                        pickup_address = :paddr
                    WHERE id = :bid AND passenger_id = :pid
                ");
                $upd->execute([
                    ':plat'  => $pickupCheck['lat'],
                    ':plng'  => $pickupCheck['lng'],
                    ':purl'  => $pickupCheck['maps_url'],
                    ':paddr' => $pickupCheck['address'],
                    ':bid'   => $booking_id,
                    ':pid'   => $passenger_id,
                ]);

                log_activity(
                    $pdo,
                    $passenger_id,
                    'passenger',
                    'pickup_location_updated',
                    'booking',
                    $booking_id,
                    "Passenger {$passenger_name} updated pickup location for booking #{$booking_id} ({$b['origin']} -> {$b['destination']})"
                );

                $pdo->commit();
                flash_set('success', 'Pickup location updated for booking #' . $booking_id . '.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[MyBookings] Pickup update error: ' . $e->getMessage());
            flash_set('error', 'Unable to update pickup location right now.');
        }
        redirect('/my-bookings.php');
    }

    if ($booking_id > 0 && $action === 'cancel') {
        try {
            $pdo->beginTransaction();

            // Lock both booking and parent ride row
            $stmt = $pdo->prepare("
                SELECT b.id, b.ride_id, b.passenger_id, b.seats_requested, b.status,
                       r.origin, r.destination, r.departure_at, r.status AS ride_status, r.available_seats
                FROM bookings b
                JOIN rides r ON b.ride_id = r.id
                WHERE b.id = :bid AND b.passenger_id = :pid
                FOR UPDATE
            ");
            $stmt->execute([':bid' => $booking_id, ':pid' => $passenger_id]);
            $b = $stmt->fetch();

            if (!$b) {
                $pdo->rollBack();
                flash_set('error', 'Booking request not found or access denied.');
            } elseif (!in_array($b['status'], ['pending', 'confirmed'], true)) {
                $pdo->rollBack();
                flash_set('error', 'This booking can no longer be cancelled (current status: ' . $b['status'] . ').');
            } elseif ($b['ride_status'] !== 'published' || strtotime($b['departure_at']) <= time()) {
                // Edge case: cancelling after departure or on cancelled/completed ride does nothing
                $pdo->rollBack();
                flash_set('error', 'Cannot cancel after departure or on a closed ride.');
            } else {
                $was_confirmed = ($b['status'] === 'confirmed');
                $seats         = (int)$b['seats_requested'];
                $ride_id       = (int)$b['ride_id'];

                $upd = $pdo->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = :bid");
                $upd->execute([':bid' => $booking_id]);

                log_activity(
                    $pdo,
                    $passenger_id,
                    'passenger',
                    'booking_cancelled_by_passenger',
                    'booking',
                    $booking_id,
                    "Passenger {$passenger_name} cancelled booking #{$booking_id} on {$b['origin']} -> {$b['destination']}"
                );

                $marked_urgent = false;

                if ($was_confirmed) {
                    $new_avail = (int)$b['available_seats'] + $seats;
                    $dep_ts    = strtotime($b['departure_at']);
                    $now_ts    = time();
                    $within_urgent = ($dep_ts > $now_ts) && (($dep_ts - $now_ts) <= (URGENT_WINDOW_MINUTES * 60));

                    if ($within_urgent && $new_avail > 0) {
                        $r_upd = $pdo->prepare("
                            UPDATE rides
                            SET available_seats = available_seats + :seats,
                                urgent_until = departure_at
                            WHERE id = :rid
                        ");
                        $r_upd->execute([':seats' => $seats, ':rid' => $ride_id]);
                        $marked_urgent = true;

                        log_activity(
                            $pdo,
                            $passenger_id,
                            'system',
                            'urgent_relisted',
                            'ride',
                            $ride_id,
                            "Ride #{$ride_id} urgently re-listed ({$b['origin']} -> {$b['destination']}) after last-minute cancellation"
                        );
                    } else {
                        $r_upd = $pdo->prepare("
                            UPDATE rides
                            SET available_seats = available_seats + :seats
                            WHERE id = :rid
                        ");
                        $r_upd->execute([':seats' => $seats, ':rid' => $ride_id]);
                    }
                }

                $pdo->commit();
                $msg = 'Booking #' . $booking_id . ' has been cancelled.';
                if ($marked_urgent) {
                    $msg .= ' Freed seats are now urgently listed for other commuters.';
                }
                flash_set('success', $msg);
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[MyBookings] Cancel error: ' . $e->getMessage());
            flash_set('error', 'Database error while cancelling booking.');
        }
    }
    redirect('/my-bookings.php');
}

// Fetch passenger bookings with pagination
$tab  = $_GET['tab'] ?? 'all';
$page = max(1, (int)($_GET['page'] ?? 1));
$allowed_tabs = ['all', 'pending', 'confirmed', 'completed', 'cancelled'];
if (!in_array($tab, $allowed_tabs, true)) {
    $tab = 'all';
}

$sql = "
    SELECT b.*,
           r.origin, r.destination, r.departure_at, r.status AS ride_status,
           u.name AS driver_name, u.phone AS driver_phone,
           v.make_model AS vehicle_name, v.vehicle_category,
           dr.rating AS review_rating, dr.review_text, dr.created_at AS reviewed_at
    FROM bookings b
    JOIN rides r ON b.ride_id = r.id
    JOIN users u ON r.driver_id = u.id
    LEFT JOIN vehicles v ON r.vehicle_id = v.id
    LEFT JOIN driver_reviews dr ON dr.booking_id = b.id
    WHERE b.passenger_id = :pid
";

$params = [':pid' => $passenger_id];
if ($tab !== 'all') {
    $sql .= " AND b.status = :status";
    $params[':status'] = $tab;
}
$sql .= " ORDER BY b.created_at DESC, b.id DESC";

try {
    $result   = paginate($sql, $params, $page, 10);
    $bookings = $result['items'];
} catch (Throwable $e) {
    error_log('[MyBookings] Fetch error: ' . $e->getMessage());
    $result   = ['items' => [], 'total' => 0, 'pages' => 1, 'page' => 1, 'per_page' => 10];
    $bookings = [];
    flash_set('error', 'Unable to load bookings right now.');
}

$page_title = 'My Bookings';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-container">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
    <div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0B2E25] font-['Sora']">My Bookings</h1>
      <p class="text-[#4A5A54] text-sm mt-1">Review your travel requests, confirmed seats, and past journeys.</p>
    </div>
    <a href="/find-rides.php" class="btn-primary py-2.5 px-5 text-xs uppercase tracking-wider">
      Find a Ride
    </a>
  </div>

  <?php render_flash(); ?>

  <!-- Tabs Navigation -->
  <div class="flex items-center gap-2 border-b border-[#E5DFD1] mb-6 overflow-x-auto">
    <?php
    $tabLabels = [
        'all'       => 'All Requests',
        'pending'   => 'Pending Approval',
        'confirmed' => 'Confirmed',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled / Rejected',
    ];
    foreach ($tabLabels as $tKey => $tLabel):
    ?>
      <a href="/my-bookings.php?tab=<?= $tKey ?>"
         class="px-4 py-2.5 text-sm font-semibold border-b-2 whitespace-nowrap <?= $tab === $tKey ? 'border-[#0F3D2E] text-[#0F3D2E]' : 'border-transparent text-[#7A8D86] hover:text-[#0B2E25]' ?>">
        <?= e($tLabel) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if (empty($bookings)): ?>
    <div class="card p-12 text-center">
      <h3 class="text-lg font-bold text-[#0B2E25] font-['Sora'] mb-1">No bookings found</h3>
      <p class="text-sm text-[#4A5A54] mb-6">You haven't requested any seats in this category yet.</p>
      <a href="/find-rides.php" class="btn-primary py-2.5 px-5 text-xs uppercase tracking-wider">Explore Available Rides</a>
    </div>
  <?php else: ?>
    <div class="space-y-4">
      <?php foreach ($bookings as $b): ?>
        <div class="card p-5 sm:p-6">
          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">

            <div class="space-y-2">
              <div class="flex items-center gap-3 flex-wrap">
                <span class="text-base sm:text-lg font-bold text-[#0B2E25] font-['Sora']"><?= e($b['origin']) ?></span>
                <span class="text-[#FF6B4A]">&rarr;</span>
                <span class="text-base sm:text-lg font-bold text-[#0B2E25] font-['Sora']"><?= e($b['destination']) ?></span>
                <?= render_badge($b['status']) ?>
              </div>

              <div class="flex flex-wrap items-center gap-x-6 gap-y-1 text-xs sm:text-sm text-[#4A5A54]">
                <span class="font-medium text-[#0B2E25]"><?= date('D, M j, Y · g:i A', strtotime($b['departure_at'])) ?></span>
                <span>Driver: <strong><?= e($b['driver_name']) ?></strong></span>
                <span class="px-2 py-0.5 rounded bg-[#FAF6EE] border border-[#E5DFD1] font-semibold text-[#0B2E25] text-xs">
                  <?= (int)$b['seats_requested'] ?> <?= (int)$b['seats_requested'] === 1 ? 'seat' : 'seats' ?>
                </span>
              </div>

              <?php if (!empty($b['message'])): ?>
                <p class="text-xs text-[#4A5A54] italic bg-[#FAF6EE] px-3 py-1.5 rounded-lg border border-[#E5DFD1] inline-block">
                  Your note: "<?= e($b['message']) ?>"
                </p>
              <?php endif; ?>

              <?php if (in_array($b['status'], ['pending', 'confirmed', 'completed'], true) && $b['driver_phone']): ?>
                <p class="text-xs font-semibold text-[#15803D]">
                  📞 Driver Contact: <?= e($b['driver_phone']) ?>
                </p>
              <?php endif; ?>

              <?php
              $viewPickupUrl = pickup_view_url($b['pickup_lat'] ?? null, $b['pickup_lng'] ?? null, $b['pickup_maps_url'] ?? null);
              $canEditPickup = in_array($b['status'], ['pending', 'confirmed'], true)
                  && $b['ride_status'] === 'published'
                  && strtotime($b['departure_at']) > time();
              ?>
              <?php if ($viewPickupUrl || !empty($b['pickup_address']) || $canEditPickup): ?>
                <div class="mt-2 p-3 rounded-xl bg-[#FAF6EE] border border-[#E5DFD1] text-xs space-y-1.5">
                  <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-bold text-[#0F3D2E]">
                      📍 Pickup Location:
                      <?php if ($b['pickup_lat'] !== null && $b['pickup_lng'] !== null): ?>
                        <span class="font-mono font-semibold"><?= e((string)$b['pickup_lat']) ?>, <?= e((string)$b['pickup_lng']) ?></span>
                      <?php elseif (!empty($b['pickup_maps_url'])): ?>
                        <span class="font-semibold">Google Maps Link Shared</span>
                      <?php else: ?>
                        <span class="text-[#7A8D86] font-normal">Not shared</span>
                      <?php endif; ?>
                    </span>
                    <div class="flex items-center gap-3">
                      <?php if ($viewPickupUrl): ?>
                        <a href="<?= e($viewPickupUrl) ?>" target="_blank" rel="noopener" class="font-bold text-[#0F3D2E] underline">
                          View on Maps &rarr;
                        </a>
                      <?php endif; ?>
                      <?php if ($canEditPickup): ?>
                        <button type="button" onclick="toggleEditPickup(<?= (int)$b['id'] ?>)" class="font-bold text-[#FF6B4A] underline">
                          Update Pickup
                        </button>
                      <?php endif; ?>
                    </div>
                  </div>
                  <?php if (!empty($b['pickup_address'])): ?>
                    <div class="text-[#4A5A54]">Landmark: <strong class="text-[#0B2E25]"><?= e($b['pickup_address']) ?></strong></div>
                  <?php endif; ?>

                  <?php if ($canEditPickup): ?>
                    <form id="editPickupForm-<?= (int)$b['id'] ?>" action="/my-bookings.php" method="POST" class="hidden pt-2 mt-2 border-t border-[#E5DFD1] space-y-2.5">
                      <?= csrf_field() ?>
                      <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                      <input type="hidden" name="action" value="update_pickup">
                      <input type="hidden" id="edit_lat_<?= (int)$b['id'] ?>" name="pickup_lat" value="<?= e((string)($b['pickup_lat'] ?? '')) ?>">
                      <input type="hidden" id="edit_lng_<?= (int)$b['id'] ?>" name="pickup_lng" value="<?= e((string)($b['pickup_lng'] ?? '')) ?>">

                      <div class="flex flex-wrap items-center gap-2">
                        <button type="button" id="editGeoBtn-<?= (int)$b['id'] ?>" onclick="captureEditPickup(<?= (int)$b['id'] ?>)" class="btn-pine py-1.5 px-3 text-xs font-bold">
                          📍 Use my current location
                        </button>
                        <span id="editGeoStatus-<?= (int)$b['id'] ?>" class="text-[11px] font-semibold text-[#15803D]"></span>
                      </div>

                      <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <input type="url" name="pickup_maps_url" value="<?= e((string)($b['pickup_maps_url'] ?? '')) ?>"
                               placeholder="Or paste Google Maps link (https://...)"
                               class="form-input text-xs bg-white py-1.5">
                        <input type="text" name="pickup_address" value="<?= e((string)($b['pickup_address'] ?? '')) ?>" maxlength="255"
                               placeholder="Landmark note (optional)"
                               class="form-input text-xs bg-white py-1.5">
                      </div>

                      <div class="flex items-center gap-2">
                        <button type="submit" class="btn-primary py-1.5 px-4 text-xs">Save Pickup Location</button>
                        <button type="button" onclick="toggleEditPickup(<?= (int)$b['id'] ?>)" class="text-xs text-[#7A8D86] underline">Cancel</button>
                      </div>
                    </form>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </div>

            <div class="flex items-center justify-between lg:justify-end gap-4 pt-3 lg:pt-0 border-t lg:border-t-0 border-[#E5DFD1]">
              <div class="text-left lg:text-right">
                <span class="text-xs text-[#7A8D86] block">Total Due (Cash/UPI)</span>
                <span class="text-lg font-extrabold text-[#0B2E25] font-['Sora']"><?= format_currency($b['total_price']) ?></span>
                <span class="text-xs text-[#7A8D86] block"><?= format_currency($b['price_per_seat_snapshot']) ?>/seat</span>
              </div>

              <div class="flex items-center gap-2">
                <a href="/ride-details.php?id=<?= $b['ride_id'] ?>" class="btn-secondary py-2 px-3.5 text-xs">Ride Details</a>

                <?php if (in_array($b['status'], ['pending', 'confirmed'], true) && $b['ride_status'] === 'published' && strtotime($b['departure_at']) > time()): ?>
                  <form action="/my-bookings.php" method="POST" onsubmit="return confirm('Are you sure you want to cancel this booking request?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                    <input type="hidden" name="action" value="cancel">
                    <button type="submit" class="px-3 py-2 rounded-xl bg-red-50 text-red-700 hover:bg-red-100 text-xs font-semibold transition border border-red-200">
                      Cancel
                    </button>
                  </form>
                <?php endif; ?>
              </div>
            </div>

          </div>

          <?php if ($b['status'] === 'completed'): ?>
            <div class="mt-4 pt-4 border-t border-[#E5DFD1]">
              <?php if (empty($b['passenger_confirmed_at'])): ?>
                <div class="p-4 rounded-xl bg-[#FFF6DB] border border-[#FFE699] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                  <div>
                    <p class="text-xs font-bold text-[#9A6700] uppercase tracking-wider font-['Sora']">Action Required</p>
                    <p class="text-sm font-semibold text-[#0B2E25] mt-0.5">
                      Did you complete this ride with <?= e($b['driver_name']) ?>? Confirm to unlock rating &amp; review.
                    </p>
                  </div>
                  <form action="/my-bookings.php" method="POST" class="shrink-0">
                    <?= csrf_field() ?>
                    <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                    <input type="hidden" name="action" value="confirm_completion">
                    <button type="submit" class="btn-pine py-2 px-4 text-xs uppercase tracking-wider">
                      ✓ Confirm Ride Completed
                    </button>
                  </form>
                </div>

              <?php elseif (empty($b['review_rating'])): ?>
                <div class="p-4 rounded-xl bg-[#FAF6EE] border border-[#E5DFD1] space-y-3">
                  <div class="flex items-center justify-between flex-wrap gap-2">
                    <span class="badge badge-confirmed">✓ Ride Completion Confirmed</span>
                    <span class="text-xs text-[#4A5A54]">Confirmed on <?= e(fmt_log_datetime($b['passenger_confirmed_at'])) ?></span>
                  </div>

                  <form action="/my-bookings.php" method="POST" class="space-y-3">
                    <?= csrf_field() ?>
                    <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                    <input type="hidden" name="action" value="submit_review">

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                      <div>
                        <label for="rating_<?= $b['id'] ?>" class="form-label">Rate Driver (1–5 Stars) *</label>
                        <select id="rating_<?= $b['id'] ?>" name="rating" required class="form-input bg-white font-bold">
                          <option value="5">★★★★★ 5 — Excellent</option>
                          <option value="4">★★★★☆ 4 — Good</option>
                          <option value="3">★★★☆☆ 3 — Average</option>
                          <option value="2">★★☆☆☆ 2 — Poor</option>
                          <option value="1">★☆☆☆☆ 1 — Very Poor</option>
                        </select>
                      </div>
                      <div class="sm:col-span-2">
                        <label for="review_<?= $b['id'] ?>" class="form-label">Write a Review (Optional)</label>
                        <input type="text" id="review_<?= $b['id'] ?>" name="review_text" maxlength="1000"
                               placeholder="Share how your ride with <?= e($b['driver_name']) ?> went..."
                               class="form-input">
                      </div>
                    </div>

                    <div class="text-right">
                      <button type="submit" class="btn-primary py-2 px-5 text-xs uppercase tracking-wider">
                        Submit Rating &amp; Review
                      </button>
                    </div>
                  </form>
                </div>

              <?php else: ?>
                <div class="p-4 rounded-xl bg-[#E8F5E9] border border-[#C8E6C9] space-y-1.5">
                  <div class="flex items-center justify-between flex-wrap gap-2">
                    <div class="flex items-center gap-2">
                      <span class="badge badge-confirmed">✓ Ride Confirmed</span>
                      <span class="text-sm font-extrabold text-[#9A6700]" aria-label="Rating <?= (int)$b['review_rating'] ?> out of 5">
                        <?= str_repeat('★', (int)$b['review_rating']) . str_repeat('☆', 5 - (int)$b['review_rating']) ?>
                        (<?= (int)$b['review_rating'] ?>/5)
                      </span>
                    </div>
                    <span class="text-xs text-[#4A5A54]">Reviewed on <?= e(fmt_log_datetime($b['reviewed_at'])) ?></span>
                  </div>
                  <?php if (!empty($b['review_text'])): ?>
                    <p class="text-xs text-[#1A2421] italic">"<?= e($b['review_text']) ?>"</p>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>

    <?= render_pagination($result['page'], $result['pages'], ['tab' => $tab]) ?>
  <?php endif; ?>
</div>

<script>
function toggleEditPickup(id) {
  const form = document.getElementById('editPickupForm-' + id);
  if (form) form.classList.toggle('hidden');
}

function captureEditPickup(id) {
  const btn = document.getElementById('editGeoBtn-' + id);
  const statusEl = document.getElementById('editGeoStatus-' + id);
  if (!navigator.geolocation) {
    statusEl.textContent = 'Geolocation unsupported — paste a Maps link instead.';
    statusEl.className = 'text-[11px] font-semibold text-[#991B1B]';
    return;
  }
  btn.disabled = true;
  btn.textContent = 'Capturing...';
  navigator.geolocation.getCurrentPosition(
    function (pos) {
      const lat = pos.coords.latitude.toFixed(7);
      const lng = pos.coords.longitude.toFixed(7);
      document.getElementById('edit_lat_' + id).value = lat;
      document.getElementById('edit_lng_' + id).value = lng;
      statusEl.textContent = 'Captured: ' + lat + ', ' + lng;
      statusEl.className = 'text-[11px] font-semibold text-[#15803D]';
      btn.disabled = false;
      btn.textContent = '📍 Re-capture location';
    },
    function () {
      statusEl.textContent = 'Location denied/unavailable — paste a Maps link instead.';
      statusEl.className = 'text-[11px] font-semibold text-[#991B1B]';
      btn.disabled = false;
      btn.textContent = '📍 Use my current location';
    },
    { enableHighAccuracy: true, timeout: 10000 }
  );
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
