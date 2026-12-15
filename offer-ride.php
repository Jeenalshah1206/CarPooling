<?php
/**
 * offer-ride.php — Create and publish a ride listing (Driver only)
 * Atomic single transaction for new vehicle + ride + activity logs (prevents orphan vehicles).
 * Supports gender preference and searchable Indian vehicle catalog.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login('driver');

$pdo = db();
expire_past_rides($pdo);
$driver_id = current_user_id();
$driver_name = $_SESSION['user_name'] ?? 'Driver';
$vehicle_catalog = require __DIR__ . '/includes/vehicle_catalog.php';

$errors = [];
$origin            = '';
$destination       = '';
$departure_at      = '';
$total_seats       = 3;
$price_per_seat    = '';
$gender_preference = 'any';
$vehicle_id        = '';
$notes             = '';

$vehicles_stmt = $pdo->prepare("SELECT id, vehicle_category, make_model, registration_number, seat_capacity FROM vehicles WHERE driver_id = :did ORDER BY id DESC");
$vehicles_stmt->execute([':did' => $driver_id]);
$driver_vehicles = $vehicles_stmt->fetchAll();

// Check if driver already has an active (published) ride — only 1 active ride allowed at a time
$active_ride_stmt = $pdo->prepare("
    SELECT id, origin, destination, departure_at
    FROM rides
    WHERE driver_id = :did AND status = 'published'
    ORDER BY id DESC
    LIMIT 1
");
$active_ride_stmt->execute([':did' => $driver_id]);
$active_ride = $active_ride_stmt->fetch();

// Optional new vehicle inputs
$new_vehicle_category = 'four_wheeler';
$new_vehicle_make     = '';
$new_vehicle_reg      = '';
$new_vehicle_color    = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();

    $origin            = trim($_POST['origin'] ?? '');
    $destination       = trim($_POST['destination'] ?? '');
    $departure_at      = trim($_POST['departure_at'] ?? '');
    $total_seats       = (int)($_POST['total_seats'] ?? 0);
    $price_per_seat    = trim($_POST['price_per_seat'] ?? '');
    $gender_preference = $_POST['gender_preference'] ?? 'any';
    $vehicle_id        = trim($_POST['vehicle_id'] ?? '');
    $notes             = trim($_POST['notes'] ?? '');

    $new_vehicle_category = $_POST['new_vehicle_category'] ?? 'four_wheeler';
    $new_vehicle_make     = trim($_POST['new_vehicle_make'] ?? '');
    $new_vehicle_reg      = trim($_POST['new_vehicle_reg'] ?? '');
    $new_vehicle_color    = trim($_POST['new_vehicle_color'] ?? '');

    // Validate ALL inputs BEFORE starting transaction / inserting anything
    if (empty($origin)) {
        $errors['origin'] = 'Please enter origin / pickup location.';
    } elseif (mb_strlen($origin) > 255) {
        $errors['origin'] = 'Origin must not exceed 255 characters.';
    }

    if (empty($destination)) {
        $errors['destination'] = 'Please enter destination.';
    } elseif (mb_strlen($destination) > 255) {
        $errors['destination'] = 'Destination must not exceed 255 characters.';
    } elseif (strcasecmp($origin, $destination) === 0) {
        $errors['destination'] = 'Origin and destination cannot be identical.';
    }

    if (empty($departure_at)) {
        $errors['departure_at'] = 'Please specify departure date and time.';
    } else {
        $dep_timestamp = strtotime($departure_at);
        if (!$dep_timestamp || $dep_timestamp <= time()) {
            $errors['departure_at'] = 'Departure date and time must be set in the future.';
        }
    }

    if ($total_seats < 1 || $total_seats > 20) {
        $errors['total_seats'] = 'Available seats must be between 1 and 20.';
    }

    if ($price_per_seat === '' || !is_numeric($price_per_seat) || (float)$price_per_seat < 0) {
        $errors['price_per_seat'] = 'Please enter a valid price per seat (0 or greater).';
    } elseif ((float)$price_per_seat > 100000) {
        $errors['price_per_seat'] = 'Price per seat exceeds allowed maximum.';
    }

    if (!in_array($gender_preference, ['any', 'male', 'female'], true)) {
        $errors['gender_preference'] = 'Invalid passenger gender preference selected.';
    }

    if ($vehicle_id === 'new') {
        if (!in_array($new_vehicle_category, ['two_wheeler', 'three_wheeler', 'four_wheeler'], true)) {
            $errors['new_vehicle_category'] = 'Please choose a valid vehicle category.';
        }
        if (empty($new_vehicle_make)) {
            $errors['new_vehicle_make'] = 'Please specify vehicle make & model.';
        } elseif (mb_strlen($new_vehicle_make) > 120) {
            $errors['new_vehicle_make'] = 'Vehicle model must not exceed 120 characters.';
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Lock driver row to serialize concurrent ride publications and enforce 1 active ride limit
            $drvLock = $pdo->prepare("SELECT id FROM users WHERE id = :did FOR UPDATE");
            $drvLock->execute([':did' => $driver_id]);

            $actChk = $pdo->prepare("SELECT id FROM rides WHERE driver_id = :did AND status = 'published' LIMIT 1 FOR UPDATE");
            $actChk->execute([':did' => $driver_id]);
            if ($actChk->fetch()) {
                $pdo->rollBack();
                $errors['general'] = 'You already have an active published ride. You can only list 1 ride at a time until your current ride is completed or cancelled.';
            } else {

            $final_vehicle_id = null;

            if ($vehicle_id === 'new') {
                $v_stmt = $pdo->prepare("
                    INSERT INTO vehicles (driver_id, vehicle_category, make_model, registration_number, color, seat_capacity, created_at)
                    VALUES (:did, :cat, :mm, :rn, :col, :cap, NOW())
                ");
                $v_stmt->execute([
                    ':did' => $driver_id,
                    ':cat' => $new_vehicle_category,
                    ':mm'  => $new_vehicle_make,
                    ':rn'  => $new_vehicle_reg !== '' ? $new_vehicle_reg : null,
                    ':col' => $new_vehicle_color !== '' ? $new_vehicle_color : null,
                    ':cap' => $total_seats + 1,
                ]);
                $final_vehicle_id = (int)$pdo->lastInsertId();

                $catLabel = vehicle_category_label($new_vehicle_category);
                log_activity(
                    $pdo,
                    $driver_id,
                    'driver',
                    'vehicle_added',
                    'vehicle',
                    $final_vehicle_id,
                    "Driver {$driver_name} added {$catLabel}: {$new_vehicle_make}"
                );
            } elseif ($vehicle_id !== '' && is_numeric($vehicle_id)) {
                $v_chk = $pdo->prepare("SELECT id FROM vehicles WHERE id = :vid AND driver_id = :did");
                $v_chk->execute([':vid' => (int)$vehicle_id, ':did' => $driver_id]);
                if ($v_chk->fetch()) {
                    $final_vehicle_id = (int)$vehicle_id;
                }
            }

            $stmt = $pdo->prepare("
                INSERT INTO rides (driver_id, vehicle_id, origin, destination, departure_at, total_seats, available_seats, price_per_seat, status, gender_preference, notes, created_at)
                VALUES (:did, :vid, :org, :dest, :dep, :tot, :avail, :pps, 'published', :gpref, :notes, NOW())
            ");
            $stmt->execute([
                ':did'   => $driver_id,
                ':vid'   => $final_vehicle_id,
                ':org'   => $origin,
                ':dest'  => $destination,
                ':dep'   => date('Y-m-d H:i:s', strtotime($departure_at)),
                ':tot'   => $total_seats,
                ':avail' => $total_seats,
                ':pps'   => (float)$price_per_seat,
                ':gpref' => $gender_preference,
                ':notes' => $notes !== '' ? $notes : null,
            ]);

            $ride_id = (int)$pdo->lastInsertId();

            log_activity(
                $pdo,
                $driver_id,
                'driver',
                'ride_published',
                'ride',
                $ride_id,
                "Driver {$driver_name} published ride #{$ride_id}: {$origin} -> {$destination}, {$total_seats} seats, Rs " . number_format((float)$price_per_seat, 2)
            );

            $pdo->commit();

            flash_set('success', 'Your ride from ' . $origin . ' to ' . $destination . ' has been published successfully!');
            redirect('/my-rides.php');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[OfferRide] Failed: ' . $e->getMessage());
            if ($e instanceof PDOException && str_contains($e->getMessage(), '1062')) {
                $errors['general'] = 'That vehicle registration number is already registered.';
            } else {
                $errors['general'] = 'Failed to create ride listing. Please try again.';
            }
        }
    }
}

$page_title = 'Offer a Ride — Publish Trip';
require_once __DIR__ . '/includes/header.php';
?>

<div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-10">

  <div class="mb-8">
    <a href="/my-rides.php" class="text-xs uppercase font-bold tracking-wider text-[#0F3D2E] hover:text-[#FF6B4A] inline-flex items-center gap-1.5 font-['Sora'] transition-colors mb-2">
      &larr; Back to My Rides
    </a>
    <span class="text-xs font-bold uppercase tracking-wider text-[#FF6B4A] block font-['Sora']">Driver Portal</span>
    <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0B2E25] font-['Sora'] mt-0.5">Offer an Intercity Ride</h1>
    <p class="text-sm text-[#4A5A54] mt-1">Share empty seats in your vehicle, offset highway fuel expenses, and travel with registered commuters.</p>
  </div>

  <?php if (isset($errors['general'])): ?>
    <div class="mb-6 p-4 rounded-xl bg-[#FEE2E2] border border-[#FECACA] text-[#991B1B] text-sm">
      <?= e($errors['general']) ?>
    </div>
  <?php endif; ?>

  <?php if ($active_ride): ?>
    <div class="card p-6 sm:p-8 border-[#FFE699] bg-[#FFFDF5]">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="space-y-1">
          <span class="text-xs font-bold uppercase tracking-wider text-[#9A6700] font-['Sora'] block">Active Ride Limit</span>
          <h2 class="text-lg font-extrabold text-[#0B2E25] font-['Sora']">
            You already have an active ride (#<?= (int)$active_ride['id'] ?>: <?= e($active_ride['origin']) ?> &rarr; <?= e($active_ride['destination']) ?>)
          </h2>
          <p class="text-sm text-[#4A5A54]">
            A driver can only list <strong>1 active ride</strong> at a time. Complete or cancel your current ride before publishing a new one.
          </p>
        </div>
        <a href="/my-rides.php" class="btn-primary py-2.5 px-5 text-xs uppercase tracking-wider shrink-0">
          Go to My Rides &rarr;
        </a>
      </div>
    </div>
  <?php else: ?>
  <form action="/offer-ride.php" method="POST" novalidate class="card p-6 sm:p-8 space-y-6">
    <?= csrf_field() ?>

    <!-- Route Details -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
      <div>
        <label for="origin" class="form-label">Pickup Origin *</label>
        <input type="text" id="origin" name="origin" value="<?= e($origin) ?>" placeholder="e.g. Indore (Vijay Nagar)"
               class="form-input" required>
        <?php if (isset($errors['origin'])): ?>
          <p class="form-error"><?= e($errors['origin']) ?></p>
        <?php endif; ?>
      </div>

      <div>
        <label for="destination" class="form-label">Drop-off Destination *</label>
        <input type="text" id="destination" name="destination" value="<?= e($destination) ?>" placeholder="e.g. Bhopal (ISBT)"
               class="form-input" required>
        <?php if (isset($errors['destination'])): ?>
          <p class="form-error"><?= e($errors['destination']) ?></p>
        <?php endif; ?>
      </div>
    </div>

    <!-- Quick Route Price Suggestion Chips -->
    <div class="p-3.5 rounded-xl bg-[#FAF6EE] border border-[#E5DFD1]">
      <p class="text-[11px] font-bold uppercase tracking-wider text-[#7A8D86] font-['Sora'] mb-1.5">Common Corridor Suggestions:</p>
      <div class="flex flex-wrap gap-2 text-xs">
        <button type="button" onclick="setRoute('Indore', 'Bhopal', 250)" class="px-2.5 py-1 rounded-lg bg-white border border-[#E5DFD1] hover:border-[#0F3D2E] font-semibold text-[#0B2E25]">
          Indore ➔ Bhopal (₹250)
        </button>
        <button type="button" onclick="setRoute('Mumbai', 'Pune', 350)" class="px-2.5 py-1 rounded-lg bg-white border border-[#E5DFD1] hover:border-[#0F3D2E] font-semibold text-[#0B2E25]">
          Mumbai ➔ Pune (₹350)
        </button>
        <button type="button" onclick="setRoute('Ahmedabad', 'Vadodara', 200)" class="px-2.5 py-1 rounded-lg bg-white border border-[#E5DFD1] hover:border-[#0F3D2E] font-semibold text-[#0B2E25]">
          Ahmedabad ➔ Vadodara (₹200)
        </button>
      </div>
    </div>

    <!-- Departure Date & Gender Preference -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
      <div>
        <label for="departure_at" class="form-label">Departure Date &amp; Time *</label>
        <input type="datetime-local" id="departure_at" name="departure_at" value="<?= e($departure_at) ?>"
               min="<?= date('Y-m-d\TH:i') ?>"
               class="form-input" required>
        <p class="text-xs text-[#7A8D86] mt-1">Must be set to a future departure date &amp; time (Asia/Kolkata).</p>
        <?php if (isset($errors['departure_at'])): ?>
          <p class="form-error"><?= e($errors['departure_at']) ?></p>
        <?php endif; ?>
      </div>

      <div>
        <label for="gender_preference" class="form-label">Passenger Preference</label>
        <select id="gender_preference" name="gender_preference" class="form-input bg-white">
          <option value="any"    <?= $gender_preference === 'any' ? 'selected' : '' ?>>Anyone (All passengers)</option>
          <option value="male"   <?= $gender_preference === 'male' ? 'selected' : '' ?>>Male only</option>
          <option value="female" <?= $gender_preference === 'female' ? 'selected' : '' ?>>Female only</option>
        </select>
        <p class="text-xs text-[#7A8D86] mt-1">Server enforces matching passenger profile gender when restricted.</p>
        <?php if (isset($errors['gender_preference'])): ?>
          <p class="form-error"><?= e($errors['gender_preference']) ?></p>
        <?php endif; ?>
      </div>
    </div>

    <!-- Capacity & Pricing -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 pt-4 border-t border-[#E5DFD1]">
      <div>
        <label for="total_seats" class="form-label">Available Passenger Seats *</label>
        <input type="number" id="total_seats" name="total_seats" min="1" max="20" value="<?= e((string)$total_seats) ?>"
               class="form-input font-bold font-['Sora']" required>
        <p class="text-xs text-[#7A8D86] mt-1">Number of seats you are offering (excluding driver).</p>
        <?php if (isset($errors['total_seats'])): ?>
          <p class="form-error"><?= e($errors['total_seats']) ?></p>
        <?php endif; ?>
      </div>

      <div>
        <label for="price_per_seat" class="form-label">Fuel Contribution per Seat (₹) *</label>
        <div class="relative">
          <span class="absolute left-3.5 top-2.5 text-[#0F3D2E] text-sm font-bold font-['Sora']">₹</span>
          <input type="number" step="0.50" min="0" id="price_per_seat" name="price_per_seat" value="<?= e($price_per_seat) ?>" placeholder="250.00"
                 class="form-input pl-8 font-bold font-['Sora'] tabular-nums" required>
        </div>
        <p class="text-xs text-[#7A8D86] mt-1">No platform markup. Settle via Cash or UPI with passengers directly.</p>
        <?php if (isset($errors['price_per_seat'])): ?>
          <p class="form-error"><?= e($errors['price_per_seat']) ?></p>
        <?php endif; ?>
      </div>
    </div>

    <!-- Vehicle Selection -->
    <div class="pt-4 border-t border-[#E5DFD1]">
      <label for="vehicle_id" class="form-label">Assigned Vehicle</label>
      <select id="vehicle_id" name="vehicle_id" class="form-input sm:w-2/3 bg-white" onchange="toggleVehicleFields(this.value)">
        <option value="">-- Select a registered vehicle (Optional) --</option>
        <?php foreach ($driver_vehicles as $v): ?>
          <option value="<?= $v['id'] ?>" <?= $vehicle_id == $v['id'] ? 'selected' : '' ?>>
            <?= e(vehicle_category_label($v['vehicle_category'] ?? 'four_wheeler')) ?> &mdash; <?= e($v['make_model']) ?> <?= $v['registration_number'] ? '(' . e($v['registration_number']) . ')' : '' ?>
          </option>
        <?php endforeach; ?>
        <option value="new" <?= $vehicle_id === 'new' ? 'selected' : '' ?>>+ Add a new vehicle now</option>
      </select>

      <!-- New Vehicle Inline Fields with Searchable Catalog -->
      <div id="newVehicleSection" class="<?= $vehicle_id === 'new' ? '' : 'hidden' ?> mt-4 p-4 rounded-2xl bg-[#FAF6EE] border border-[#E5DFD1] space-y-3">
        <h4 class="text-xs font-bold text-[#0F3D2E] uppercase tracking-wider font-['Sora']">New Vehicle Specs</h4>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label for="new_vehicle_category" class="form-label">Vehicle Category *</label>
            <select id="new_vehicle_category" name="new_vehicle_category" class="form-input bg-white text-xs" onchange="updateOfferVehicleSuggestions()">
              <option value="four_wheeler"  <?= $new_vehicle_category === 'four_wheeler' ? 'selected' : '' ?>>Four-wheeler</option>
              <option value="three_wheeler" <?= $new_vehicle_category === 'three_wheeler' ? 'selected' : '' ?>>Three-wheeler</option>
              <option value="two_wheeler"   <?= $new_vehicle_category === 'two_wheeler' ? 'selected' : '' ?>>Two-wheeler</option>
            </select>
            <?php if (isset($errors['new_vehicle_category'])): ?>
              <p class="form-error"><?= e($errors['new_vehicle_category']) ?></p>
            <?php endif; ?>
          </div>

          <div>
            <label for="new_vehicle_make" class="form-label">Make / Model (Search or type) *</label>
            <input type="text" id="new_vehicle_make" name="new_vehicle_make" list="offerVehicleCatalog"
                   value="<?= e($new_vehicle_make) ?>" placeholder="Search e.g. Swift, Bajaj RE, Activa..."
                   autocomplete="off" class="form-input text-xs" oninput="updateOfferVehicleSuggestions()">
            <datalist id="offerVehicleCatalog"></datalist>
            <?php if (isset($errors['new_vehicle_make'])): ?>
              <p class="form-error"><?= e($errors['new_vehicle_make']) ?></p>
            <?php endif; ?>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label for="new_vehicle_reg" class="form-label">Number Plate (Optional)</label>
            <input type="text" id="new_vehicle_reg" name="new_vehicle_reg" value="<?= e($new_vehicle_reg) ?>" placeholder="MP 09 AB 1234"
                   class="form-input text-xs">
          </div>
          <div>
            <label for="new_vehicle_color" class="form-label">Color (Optional)</label>
            <input type="text" id="new_vehicle_color" name="new_vehicle_color" value="<?= e($new_vehicle_color) ?>" placeholder="White / Silver"
                   class="form-input text-xs">
          </div>
        </div>
      </div>
    </div>

    <!-- Additional Notes -->
    <div class="pt-4 border-t border-[#E5DFD1]">
      <label for="notes" class="form-label">Trip Notes &amp; Pickup Landmark (Optional)</label>
      <textarea id="notes" name="notes" rows="3" placeholder="AC availability, luggage allowance, or exact boarding spot..."
                class="form-input"><?= e($notes) ?></textarea>
    </div>

    <!-- Submit Button Strip -->
    <div class="pt-4 flex items-center justify-end gap-3 border-t border-[#E5DFD1]">
      <a href="/my-rides.php" class="btn-secondary py-2.5 px-5 text-xs font-semibold">
        Cancel
      </a>
      <button type="submit" class="btn-primary py-3 px-7 text-xs uppercase tracking-wider">
        Publish Trip Listing
      </button>
    </div>
  </form>
  <?php endif; ?>
</div>

<script>
const offerVehicleCatalog = <?= json_encode($vehicle_catalog, JSON_UNESCAPED_UNICODE) ?>;

function toggleVehicleFields(val) {
  const section = document.getElementById('newVehicleSection');
  if (val === 'new') {
    section.classList.remove('hidden');
    updateOfferVehicleSuggestions();
  } else {
    section.classList.add('hidden');
  }
}

function updateOfferVehicleSuggestions() {
  const catSel = document.getElementById('new_vehicle_category');
  const input  = document.getElementById('new_vehicle_make');
  const list   = document.getElementById('offerVehicleCatalog');
  if (!catSel || !input || !list) return;

  const items = offerVehicleCatalog[catSel.value] || [];
  const q = input.value.trim().toLowerCase();
  list.innerHTML = '';

  items
    .filter(m => !q || m.toLowerCase().includes(q))
    .forEach(model => {
      const opt = document.createElement('option');
      opt.value = model;
      list.appendChild(opt);
    });
}

function setRoute(org, dest, price) {
  document.getElementById('origin').value = org;
  document.getElementById('destination').value = dest;
  document.getElementById('price_per_seat').value = price;
}

document.addEventListener('DOMContentLoaded', updateOfferVehicleSuggestions);
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
