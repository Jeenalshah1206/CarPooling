<?php
/**
 * book-ride.php — Request seats on a published ride
 * Server-side gender preference enforcement, duplicate check inside transaction after FOR UPDATE,
 * and atomic activity logging.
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

$ride_id = (int)($_GET['ride_id'] ?? $_POST['ride_id'] ?? 0);

if ($ride_id <= 0) {
    flash_set('error', 'Invalid ride request.');
    redirect('/find-rides.php');
}

// Fetch ride details
$stmt = $pdo->prepare("
    SELECT r.*,
           u.id AS driver_id, u.name AS driver_name, u.phone AS driver_phone,
           v.make_model AS vehicle_name, v.vehicle_category
    FROM rides r
    JOIN users u ON r.driver_id = u.id
    LEFT JOIN vehicles v ON r.vehicle_id = v.id
    WHERE r.id = :id
");
$stmt->execute([':id' => $ride_id]);
$ride = $stmt->fetch();

if (!$ride) {
    flash_set('error', 'The requested ride could not be found.');
    redirect('/find-rides.php');
}

if ((int)$ride['driver_id'] === $passenger_id) {
    flash_set('error', 'You cannot book seats on a ride you are driving.');
    redirect('/ride-details.php?id=' . $ride_id);
}

if ($ride['status'] !== 'published') {
    flash_set('error', 'This ride is no longer accepting bookings.');
    redirect('/ride-details.php?id=' . $ride_id);
}

if (strtotime($ride['departure_at']) <= time()) {
    flash_set('error', 'This ride has already departed.');
    redirect('/ride-details.php?id=' . $ride_id);
}

if ((int)$ride['available_seats'] <= 0) {
    flash_set('error', 'No seats are currently available on this ride.');
    redirect('/ride-details.php?id=' . $ride_id);
}

// Fetch live passenger gender from DB (never trust session alone)
$u_stmt = $pdo->prepare("SELECT gender FROM users WHERE id = :pid LIMIT 1");
$u_stmt->execute([':pid' => $passenger_id]);
$passenger_gender = $u_stmt->fetchColumn() ?: null;

// Initial active-booking check (for GET convenience): 1 active/unconfirmed booking at a time per passenger
$existing = $pdo->prepare("
    SELECT b.id, b.ride_id, b.status, b.passenger_confirmed_at, r.origin, r.destination
    FROM bookings b
    JOIN rides r ON b.ride_id = r.id
    WHERE b.passenger_id = :pid
      AND (
        (b.status IN ('pending', 'confirmed') AND r.status = 'published')
        OR (b.status = 'completed' AND b.passenger_confirmed_at IS NULL)
      )
    LIMIT 1
");
$existing->execute([':pid' => $passenger_id]);
if ($activeBooking = $existing->fetch()) {
    if ($activeBooking['status'] === 'completed' && empty($activeBooking['passenger_confirmed_at'])) {
        flash_set('warning', 'Please confirm completion of your previous ride (#' . (int)$activeBooking['id'] . ': ' . $activeBooking['origin'] . ' -> ' . $activeBooking['destination'] . ') in My Bookings before booking a new ride.');
    } elseif ((int)$activeBooking['ride_id'] === $ride_id) {
        flash_set('warning', 'You already have an active booking request for this ride.');
    } else {
        flash_set('warning', 'You already have an active booking (#' . (int)$activeBooking['id'] . ': ' . $activeBooking['origin'] . ' -> ' . $activeBooking['destination'] . '). You can only book 1 ride at a time until your current ride is completed or cancelled.');
    }
    redirect('/my-bookings.php');
}

// Helper to check gender preference
$gender_block_msg = null;
$pref = $ride['gender_preference'] ?? 'any';
if ($pref !== 'any') {
    if (empty($passenger_gender)) {
        $gender_block_msg = 'Please set your gender in your profile before booking this ride.';
    } elseif ($passenger_gender !== $pref) {
        $gender_block_msg = 'This ride is restricted to ' . $pref . ' passengers only.';
    }
}

$errors = [];
$seats_requested = 1;
$message = '';
$pickup_lat = '';
$pickup_lng = '';
$pickup_maps_url = '';
$pickup_address = '';
$pickupCheck = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();

    $seats_requested = (int)($_POST['seats_requested'] ?? 1);
    $message         = trim($_POST['message'] ?? '');
    $pickup_lat      = trim($_POST['pickup_lat'] ?? '');
    $pickup_lng      = trim($_POST['pickup_lng'] ?? '');
    $pickup_maps_url = trim($_POST['pickup_maps_url'] ?? '');
    $pickup_address  = trim($_POST['pickup_address'] ?? '');

    if ($seats_requested < 1) {
        $errors['seats_requested'] = 'Please request at least 1 seat.';
    }

    $pickupCheck = validate_pickup_location($pickup_lat, $pickup_lng, $pickup_maps_url, $pickup_address);
    if (!$pickupCheck['ok']) {
        $errors['pickup_location'] = $pickupCheck['error'];
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // 1. Pessimistic lock on ride row
            $lockStmt = $pdo->prepare("
                SELECT id, available_seats, price_per_seat, status, departure_at, gender_preference, origin, destination
                FROM rides
                WHERE id = :id
                FOR UPDATE
            ");
            $lockStmt->execute([':id' => $ride_id]);
            $lockedRide = $lockStmt->fetch();

            // 2. Re-read passenger gender inside transaction
            $gLock = $pdo->prepare("SELECT name, gender FROM users WHERE id = :pid FOR UPDATE");
            $gLock->execute([':pid' => $passenger_id]);
            $lockedUser = $gLock->fetch();
            $liveGender = $lockedUser['gender'] ?? null;
            $liveName   = $lockedUser['name'] ?? $passenger_name;

            // 3. Re-run active/unconfirmed booking check INSIDE transaction after FOR UPDATE on user & ride
            $dupLock = $pdo->prepare("
                SELECT b.id, b.ride_id, b.status, b.passenger_confirmed_at, r.origin, r.destination
                FROM bookings b
                JOIN rides r ON b.ride_id = r.id
                WHERE b.passenger_id = :pid
                  AND (
                    (b.status IN ('pending', 'confirmed') AND r.status = 'published')
                    OR (b.status = 'completed' AND b.passenger_confirmed_at IS NULL)
                  )
                LIMIT 1
                FOR UPDATE
            ");
            $dupLock->execute([':pid' => $passenger_id]);
            $activeBookingLock = $dupLock->fetch();
            $hasDuplicate = (bool)$activeBookingLock;

            $ridePref = $lockedRide['gender_preference'] ?? 'any';

            if (!$lockedRide || $lockedRide['status'] !== 'published' || strtotime($lockedRide['departure_at']) <= time()) {
                $pdo->rollBack();
                $errors['general'] = 'This ride is no longer available for booking.';
            } elseif ($hasDuplicate) {
                $pdo->rollBack();
                if ($activeBookingLock['status'] === 'completed' && empty($activeBookingLock['passenger_confirmed_at'])) {
                    flash_set('warning', 'Please confirm completion of your previous ride (#' . (int)$activeBookingLock['id'] . ': ' . $activeBookingLock['origin'] . ' -> ' . $activeBookingLock['destination'] . ') in My Bookings before booking a new ride.');
                } elseif ((int)$activeBookingLock['ride_id'] === $ride_id) {
                    flash_set('warning', 'You already have an active booking request for this ride.');
                } else {
                    flash_set('warning', 'You already have an active booking (#' . (int)$activeBookingLock['id'] . ': ' . $activeBookingLock['origin'] . ' -> ' . $activeBookingLock['destination'] . '). You can only book 1 ride at a time until your current ride is completed or cancelled.');
                }
                redirect('/my-bookings.php');
            } elseif ($ridePref !== 'any' && empty($liveGender)) {
                $pdo->rollBack();
                $errors['general'] = 'Please set your gender in your profile before booking this ride.';
            } elseif ($ridePref !== 'any' && $liveGender !== $ridePref) {
                $pdo->rollBack();
                $errors['general'] = 'This ride is restricted to ' . $ridePref . ' passengers only.';
            } elseif ($seats_requested > (int)$lockedRide['available_seats']) {
                $pdo->rollBack();
                $errors['seats_requested'] = 'Only ' . (int)$lockedRide['available_seats'] . ' seat(s) currently available.';
            } else {
                $price_per_seat = (float)$lockedRide['price_per_seat'];
                $total_price = $price_per_seat * $seats_requested;

                $insStmt = $pdo->prepare("
                    INSERT INTO bookings (ride_id, passenger_id, seats_requested, price_per_seat_snapshot, total_price, status, message, pickup_lat, pickup_lng, pickup_maps_url, pickup_address, created_at)
                    VALUES (:rid, :pid, :seats, :pps, :total, 'pending', :msg, :plat, :plng, :purl, :paddr, NOW())
                ");
                $insStmt->execute([
                    ':rid'   => $ride_id,
                    ':pid'   => $passenger_id,
                    ':seats' => $seats_requested,
                    ':pps'   => $price_per_seat,
                    ':total' => $total_price,
                    ':msg'   => $message !== '' ? $message : null,
                    ':plat'  => $pickupCheck['lat'],
                    ':plng'  => $pickupCheck['lng'],
                    ':purl'  => $pickupCheck['maps_url'],
                    ':paddr' => $pickupCheck['address'],
                ]);
                $booking_id = (int)$pdo->lastInsertId();

                log_activity(
                    $pdo,
                    $passenger_id,
                    'passenger',
                    'booking_requested',
                    'booking',
                    $booking_id,
                    "Passenger {$liveName} requested {$seats_requested} seat(s) on {$lockedRide['origin']} -> {$lockedRide['destination']} (Driver {$ride['driver_name']})"
                );

                $pdo->commit();

                flash_set('success', 'Your seat request has been sent to ' . $ride['driver_name'] . '. Once confirmed, settle payment via Cash or UPI at boarding.');
                redirect('/my-bookings.php');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[Booking] Error: ' . $e->getMessage());
            $errors['general'] = 'A temporary database error occurred. Please try again.';
        }
    }
}

$page_title = 'Request Seats — ' . e($ride['origin']) . ' to ' . e($ride['destination']);
require_once __DIR__ . '/includes/header.php';
?>

<div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-10">

  <div class="mb-6">
    <a href="/ride-details.php?id=<?= $ride_id ?>" class="text-xs uppercase font-bold tracking-wider text-[#0F3D2E] hover:text-[#FF6B4A] inline-flex items-center gap-1.5 font-['Sora'] transition-colors">
      &larr; Back to Trip Details
    </a>
  </div>

  <div class="mb-8">
    <span class="text-xs font-bold uppercase tracking-wider text-[#FF6B4A] font-['Sora']">Seat Reservation</span>
    <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0B2E25] font-['Sora'] mt-1">Request Commute Seats</h1>
    <p class="text-sm text-[#4A5A54] mt-1">Review trip terms and submit your booking request to the host driver.</p>
  </div>

  <?php if (isset($errors['general'])): ?>
    <div class="mb-6 p-4 rounded-xl bg-[#FEE2E2] border border-[#FECACA] text-[#991B1B] text-sm">
      <?= e($errors['general']) ?>
      <?php if (str_contains($errors['general'], 'profile')): ?>
        <a href="/profile.php" class="ml-2 underline font-bold">Update Profile &rarr;</a>
      <?php endif; ?>
    </div>
  <?php elseif ($gender_block_msg !== null): ?>
    <div class="mb-6 p-4 rounded-xl bg-[#FFF6DB] border border-[#FFE699] text-[#9A6700] text-sm">
      <strong>Eligibility Notice:</strong> <?= e($gender_block_msg) ?>
      <?php if (empty($passenger_gender)): ?>
        <a href="/profile.php" class="ml-2 underline font-bold text-[#0F3D2E]">Set Gender in Profile &rarr;</a>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <div class="bg-[#FAF6EE] rounded-2xl p-6 border border-[#E5DFD1] mb-6 space-y-3">
    <div class="flex items-center justify-between flex-wrap gap-2">
      <span class="text-[11px] font-bold uppercase tracking-wider text-[#0F3D2E] font-['Sora']">Corridor Summary</span>
      <span class="text-xs font-semibold text-[#4A5A54]"><?= date('D, M j, Y · g:i A', strtotime($ride['departure_at'])) ?></span>
    </div>

    <div class="flex items-center gap-3 text-lg font-bold font-['Sora'] text-[#0B2E25] flex-wrap">
      <span><?= e($ride['origin']) ?></span>
      <span class="text-[#FF6B4A]">&rarr;</span>
      <span><?= e($ride['destination']) ?></span>
      <?php if ($pref !== 'any'): ?>
        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold <?= $pref === 'female' ? 'bg-pink-100 text-pink-800' : 'bg-sky-100 text-sky-800' ?>">
          <?= e(gender_preference_label($pref)) ?>
        </span>
      <?php endif; ?>
    </div>

    <div class="pt-3 border-t border-[#E5DFD1] flex flex-wrap items-center justify-between text-xs text-[#4A5A54] gap-2">
      <div>Driver: <strong class="text-[#0B2E25]"><?= e($ride['driver_name']) ?></strong></div>
      <div>Rate: <strong class="text-[#0B2E25] font-['Sora']"><?= format_currency($ride['price_per_seat']) ?></strong> / seat</div>
      <div>Available: <strong class="text-[#15803D] font-bold"><?= (int)$ride['available_seats'] ?></strong></div>
    </div>
  </div>

  <form action="/book-ride.php" method="POST" class="card p-6 sm:p-8 space-y-6">
    <?= csrf_field() ?>
    <input type="hidden" name="ride_id" value="<?= $ride_id ?>">

    <div>
      <label for="seats_requested" class="form-label">Number of Seats to Reserve *</label>
      <select id="seats_requested" name="seats_requested" onchange="calculateTotal(this.value)"
              class="form-input sm:w-1/2 font-bold font-['Sora']">
        <?php for ($i = 1; $i <= (int)$ride['available_seats']; $i++): ?>
          <option value="<?= $i ?>" <?= $seats_requested === $i ? 'selected' : '' ?>>
            <?= $i ?> <?= $i === 1 ? 'Seat' : 'Seats' ?>
          </option>
        <?php endfor; ?>
      </select>
      <?php if (isset($errors['seats_requested'])): ?>
        <p class="form-error"><?= e($errors['seats_requested']) ?></p>
      <?php endif; ?>
    </div>

    <!-- Exact Pickup Location Section -->
    <div class="p-5 rounded-2xl bg-[#FAF6EE] border border-[#E5DFD1] space-y-4">
      <div>
        <span class="text-xs font-bold uppercase tracking-wider text-[#0F3D2E] font-['Sora'] block">Your Exact Pickup Location *</span>
        <p class="text-xs text-[#4A5A54] mt-0.5">Share your live GPS location or paste a Google Maps link so the driver can navigate directly to you after accepting.</p>
      </div>

      <input type="hidden" id="pickup_lat" name="pickup_lat" value="<?= e($pickup_lat) ?>">
      <input type="hidden" id="pickup_lng" name="pickup_lng" value="<?= e($pickup_lng) ?>">

      <div class="flex flex-wrap items-center gap-3">
        <button type="button" id="captureLocationBtn" onclick="capturePickupLocation()" class="btn-pine py-2.5 px-4 text-xs font-bold inline-flex items-center gap-2">
          <span>📍 Use my current location</span>
        </button>
        <button type="button" id="clearLocationBtn" onclick="clearCapturedLocation()" class="<?= ($pickup_lat !== '' && $pickup_lng !== '') ? '' : 'hidden' ?> text-xs font-semibold text-[#7A8D86] hover:text-[#991B1B] underline">
          Clear GPS
        </button>
      </div>

      <div id="locationStatus" class="<?= ($pickup_lat !== '' && $pickup_lng !== '') ? '' : 'hidden' ?> p-3 rounded-xl bg-[#E8F5E9] border border-[#C8E6C9] text-xs text-[#1B5E20] flex flex-wrap items-center justify-between gap-2">
        <span id="locationStatusText" class="font-semibold">
          <?php if ($pickup_lat !== '' && $pickup_lng !== ''): ?>
            Location captured: <?= e($pickup_lat) ?>, <?= e($pickup_lng) ?>
          <?php endif; ?>
        </span>
        <a id="locationPreviewLink"
           href="<?= ($pickup_lat !== '' && $pickup_lng !== '') ? e('https://www.google.com/maps/search/?api=1&query=' . $pickup_lat . ',' . $pickup_lng) : '#' ?>"
           target="_blank" rel="noopener"
           class="font-bold text-[#0F3D2E] underline">
          View on Maps &rarr;
        </a>
      </div>

      <div id="locationError" class="hidden p-3 rounded-xl bg-[#FEE2E2] border border-[#FECACA] text-xs text-[#991B1B]"></div>

      <div>
        <label for="pickup_maps_url" class="form-label">Or paste Google Maps link</label>
        <input type="url" id="pickup_maps_url" name="pickup_maps_url" value="<?= e($pickup_maps_url) ?>"
               placeholder="https://maps.app.goo.gl/... or https://www.google.com/maps/..."
               class="form-input text-xs bg-white">
        <p class="text-[11px] text-[#7A8D86] mt-1">In Google Maps app: drop a pin &rarr; Share &rarr; Copy link.</p>
      </div>

      <div>
        <label for="pickup_address" class="form-label">Pickup Landmark / Address Note (Optional)</label>
        <input type="text" id="pickup_address" name="pickup_address" value="<?= e($pickup_address) ?>" maxlength="255"
               placeholder="e.g. Near Acropolis main gate"
               class="form-input text-xs bg-white">
      </div>

      <?php if (isset($errors['pickup_location'])): ?>
        <p class="form-error"><?= e($errors['pickup_location']) ?></p>
      <?php endif; ?>
    </div>

    <div>
      <label for="message" class="form-label">Note to Driver (Optional)</label>
      <textarea id="message" name="message" rows="2" placeholder="e.g. Carrying one backpack, wearing a blue jacket"
                class="form-input"><?= e($message) ?></textarea>
    </div>

    <div class="p-5 rounded-2xl bg-[#FAF6EE] border border-[#E5DFD1] space-y-2 text-sm">
      <div class="flex justify-between text-[#4A5A54]">
        <span>Contribution per seat:</span>
        <span class="font-bold text-[#0B2E25] font-['Sora']"><?= format_currency($ride['price_per_seat']) ?></span>
      </div>
      <div class="flex justify-between text-[#4A5A54]">
        <span>Seats selected:</span>
        <span id="seatCountDisplay" class="font-bold text-[#0B2E25] font-['Sora']"><?= $seats_requested ?></span>
      </div>
      <div class="pt-2 border-t border-[#E5DFD1] flex justify-between text-base font-extrabold text-[#0B2E25] font-['Sora']">
        <span>Estimated Fuel Contribution:</span>
        <span id="totalPriceDisplay" class="text-[#FF6B4A]">
          <?= format_currency((float)$ride['price_per_seat'] * $seats_requested) ?>
        </span>
      </div>
      <div class="pt-2 text-xs text-[#7A8D86]">
        No advance online payment. Pay directly via Cash or UPI when you board.
      </div>
    </div>

    <div class="flex items-center justify-end gap-3 pt-4 border-t border-[#E5DFD1]">
      <a href="/ride-details.php?id=<?= $ride_id ?>" class="btn-secondary py-2.5 px-5 text-xs font-semibold">
        Cancel
      </a>
      <button type="submit" class="btn-primary py-3 px-6 text-xs uppercase tracking-wider" <?= $gender_block_msg !== null ? 'disabled title="' . e($gender_block_msg) . '"' : '' ?>>
        Confirm &amp; Request Booking
      </button>
    </div>
  </form>
</div>

<script>
const ratePerSeat = <?= (float)$ride['price_per_seat'] ?>;
function calculateTotal(seats) {
  document.getElementById('seatCountDisplay').innerText = seats;
  const total = (seats * ratePerSeat).toFixed(2);
  document.getElementById('totalPriceDisplay').innerText = '₹ ' + total;
}

function capturePickupLocation() {
  const btn = document.getElementById('captureLocationBtn');
  const statusBox = document.getElementById('locationStatus');
  const statusText = document.getElementById('locationStatusText');
  const previewLink = document.getElementById('locationPreviewLink');
  const errorBox = document.getElementById('locationError');
  const clearBtn = document.getElementById('clearLocationBtn');

  errorBox.classList.add('hidden');
  errorBox.textContent = '';

  if (!navigator.geolocation) {
    errorBox.textContent = 'Geolocation is not supported by your browser. Please paste a Google Maps link below instead.';
    errorBox.classList.remove('hidden');
    return;
  }

  btn.disabled = true;
  btn.textContent = 'Capturing GPS location...';

  navigator.geolocation.getCurrentPosition(
    function (pos) {
      const lat = pos.coords.latitude.toFixed(7);
      const lng = pos.coords.longitude.toFixed(7);
      document.getElementById('pickup_lat').value = lat;
      document.getElementById('pickup_lng').value = lng;
      statusText.textContent = 'Location captured: ' + lat + ', ' + lng;
      previewLink.href = 'https://www.google.com/maps/search/?api=1&query=' + lat + ',' + lng;
      statusBox.classList.remove('hidden');
      clearBtn.classList.remove('hidden');
      btn.disabled = false;
      btn.textContent = '📍 Re-capture location';
    },
    function (err) {
      let msg = 'Unable to get your current location. Please allow location permission or paste a Google Maps link below instead.';
      if (err && err.code === 1) {
        msg = 'Location permission was denied. Please allow location access in your browser settings or paste a Google Maps link below instead.';
      } else if (err && err.code === 3) {
        msg = 'Location request timed out. Please try again or paste a Google Maps link below instead.';
      }
      errorBox.textContent = msg;
      errorBox.classList.remove('hidden');
      btn.disabled = false;
      btn.textContent = '📍 Use my current location';
    },
    { enableHighAccuracy: true, timeout: 10000 }
  );
}

function clearCapturedLocation() {
  document.getElementById('pickup_lat').value = '';
  document.getElementById('pickup_lng').value = '';
  document.getElementById('locationStatus').classList.add('hidden');
  document.getElementById('clearLocationBtn').classList.add('hidden');
  document.getElementById('captureLocationBtn').textContent = '📍 Use my current location';
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
