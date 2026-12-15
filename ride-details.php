<?php
/**
 * ride-details.php — Full details of a ride listing
 * Displays urgent badge, gender preference badge, and vehicle category + model.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = db();
expire_past_rides($pdo);
$ride_id = (int)($_GET['id'] ?? 0);

if ($ride_id <= 0) {
    flash_set('error', 'Invalid ride request.');
    redirect('/find-rides.php');
}

$stmt = $pdo->prepare("
    SELECT r.*,
           TIMESTAMPDIFF(MINUTE, NOW(), r.departure_at) AS minutes_left,
           u.id AS driver_id,
           u.name AS driver_name,
           u.email AS driver_email,
           u.phone AS driver_phone,
           u.created_at AS driver_joined_at,
           v.make_model AS vehicle_name,
           v.vehicle_category,
           v.registration_number,
           v.color AS vehicle_color,
           v.seat_capacity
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

$current_uid = current_user_id();
$user_role   = current_role();
$is_own_ride = ($current_uid !== null && $current_uid === (int)$ride['driver_id']);

$existing_booking = null;
$other_active_booking = null;
if ($current_uid && !$is_own_ride) {
    $b_check = $pdo->prepare("
        SELECT id, seats_requested, total_price, status, created_at
        FROM bookings
        WHERE ride_id = :rid AND passenger_id = :pid AND status NOT IN ('cancelled', 'rejected')
        ORDER BY id DESC LIMIT 1
    ");
    $b_check->execute([':rid' => $ride_id, ':pid' => $current_uid]);
    $existing_booking = $b_check->fetch();

    if (!$existing_booking && $user_role === 'passenger') {
        $other_chk = $pdo->prepare("
            SELECT b.id, b.ride_id, b.status, b.passenger_confirmed_at, r.origin, r.destination
            FROM bookings b
            JOIN rides r ON b.ride_id = r.id
            WHERE b.passenger_id = :pid
              AND (
                (b.status IN ('pending', 'confirmed') AND r.status = 'published')
                OR (b.status = 'completed' AND b.passenger_confirmed_at IS NULL)
              )
            ORDER BY b.id DESC LIMIT 1
        ");
        $other_chk->execute([':pid' => $current_uid]);
        $other_active_booking = $other_chk->fetch();
    }
}

// Fetch driver rating summary and latest reviews
$r_stats = $pdo->prepare("SELECT ROUND(AVG(rating), 1) AS avg_rating, COUNT(*) AS review_count FROM driver_reviews WHERE driver_id = :did");
$r_stats->execute([':did' => (int)$ride['driver_id']]);
$driver_rating_summary = $r_stats->fetch() ?: ['avg_rating' => null, 'review_count' => 0];

$rev_stmt = $pdo->prepare("
    SELECT dr.rating, dr.review_text, dr.created_at, p.name AS passenger_name
    FROM driver_reviews dr
    JOIN users p ON dr.passenger_id = p.id
    WHERE dr.driver_id = :did
    ORDER BY dr.created_at DESC, dr.id DESC
    LIMIT 5
");
$rev_stmt->execute([':did' => (int)$ride['driver_id']]);
$driver_reviews = $rev_stmt->fetchAll();

$ride_passengers = [];
if ($is_own_ride || $user_role === 'admin') {
    $rp_stmt = $pdo->prepare("
        SELECT b.id AS booking_id,
               b.seats_requested,
               b.total_price,
               b.status AS booking_status,
               b.message,
               b.created_at AS booked_at,
               p.name AS passenger_name,
               p.email AS passenger_email,
               p.phone AS passenger_phone
        FROM bookings b
        JOIN users p ON b.passenger_id = p.id
        WHERE b.ride_id = :rid
        ORDER BY b.id DESC
    ");
    $rp_stmt->execute([':rid' => $ride_id]);
    $ride_passengers = $rp_stmt->fetchAll();
}

$isUrgent = !empty($ride['urgent_until']) && strtotime($ride['urgent_until']) > time() && strtotime($ride['departure_at']) > time();
$minsLeft = max(1, (int)($ride['minutes_left'] ?? ceil((strtotime($ride['departure_at']) - time()) / 60)));
$gPref    = $ride['gender_preference'] ?? 'any';

$page_title = e($ride['origin']) . ' to ' . e($ride['destination']) . ' — Ride Details';
require_once __DIR__ . '/includes/header.php';
?>

<div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-10">

  <div class="mb-6">
    <a href="/find-rides.php" class="text-xs uppercase font-bold tracking-wider text-[#0F3D2E] hover:text-[#FF6B4A] inline-flex items-center gap-1.5 font-['Sora'] transition-colors">
      &larr; Back to all rides
    </a>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 items-start">

    <!-- Main Ride Overview -->
    <div class="lg:col-span-2 space-y-6">

      <div class="card p-6 sm:p-8">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-8 pb-4 border-b border-[#E5DFD1]">
          <div class="flex items-center gap-2.5 flex-wrap">
            <?= render_badge($ride['status']) ?>
            <?php if ($isUrgent): ?>
              <span class="inline-flex items-center px-3 py-1 rounded-full bg-red-600 text-white text-xs font-extrabold uppercase tracking-wide shadow-sm">
                URGENT - Leaving in <?= $minsLeft ?> min
              </span>
            <?php endif; ?>
            <?php if ($gPref !== 'any'): ?>
              <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold <?= $gPref === 'female' ? 'bg-pink-100 text-pink-800 border border-pink-200' : 'bg-sky-100 text-sky-800 border border-sky-200' ?>">
                <?= e(gender_preference_label($gPref)) ?>
              </span>
            <?php endif; ?>
            <?php if (strtotime($ride['departure_at']) <= time() && $ride['status'] === 'published'): ?>
              <span class="badge badge-completed">Departed</span>
            <?php endif; ?>
          </div>
          <span class="text-xs font-mono text-[#7A8D86]">TRIP #<?= (int)$ride['id'] ?></span>
        </div>

        <!-- Vertical Route Milestones -->
        <div class="relative pl-8 space-y-8 before:absolute before:left-3 before:top-3 before:bottom-3 before:w-0.5 before:bg-[#E5DFD1]">
          <div class="relative">
            <span class="absolute -left-8 top-1 w-6 h-6 rounded-full bg-[#0F3D2E] text-white flex items-center justify-center ring-4 ring-[#E8F5E9] shadow">
              <span class="w-2 h-2 rounded-full bg-white"></span>
            </span>
            <span class="text-[11px] font-bold uppercase tracking-wider text-[#0F3D2E] block font-['Sora']">Pickup Point</span>
            <h2 class="text-2xl font-extrabold text-[#0B2E25] font-['Sora'] mt-0.5"><?= e($ride['origin']) ?></h2>
            <p class="text-xs font-semibold text-[#4A5A54] mt-1">
              <?= date('l, F j, Y · g:i A', strtotime($ride['departure_at'])) ?>
            </p>
          </div>

          <div class="relative">
            <span class="absolute -left-8 top-1 w-6 h-6 rounded-full bg-[#FF6B4A] text-white flex items-center justify-center ring-4 ring-[#FEE2E2] shadow">
              <span class="w-2 h-2 rounded-full bg-white"></span>
            </span>
            <span class="text-[11px] font-bold uppercase tracking-wider text-[#FF6B4A] block font-['Sora']">Drop-off Destination</span>
            <h2 class="text-2xl font-extrabold text-[#0B2E25] font-['Sora'] mt-0.5"><?= e($ride['destination']) ?></h2>
          </div>
        </div>

        <?php if (!empty($ride['notes'])): ?>
          <div class="mt-8 pt-6 border-t border-[#E5DFD1]">
            <h3 class="text-xs font-bold uppercase text-[#4A5A54] tracking-wider mb-2 font-['Sora']">Driver Trip Notes</h3>
            <p class="text-sm text-[#1A2421] bg-[#FAF6EE] p-4 rounded-xl border border-[#E5DFD1] leading-relaxed">
              <?= nl2br(e($ride['notes'])) ?>
            </p>
          </div>
        <?php endif; ?>
      </div>

      <!-- Driver & Vehicle Profile Card -->
      <div class="card p-6 sm:p-8 space-y-6">
        <div>
          <h3 class="text-xs font-bold uppercase tracking-wider text-[#FF6B4A] font-['Sora'] mb-4">Driver Profile</h3>
          <div class="flex items-center gap-4">
            <div class="w-14 h-14 rounded-2xl bg-[#0F3D2E] text-[#FAF6EE] font-bold text-xl flex items-center justify-center font-['Sora'] shadow-sm">
              <?= mb_substr($ride['driver_name'], 0, 1) ?>
            </div>
            <div>
              <div class="flex items-center gap-2.5 flex-wrap">
                <h4 class="font-bold text-lg text-[#0B2E25] font-['Sora']"><?= e($ride['driver_name']) ?></h4>
                <?php if ((int)($driver_rating_summary['review_count'] ?? 0) > 0): ?>
                  <span class="px-2.5 py-0.5 rounded-full bg-[#FFF6DB] border border-[#FFE699] text-[#9A6700] text-xs font-extrabold">
                    ★ <?= e((string)$driver_rating_summary['avg_rating']) ?> (<?= (int)$driver_rating_summary['review_count'] ?> <?= (int)$driver_rating_summary['review_count'] === 1 ? 'review' : 'reviews' ?>)
                  </span>
                <?php else: ?>
                  <span class="text-xs text-[#7A8D86]">No reviews yet</span>
                <?php endif; ?>
              </div>
              <p class="text-xs text-[#4A5A54] mt-0.5">
                Registered community driver • Joined <?= date('M Y', strtotime($ride['driver_joined_at'])) ?>
              </p>
              <?php if ($is_own_ride || ($existing_booking && in_array($existing_booking['status'], ['pending', 'confirmed', 'completed'], true))): ?>
                <div class="mt-2 text-xs text-[#0F3D2E] font-semibold flex items-center gap-2 flex-wrap">
                  <span>📞 <?= e($ride['driver_phone'] ?: 'No phone provided') ?></span>
                  <span>•</span>
                  <span>✉️ <?= e($ride['driver_email']) ?></span>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <?php if ($ride['vehicle_name']): ?>
          <div class="pt-6 border-t border-[#E5DFD1]">
            <h3 class="text-xs font-bold uppercase tracking-wider text-[#0F3D2E] font-['Sora'] mb-3">Vehicle Specifications</h3>
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 text-sm">
              <div class="bg-[#FAF6EE] p-3 rounded-xl border border-[#E5DFD1] sm:col-span-2">
                <span class="text-[10px] uppercase font-bold text-[#7A8D86] block">Type &amp; Model</span>
                <span class="font-bold text-[#0B2E25] text-xs">
                  <?= e(vehicle_category_label($ride['vehicle_category'] ?? 'four_wheeler')) ?> &mdash; <?= e($ride['vehicle_name']) ?>
                </span>
              </div>
              <?php if ($ride['vehicle_color']): ?>
                <div class="bg-[#FAF6EE] p-3 rounded-xl border border-[#E5DFD1]">
                  <span class="text-[10px] uppercase font-bold text-[#7A8D86] block">Color</span>
                  <span class="font-bold text-[#0B2E25] text-xs"><?= e($ride['vehicle_color']) ?></span>
                </div>
              <?php endif; ?>
              <?php if ($ride['registration_number'] && ($is_own_ride || ($existing_booking && $existing_booking['status'] === 'confirmed'))): ?>
                <div class="bg-[#FAF6EE] p-3 rounded-xl border border-[#E5DFD1]">
                  <span class="text-[10px] uppercase font-bold text-[#7A8D86] block">Number Plate</span>
                  <span class="license-plate mt-0.5">
                    <span class="license-plate-ind">IND</span>
                    <span><?= e($ride['registration_number']) ?></span>
                  </span>
                </div>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <?php if ($is_own_ride || $user_role === 'admin'): ?>
        <!-- Passenger Details Card (visible to ride driver & admin across all statuses including cancelled) -->
        <div class="card p-6 sm:p-8">
          <div class="flex items-center justify-between mb-4">
            <h3 class="text-xs font-bold uppercase tracking-wider text-[#0F3D2E] font-['Sora']">Passenger Details</h3>
            <span class="text-xs font-semibold text-[#4A5A54]"><?= count($ride_passengers) ?> booking(s)</span>
          </div>
          <?php if (empty($ride_passengers)): ?>
            <p class="text-xs text-[#7A8D86]">No passengers have booked this trip.</p>
          <?php else: ?>
            <div class="divide-y divide-[#E5DFD1]">
              <?php foreach ($ride_passengers as $rp): ?>
                <div class="py-3.5 first:pt-0 last:pb-0 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                  <div class="space-y-1">
                    <div class="flex items-center gap-2 flex-wrap">
                      <span class="font-bold text-sm text-[#0B2E25]"><?= e($rp['passenger_name']) ?></span>
                      <?= render_badge($rp['booking_status']) ?>
                      <span class="text-xs font-semibold text-[#4A5A54]">
                        &bull; <?= (int)$rp['seats_requested'] ?> <?= (int)$rp['seats_requested'] === 1 ? 'seat' : 'seats' ?>
                        &bull; <?= format_currency($rp['total_price']) ?>
                      </span>
                    </div>
                    <div class="text-xs font-semibold text-[#0F3D2E] flex items-center gap-2 flex-wrap">
                      <span>📞 <?= e($rp['passenger_phone'] ?: 'No phone provided') ?></span>
                      <span>•</span>
                      <span>✉️ <?= e($rp['passenger_email']) ?></span>
                    </div>
                    <?php if (!empty($rp['message'])): ?>
                      <p class="text-xs text-[#4A5A54] italic">"<?= e($rp['message']) ?>"</p>
                    <?php endif; ?>
                  </div>
                  <span class="text-[11px] font-mono text-[#7A8D86] shrink-0">Booking #<?= (int)$rp['booking_id'] ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <!-- Driver Reviews Card -->
      <div class="card p-6 sm:p-8">
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-xs font-bold uppercase tracking-wider text-[#0F3D2E] font-['Sora']">Passenger Reviews for <?= e($ride['driver_name']) ?></h3>
          <?php if ((int)($driver_rating_summary['review_count'] ?? 0) > 0): ?>
            <span class="text-xs font-bold text-[#9A6700]">★ <?= e((string)$driver_rating_summary['avg_rating']) ?> / 5</span>
          <?php endif; ?>
        </div>
        <?php if (empty($driver_reviews)): ?>
          <p class="text-xs text-[#7A8D86]">No passenger reviews have been submitted for this driver yet.</p>
        <?php else: ?>
          <div class="divide-y divide-[#E5DFD1]">
            <?php foreach ($driver_reviews as $rev): ?>
              <div class="py-3.5 first:pt-0 last:pb-0">
                <div class="flex items-center justify-between gap-2">
                  <span class="text-xs font-bold text-[#0B2E25]"><?= e($rev['passenger_name']) ?></span>
                  <span class="text-xs font-extrabold text-[#9A6700]">
                    <?= str_repeat('★', (int)$rev['rating']) . str_repeat('☆', 5 - (int)$rev['rating']) ?>
                  </span>
                </div>
                <?php if (!empty($rev['review_text'])): ?>
                  <p class="text-xs text-[#4A5A54] mt-1 italic">"<?= e($rev['review_text']) ?>"</p>
                <?php endif; ?>
                <p class="text-[10px] text-[#7A8D86] mt-1"><?= e(fmt_date($rev['created_at'])) ?></p>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

    </div>

    <!-- Booking Sidebar -->
    <div class="space-y-6 sticky top-24">
      <div class="card p-6 shadow-md border-[#E5DFD1]">
        <div class="border-b border-[#E5DFD1] pb-5 mb-5">
          <span class="text-[11px] font-bold text-[#7A8D86] uppercase tracking-wider block font-['Sora']">Fuel Contribution</span>
          <div class="flex items-baseline gap-1.5 mt-1">
            <span class="text-3xl font-extrabold text-[#0B2E25] font-['Sora'] tabular-nums"><?= format_currency($ride['price_per_seat']) ?></span>
            <span class="text-xs text-[#7A8D86] font-medium">/ per seat</span>
          </div>

          <div class="mt-3 flex items-center justify-between text-xs bg-[#FAF6EE] p-2.5 rounded-xl border border-[#E5DFD1]">
            <span class="font-semibold text-[#0B2E25] flex items-center gap-1.5">
              <span class="w-2 h-2 rounded-full <?= (int)$ride['available_seats'] > 0 ? 'bg-[#15803D]' : 'bg-[#B91C1C]' ?>"></span>
              <?= (int)$ride['available_seats'] ?> <?= (int)$ride['available_seats'] === 1 ? 'seat' : 'seats' ?> open
            </span>
            <span class="text-[#7A8D86] font-medium">Capacity: <?= (int)$ride['total_seats'] ?></span>
          </div>

          <div class="mt-3">
            <span class="badge-payment-cash w-full justify-center text-xs">
              💵 Direct Cash / UPI at Boarding
            </span>
          </div>
        </div>

        <?php if ($is_own_ride): ?>
          <div class="p-4 rounded-xl bg-[#FFF6DB] border border-[#FFE699] text-[#9A6700] text-xs leading-relaxed">
            <p class="font-bold">You are the host driver of this ride.</p>
            <a href="/ride-requests.php" class="mt-2 inline-block font-bold text-[#0F3D2E] underline">View Incoming Requests &rarr;</a>
          </div>

        <?php elseif ($existing_booking): ?>
          <div class="p-4 rounded-xl bg-[#E8F5E9] border border-[#C8E6C9] text-[#1B5E20] text-xs leading-relaxed">
            <p class="font-bold">You have booked on this ride.</p>
            <p class="mt-1">Status: <span class="uppercase font-bold"><?= e($existing_booking['status']) ?></span> (<?= (int)$existing_booking['seats_requested'] ?> seat(s))</p>
            <a href="/my-bookings.php" class="mt-2 inline-block font-bold text-[#0F3D2E] underline">Manage in My Bookings &rarr;</a>
          </div>

        <?php elseif ($ride['status'] !== 'published'): ?>
          <div class="p-4 rounded-xl bg-[#F2EDE0] border border-[#E5DFD1] text-[#4A5A54] text-xs">
            This trip is currently <strong class="capitalize"><?= e($ride['status']) ?></strong> and cannot accept new bookings.
          </div>

        <?php elseif (strtotime($ride['departure_at']) <= time()): ?>
          <div class="p-4 rounded-xl bg-[#F2EDE0] border border-[#E5DFD1] text-[#4A5A54] text-xs">
            This trip has already departed.
          </div>

        <?php elseif ((int)$ride['available_seats'] <= 0): ?>
          <div class="p-4 rounded-xl bg-[#FEE2E2] border border-[#FECACA] text-[#991B1B] text-xs font-bold text-center">
            All seats on this ride are fully reserved.
          </div>

        <?php elseif (!is_logged_in()): ?>
          <div class="space-y-3">
            <a href="/login.php?next=<?= urlencode('/ride-details.php?id=' . $ride['id']) ?>"
               class="w-full btn-primary py-3 px-4 text-xs uppercase tracking-wider justify-center">
              Sign In to Request Seats
            </a>
            <p class="text-xs text-[#7A8D86] text-center">
              New here? <a href="/register.php" class="text-[#0F3D2E] font-bold underline">Create account</a>
            </p>
          </div>

        <?php elseif ($user_role === 'driver'): ?>
          <div class="p-4 rounded-xl bg-[#FAF6EE] border border-[#E5DFD1] text-[#4A5A54] text-xs">
            Driver profiles cannot book seats. Please sign in with a passenger profile to request a seat.
          </div>

        <?php elseif ($other_active_booking): ?>
          <div class="p-4 rounded-xl bg-[#FFF6DB] border border-[#FFE699] text-[#9A6700] text-xs leading-relaxed">
            <?php if ($other_active_booking['status'] === 'completed' && empty($other_active_booking['passenger_confirmed_at'])): ?>
              <p class="font-bold">Confirm your completed ride first.</p>
              <p class="mt-1">#<?= (int)$other_active_booking['id'] ?>: <?= e($other_active_booking['origin']) ?> &rarr; <?= e($other_active_booking['destination']) ?> is awaiting your completion confirmation.</p>
            <?php else: ?>
              <p class="font-bold">You already have an active ride booking.</p>
              <p class="mt-1">#<?= (int)$other_active_booking['id'] ?>: <?= e($other_active_booking['origin']) ?> &rarr; <?= e($other_active_booking['destination']) ?> (<?= e($other_active_booking['status']) ?>)</p>
              <p class="mt-1">Passengers can only book 1 ride at a time until their current ride is completed or cancelled.</p>
            <?php endif; ?>
            <a href="/my-bookings.php" class="mt-2 inline-block font-bold text-[#0F3D2E] underline">Manage in My Bookings &rarr;</a>
          </div>

        <?php else: ?>
          <div class="space-y-3">
            <a href="/book-ride.php?ride_id=<?= $ride['id'] ?>" class="w-full btn-primary py-3.5 px-4 text-xs uppercase tracking-wider justify-center">
              Request Seat(s) &rarr;
            </a>
            <p class="text-[11px] text-[#7A8D86] text-center">
              Driver will confirm. Atomic row-locking prevents double-booking.
            </p>
          </div>
        <?php endif; ?>

      </div>
    </div>

  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
