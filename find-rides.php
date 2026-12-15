<?php
/**
 * find-rides.php — Search & browse published rides
 * Supports urgent re-listing sort priority, gender preference & vehicle category filters, and pagination.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = db();
expire_past_rides($pdo);

// Filter parameters
$origin            = trim($_GET['origin'] ?? '');
$destination       = trim($_GET['destination'] ?? '');
$travel_date       = trim($_GET['date'] ?? '');
$seats_req         = max(1, (int)($_GET['seats'] ?? 1));
$gender_preference = $_GET['gender_preference'] ?? 'all';
$vehicle_category  = $_GET['vehicle_category'] ?? 'all';
$sort              = $_GET['sort'] ?? 'time_asc';
$page              = max(1, (int)($_GET['page'] ?? 1));

if (!in_array($gender_preference, ['all', 'any', 'male', 'female'], true)) {
    $gender_preference = 'all';
}
if (!in_array($vehicle_category, ['all', 'two_wheeler', 'three_wheeler', 'four_wheeler'], true)) {
    $vehicle_category = 'all';
}

$conditions = [
    "r.status = 'published'",
    "r.available_seats >= :seats_req",
    "r.departure_at > NOW()"
];
$params = [':seats_req' => $seats_req];

if ($origin !== '') {
    $conditions[] = "r.origin LIKE :origin";
    $params[':origin'] = '%' . $origin . '%';
}
if ($destination !== '') {
    $conditions[] = "r.destination LIKE :dest";
    $params[':dest'] = '%' . $destination . '%';
}
if ($travel_date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $travel_date)) {
    $conditions[] = "DATE(r.departure_at) = :tdate";
    $params[':tdate'] = $travel_date;
} else {
    $travel_date = '';
}
if ($gender_preference !== 'all') {
    $conditions[] = "r.gender_preference = :gpref";
    $params[':gpref'] = $gender_preference;
}
if ($vehicle_category !== 'all') {
    $conditions[] = "v.vehicle_category = :vcat";
    $params[':vcat'] = $vehicle_category;
}

$where_clause = implode(' AND ', $conditions);

// Urgent rides always sort ahead of normal rides
$secondary_order = match ($sort) {
    'price_asc'  => 'r.price_per_seat ASC, r.departure_at ASC',
    'price_desc' => 'r.price_per_seat DESC, r.departure_at ASC',
    'seats_desc' => 'r.available_seats DESC, r.departure_at ASC',
    default      => 'r.departure_at ASC'
};
$order_by = "(r.urgent_until IS NOT NULL AND r.urgent_until > NOW()) DESC, " . $secondary_order;

$sql = "
    SELECT r.*,
           TIMESTAMPDIFF(MINUTE, NOW(), r.departure_at) AS minutes_left,
           u.name AS driver_name,
           (SELECT ROUND(AVG(dr.rating), 1) FROM driver_reviews dr WHERE dr.driver_id = u.id) AS driver_avg_rating,
           (SELECT COUNT(*) FROM driver_reviews dr WHERE dr.driver_id = u.id) AS driver_review_count,
           v.make_model AS vehicle_name,
           v.vehicle_category,
           v.color AS vehicle_color,
           v.registration_number AS vehicle_plate
    FROM rides r
    JOIN users u ON r.driver_id = u.id
    LEFT JOIN vehicles v ON r.vehicle_id = v.id
    WHERE $where_clause
    ORDER BY $order_by
";

try {
    $result = paginate($sql, $params, $page, 10);
    $rides  = $result['items'];
} catch (Throwable $e) {
    error_log('[FindRides] Query failed: ' . $e->getMessage());
    $result = ['items' => [], 'total' => 0, 'pages' => 1, 'page' => 1, 'per_page' => 10];
    $rides  = [];
    flash_set('error', 'Unable to load rides right now. Please try again.');
}

$page_title = 'Find Rides — Discover Shared Trips';
$page_description = 'Search available carpool rides by route, date, vehicle type, and preference.';
require_once __DIR__ . '/includes/header.php';
?>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">

  <!-- Header Banner -->
  <div class="mb-8">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <span class="text-xs font-bold uppercase tracking-wider text-[#FF6B4A] font-['Sora']">Live Ride Catalog</span>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0B2E25] font-['Sora'] mt-1">Available Intercity Trips</h1>
        <p class="text-sm text-[#4A5A54] mt-1">Connect with registered drivers heading your way. Settle fuel contributions directly via Cash or UPI at boarding.</p>
      </div>

      <div class="flex items-center gap-2">
        <a href="/find-rides.php?origin=Indore&destination=Bhopal" class="px-3 py-1.5 rounded-lg bg-[#FFFFFF] border border-[#E5DFD1] hover:border-[#0F3D2E] text-xs font-semibold text-[#0F3D2E] transition-all">
          Indore ➔ Bhopal
        </a>
        <a href="/find-rides.php?origin=Mumbai&destination=Pune" class="px-3 py-1.5 rounded-lg bg-[#FFFFFF] border border-[#E5DFD1] hover:border-[#0F3D2E] text-xs font-semibold text-[#0F3D2E] transition-all">
          Mumbai ➔ Pune
        </a>
      </div>
    </div>
  </div>

  <!-- Search Filter Panel -->
  <div class="bg-white rounded-2xl p-6 border border-[#E5DFD1] shadow-sm mb-8">
    <form action="/find-rides.php" method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-4">
      <div>
        <label for="origin" class="form-label">Leaving From</label>
        <input type="text" id="origin" name="origin" value="<?= e($origin) ?>" placeholder="e.g. Indore" class="form-input">
      </div>

      <div>
        <label for="destination" class="form-label">Heading To</label>
        <input type="text" id="destination" name="destination" value="<?= e($destination) ?>" placeholder="e.g. Bhopal" class="form-input">
      </div>

      <div>
        <label for="date" class="form-label">Date</label>
        <input type="date" id="date" name="date" value="<?= e($travel_date) ?>" min="<?= date('Y-m-d') ?>" class="form-input">
      </div>

      <div>
        <label for="seats" class="form-label">Seats</label>
        <select id="seats" name="seats" class="form-input bg-white">
          <?php for ($i = 1; $i <= 6; $i++): ?>
            <option value="<?= $i ?>" <?= $seats_req === $i ? 'selected' : '' ?>><?= $i ?> <?= $i === 1 ? 'Seat' : 'Seats' ?></option>
          <?php endfor; ?>
        </select>
      </div>

      <div>
        <label for="gender_preference" class="form-label">Preference</label>
        <select id="gender_preference" name="gender_preference" class="form-input bg-white">
          <option value="all"    <?= $gender_preference === 'all' ? 'selected' : '' ?>>All Preferences</option>
          <option value="any"    <?= $gender_preference === 'any' ? 'selected' : '' ?>>Anyone</option>
          <option value="female" <?= $gender_preference === 'female' ? 'selected' : '' ?>>Female only</option>
          <option value="male"   <?= $gender_preference === 'male' ? 'selected' : '' ?>>Male only</option>
        </select>
      </div>

      <div>
        <label for="vehicle_category" class="form-label">Vehicle Type</label>
        <select id="vehicle_category" name="vehicle_category" class="form-input bg-white">
          <option value="all"           <?= $vehicle_category === 'all' ? 'selected' : '' ?>>All Vehicles</option>
          <option value="four_wheeler"  <?= $vehicle_category === 'four_wheeler' ? 'selected' : '' ?>>Four-wheeler</option>
          <option value="three_wheeler" <?= $vehicle_category === 'three_wheeler' ? 'selected' : '' ?>>Three-wheeler</option>
          <option value="two_wheeler"   <?= $vehicle_category === 'two_wheeler' ? 'selected' : '' ?>>Two-wheeler</option>
        </select>
      </div>

      <div class="flex items-end gap-2">
        <button type="submit" class="w-full btn-primary py-2.5 px-4 text-xs uppercase tracking-wider justify-center">
          Filter
        </button>
        <?php if ($origin !== '' || $destination !== '' || $travel_date !== '' || $seats_req > 1 || $gender_preference !== 'all' || $vehicle_category !== 'all'): ?>
          <a href="/find-rides.php" class="px-3 py-2 rounded-xl border border-[#E5DFD1] text-[#4A5A54] hover:bg-[#FAF6EE] text-sm font-semibold transition" title="Clear Filters">
            ✕
          </a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <!-- Results Count & Sorting Controls -->
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
    <p class="text-sm text-[#4A5A54]">
      Showing <strong class="text-[#0B2E25] font-['Sora']"><?= count($rides) ?></strong> of
      <strong class="text-[#0B2E25] font-['Sora']"><?= (int)$result['total'] ?></strong>
      <?= (int)$result['total'] === 1 ? 'ride' : 'rides' ?> available
    </p>

    <div class="flex items-center gap-2">
      <span class="text-xs text-[#7A8D86] font-semibold uppercase tracking-wider font-['Sora']">Sort By:</span>
      <select onchange="window.location.href = updateQueryParam('sort', this.value);"
              class="px-3 py-1.5 rounded-xl border border-[#E5DFD1] text-xs font-semibold text-[#1A2421] bg-white focus:outline-none focus:border-[#0F3D2E]">
        <option value="time_asc"   <?= $sort === 'time_asc' ? 'selected' : '' ?>>Earliest Departure</option>
        <option value="price_asc"  <?= $sort === 'price_asc' ? 'selected' : '' ?>>Lowest Price</option>
        <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Highest Price</option>
        <option value="seats_desc" <?= $sort === 'seats_desc' ? 'selected' : '' ?>>Most Seats Available</option>
      </select>
    </div>
  </div>

  <!-- Rides Listing Cards -->
  <?php if (empty($rides)): ?>
    <div class="bg-white rounded-3xl border border-[#E5DFD1] p-12 text-center max-w-2xl mx-auto my-6">
      <h3 class="text-xl font-bold text-[#0B2E25] font-['Sora'] mb-1">No Matching Trips Found</h3>
      <p class="text-sm text-[#4A5A54] leading-relaxed mb-6">
        We could not find any upcoming trips matching your current filters. Try adjusting your search criteria or clearing filters!
      </p>
      <div class="flex items-center justify-center gap-3">
        <a href="/find-rides.php" class="btn-secondary py-2.5 px-5 text-xs font-semibold">Reset Filters</a>
        <?php if (is_driver()): ?>
          <a href="/offer-ride.php" class="btn-primary py-2.5 px-5 text-xs uppercase tracking-wider">+ Offer This Ride</a>
        <?php endif; ?>
      </div>
    </div>
  <?php else: ?>
    <div class="space-y-4">
      <?php foreach ($rides as $r): ?>
        <?php
          $isUrgent = !empty($r['urgent_until']) && strtotime($r['urgent_until']) > time() && strtotime($r['departure_at']) > time();
          $minsLeft = max(1, (int)($r['minutes_left'] ?? ceil((strtotime($r['departure_at']) - time()) / 60)));
          $gPref    = $r['gender_preference'] ?? 'any';
        ?>
        <div class="card p-6 <?= $isUrgent ? 'border-red-400 ring-1 ring-red-200' : 'border-[#E5DFD1]' ?> hover:border-[#0F3D2E] transition-all">
          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">

            <!-- Route Visual Timeline & Trip Specs -->
            <div class="flex-1 space-y-4">
              <div class="flex items-center gap-3 flex-wrap">
                <?php if ($isUrgent): ?>
                  <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-red-600 text-white text-xs font-extrabold uppercase tracking-wide shadow-sm">
                    URGENT - Leaving in <?= $minsLeft ?> min
                  </span>
                <?php endif; ?>

                <div class="flex items-center gap-2">
                  <span class="w-3.5 h-3.5 rounded-full bg-[#0F3D2E] ring-4 ring-[#E8F5E9] inline-block shrink-0"></span>
                  <span class="text-xl font-bold font-['Sora'] text-[#0B2E25]"><?= e($r['origin']) ?></span>
                </div>

                <div class="flex items-center gap-1 text-[#7A8D86] px-1">
                  <span class="h-0.5 w-6 sm:w-10 bg-[#E5DFD1]"></span>
                  <svg class="w-4 h-4 text-[#FF6B4A]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                </div>

                <div class="flex items-center gap-2">
                  <span class="w-3.5 h-3.5 rounded-full bg-[#FF6B4A] ring-4 ring-[#FEE2E2] inline-block shrink-0"></span>
                  <span class="text-xl font-bold font-['Sora'] text-[#0B2E25]"><?= e($r['destination']) ?></span>
                </div>

                <?php if ($gPref !== 'any'): ?>
                  <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold <?= $gPref === 'female' ? 'bg-pink-100 text-pink-800 border border-pink-200' : 'bg-sky-100 text-sky-800 border border-sky-200' ?>">
                    <?= e(gender_preference_label($gPref)) ?>
                  </span>
                <?php endif; ?>

                <span class="badge-payment-cash ml-auto lg:ml-2">
                  💵 Direct Cash / UPI
                </span>
              </div>

              <!-- Metadata Strip -->
              <div class="flex flex-wrap items-center gap-y-2 gap-x-5 text-xs text-[#4A5A54]">
                <div class="flex items-center gap-1.5 font-semibold text-[#0B2E25] bg-[#FAF6EE] px-2.5 py-1 rounded-lg border border-[#E5DFD1]">
                  <span><?= date('D, M j, Y · g:i A', strtotime($r['departure_at'])) ?></span>
                </div>

                <div class="flex items-center gap-1.5">
                  <span class="w-5 h-5 rounded-full bg-[#0F3D2E] text-white flex items-center justify-center font-bold text-[10px]">
                    <?= mb_substr($r['driver_name'], 0, 1) ?>
                  </span>
                  <span>Driver: <strong class="text-[#0B2E25]"><?= e($r['driver_name']) ?></strong></span>
                  <?php if ((int)($r['driver_review_count'] ?? 0) > 0): ?>
                    <span class="px-1.5 py-0.5 rounded bg-[#FFF6DB] border border-[#FFE699] text-[#9A6700] font-bold text-[11px]">
                      ★ <?= e((string)$r['driver_avg_rating']) ?> (<?= (int)$r['driver_review_count'] ?>)
                    </span>
                  <?php endif; ?>
                </div>

                <?php if ($r['vehicle_name']): ?>
                  <div class="flex items-center gap-2">
                    <span class="px-2 py-0.5 rounded bg-[#FFF6DB] border border-[#FFE699] text-[#0F3D2E] font-bold">
                      <?= e(vehicle_category_label($r['vehicle_category'] ?? 'four_wheeler')) ?> &mdash; <?= e($r['vehicle_name']) ?>
                    </span>
                    <?php if (!empty($r['vehicle_plate'])): ?>
                      <span class="license-plate">
                        <span class="license-plate-ind">IND</span>
                        <span><?= e($r['vehicle_plate']) ?></span>
                      </span>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>
              </div>

              <?php if (!empty($r['notes'])): ?>
                <p class="text-xs text-[#4A5A54] italic bg-[#FAF6EE] px-3.5 py-2 rounded-xl border border-[#E5DFD1] max-w-2xl">
                  "<?= e($r['notes']) ?>"
                </p>
              <?php endif; ?>
            </div>

            <!-- Price Column & Action Button -->
            <div class="flex lg:flex-col items-center lg:items-end justify-between gap-4 pt-4 lg:pt-0 border-t lg:border-t-0 border-[#E5DFD1] shrink-0">
              <div class="text-left lg:text-right">
                <span class="text-[11px] font-semibold text-[#7A8D86] uppercase tracking-wider block">Price per Seat</span>
                <span class="text-3xl font-extrabold text-[#0B2E25] font-['Sora'] tabular-nums">
                  <?= format_currency($r['price_per_seat']) ?>
                </span>
                <span class="text-xs font-bold text-[#1B5E20] block mt-0.5">
                  <?= (int)$r['available_seats'] ?> <?= (int)$r['available_seats'] === 1 ? 'seat' : 'seats' ?> available
                </span>
              </div>

              <a href="/ride-details.php?id=<?= $r['id'] ?>" class="btn-primary py-2.5 px-6 text-xs uppercase tracking-wider">
                View &amp; Reserve ➔
              </a>
            </div>

          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <?= render_pagination($result['page'], $result['pages'], [
        'origin'            => $origin,
        'destination'       => $destination,
        'date'              => $travel_date,
        'seats'             => $seats_req,
        'gender_preference' => $gender_preference,
        'vehicle_category'  => $vehicle_category,
        'sort'              => $sort,
    ]) ?>
  <?php endif; ?>
</div>

<script>
function updateQueryParam(key, value) {
  const url = new URL(window.location.href);
  url.searchParams.set(key, value);
  url.searchParams.delete('page');
  return url.toString();
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
