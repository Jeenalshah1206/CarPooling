<?php
/**
 * profile.php — View and update user profile, gender, password, and vehicles (for drivers)
 * Includes vehicle category selector and searchable Indian vehicle catalog.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();

$pdo = db();
$user_id = current_user_id();
$vehicle_catalog = require __DIR__ . '/includes/vehicle_catalog.php';

// Fetch current user details
$stmt = $pdo->prepare("SELECT id, name, email, phone, gender, role, status, created_at FROM users WHERE id = :id");
$stmt->execute([':id' => $user_id]);
$user = $stmt->fetch();

if (!$user) {
    flash_set('error', 'User account not found.');
    redirect('/logout.php');
}

$profile_errors = [];
$pw_errors = [];
$vehicle_errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();
    $form_action = $_POST['form_action'] ?? '';

    // 1. Update Profile Info (including gender)
    if ($form_action === 'update_profile') {
        $name   = trim($_POST['name'] ?? '');
        $phone  = trim($_POST['phone'] ?? '');
        $gender = $_POST['gender'] ?? '';

        if (empty($name)) {
            $profile_errors['name'] = 'Name cannot be empty.';
        } elseif (mb_strlen($name) > 120) {
            $profile_errors['name'] = 'Name cannot exceed 120 characters.';
        }

        if (!empty($phone) && mb_strlen($phone) > 30) {
            $profile_errors['phone'] = 'Phone number cannot exceed 30 characters.';
        }

        if ($gender !== '' && !in_array($gender, ['male', 'female', 'other'], true)) {
            $profile_errors['gender'] = 'Please select a valid gender option.';
        }

        if (empty($profile_errors)) {
            try {
                $upd = $pdo->prepare("UPDATE users SET name = :name, phone = :phone, gender = :gender WHERE id = :id");
                $upd->execute([
                    ':name'   => $name,
                    ':phone'  => $phone !== '' ? $phone : null,
                    ':gender' => $gender !== '' ? $gender : null,
                    ':id'     => $user_id,
                ]);

                $_SESSION['user_name']   = $name;
                $_SESSION['user_gender'] = $gender !== '' ? $gender : null;
                flash_set('success', 'Your profile details have been updated.');
                redirect('/profile.php');
            } catch (Throwable $e) {
                error_log('[Profile] Update error: ' . $e->getMessage());
                $profile_errors['general'] = 'Failed to update profile. Please try again.';
            }
        }
    }

    // 2. Change Password
    elseif ($form_action === 'change_password') {
        $current_pw = $_POST['current_password'] ?? '';
        $new_pw     = $_POST['new_password'] ?? '';
        $confirm_pw = $_POST['confirm_password'] ?? '';

        try {
            $hash_stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = :id");
            $hash_stmt->execute([':id' => $user_id]);
            $curr_hash = $hash_stmt->fetchColumn();

            if (empty($current_pw)) {
                $pw_errors['current_password'] = 'Please enter your current password.';
            } elseif (!password_verify($current_pw, (string)$curr_hash)) {
                $pw_errors['current_password'] = 'Current password is incorrect.';
            }

            if (mb_strlen($new_pw) < 8) {
                $pw_errors['new_password'] = 'New password must be at least 8 characters.';
            } elseif ($new_pw !== $confirm_pw) {
                $pw_errors['confirm_password'] = 'New passwords do not match.';
            }

            if (empty($pw_errors)) {
                $new_hash = password_hash($new_pw, PASSWORD_DEFAULT);
                $upd = $pdo->prepare("UPDATE users SET password_hash = :hash WHERE id = :id");
                $upd->execute([':hash' => $new_hash, ':id' => $user_id]);

                flash_set('success', 'Your password has been changed successfully.');
                redirect('/profile.php');
            }
        } catch (Throwable $e) {
            error_log('[Profile] Password update error: ' . $e->getMessage());
            $pw_errors['current_password'] = 'Unable to update password right now.';
        }
    }

    // 3. Add Vehicle (Drivers only)
    elseif ($form_action === 'add_vehicle' && $user['role'] === 'driver') {
        $category   = $_POST['vehicle_category'] ?? 'four_wheeler';
        $make_model = trim($_POST['make_model'] ?? '');
        $reg_num    = trim($_POST['registration_number'] ?? '');
        $color      = trim($_POST['color'] ?? '');
        $capacity   = (int)($_POST['seat_capacity'] ?? 4);

        if (!in_array($category, ['two_wheeler', 'three_wheeler', 'four_wheeler'], true)) {
            $vehicle_errors['vehicle_category'] = 'Please select a valid vehicle category.';
        }
        if (empty($make_model)) {
            $vehicle_errors['make_model'] = 'Vehicle make and model is required.';
        } elseif (mb_strlen($make_model) > 120) {
            $vehicle_errors['make_model'] = 'Vehicle model must not exceed 120 characters.';
        }
        if ($capacity < 1 || $capacity > 20) {
            $vehicle_errors['seat_capacity'] = 'Capacity must be between 1 and 20.';
        }

        if (empty($vehicle_errors)) {
            try {
                $pdo->beginTransaction();

                $v_ins = $pdo->prepare("
                    INSERT INTO vehicles (driver_id, vehicle_category, make_model, registration_number, color, seat_capacity, created_at)
                    VALUES (:did, :cat, :mm, :rn, :cl, :sc, NOW())
                ");
                $v_ins->execute([
                    ':did' => $user_id,
                    ':cat' => $category,
                    ':mm'  => $make_model,
                    ':rn'  => $reg_num !== '' ? $reg_num : null,
                    ':cl'  => $color !== '' ? $color : null,
                    ':sc'  => $capacity,
                ]);
                $vid = (int)$pdo->lastInsertId();

                $catLabel = vehicle_category_label($category);
                log_activity(
                    $pdo,
                    $user_id,
                    'driver',
                    'vehicle_added',
                    'vehicle',
                    $vid,
                    "Driver {$user['name']} added {$catLabel}: {$make_model}"
                );

                $pdo->commit();
                flash_set('success', 'Vehicle added to your account.');
                redirect('/profile.php');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[Profile] Add vehicle error: ' . $e->getMessage());
                $vehicle_errors['general'] = 'Could not add vehicle. Registration number may already exist.';
            }
        }
    }

    // 4. Delete Vehicle (Drivers only)
    elseif ($form_action === 'delete_vehicle' && $user['role'] === 'driver') {
        $vid = (int)($_POST['vehicle_id'] ?? 0);
        if ($vid > 0) {
            try {
                $pdo->beginTransaction();

                $v_get = $pdo->prepare("SELECT id, make_model FROM vehicles WHERE id = :vid AND driver_id = :did FOR UPDATE");
                $v_get->execute([':vid' => $vid, ':did' => $user_id]);
                $veh = $v_get->fetch();

                if ($veh) {
                    $v_del = $pdo->prepare("DELETE FROM vehicles WHERE id = :vid AND driver_id = :did");
                    $v_del->execute([':vid' => $vid, ':did' => $user_id]);

                    log_activity(
                        $pdo,
                        $user_id,
                        'driver',
                        'vehicle_deleted',
                        'vehicle',
                        $vid,
                        "Driver {$user['name']} deleted vehicle #{$vid} ({$veh['make_model']})"
                    );
                    $pdo->commit();
                    flash_set('success', 'Vehicle removed from your account.');
                } else {
                    $pdo->rollBack();
                    flash_set('error', 'Vehicle not found or not owned by you.');
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[Profile] Delete vehicle error: ' . $e->getMessage());
                flash_set('error', 'Could not delete vehicle right now.');
            }
            redirect('/profile.php');
        }
    }
}

$vehicles = [];
if ($user['role'] === 'driver') {
    $v_stmt = $pdo->prepare("SELECT * FROM vehicles WHERE driver_id = :did ORDER BY id DESC");
    $v_stmt->execute([':did' => $user_id]);
    $vehicles = $v_stmt->fetchAll();
}

$page_title = 'My Profile';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-container max-w-4xl">
  <div class="mb-8">
    <span class="text-xs font-bold uppercase tracking-wider text-[#FF6B4A] font-['Sora']">Account Preferences</span>
    <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0B2E25] font-['Sora'] mt-1">Account Profile</h1>
    <p class="text-[#4A5A54] text-sm mt-1">Manage your personal details, gender preference eligibility, security password, and registered vehicles.</p>
  </div>

  <?php render_flash(); ?>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

    <!-- User Quick Card -->
    <div>
      <div class="card text-center">
        <div class="w-20 h-20 rounded-2xl bg-[#0F3D2E] text-[#FAF6EE] font-extrabold text-2xl font-['Sora'] flex items-center justify-center mx-auto mb-4 shadow-sm">
          <?= mb_substr($user['name'], 0, 1) ?>
        </div>
        <h2 class="font-bold text-lg text-[#0B2E25] font-['Sora']"><?= e($user['name']) ?></h2>
        <p class="text-xs text-[#4A5A54] mb-3"><?= e($user['email']) ?></p>

        <div class="inline-flex items-center gap-1.5 mb-4">
          <?= render_badge($user['role']) ?>
          <?= render_badge($user['status']) ?>
        </div>

        <div class="pt-4 border-t border-[#E5DFD1] text-xs text-[#4A5A54] text-left space-y-2">
          <p><strong>Gender:</strong> <span class="capitalize"><?= e($user['gender'] ?? 'Not set') ?></span></p>
          <p><strong>Member since:</strong> <?= date('F j, Y', strtotime($user['created_at'])) ?></p>
          <p><strong>User ID:</strong> #<?= (int)$user['id'] ?></p>
        </div>
      </div>
    </div>

    <!-- Forms Section -->
    <div class="lg:col-span-2 space-y-8">

      <!-- 1. Personal Details -->
      <div class="card p-6 sm:p-8">
        <h3 class="text-lg font-bold text-[#0B2E25] font-['Sora'] mb-4">Personal Details</h3>

        <?php if (isset($profile_errors['general'])): ?>
          <div class="mb-4 p-3 rounded-xl bg-[#FEE2E2] border border-[#FECACA] text-[#991B1B] text-xs">
            <?= e($profile_errors['general']) ?>
          </div>
        <?php endif; ?>

        <form action="/profile.php" method="POST" class="space-y-4">
          <?= csrf_field() ?>
          <input type="hidden" name="form_action" value="update_profile">

          <div>
            <label for="name" class="form-label">Full Name *</label>
            <input type="text" id="name" name="name" value="<?= e($user['name']) ?>" required class="form-input">
            <?php if (isset($profile_errors['name'])): ?>
              <p class="form-error"><?= e($profile_errors['name']) ?></p>
            <?php endif; ?>
          </div>

          <div>
            <label for="email_display" class="form-label">Email Address</label>
            <input type="email" id="email_display" value="<?= e($user['email']) ?>" disabled
                   class="form-input bg-[#FAF6EE] text-[#7A8D86] cursor-not-allowed">
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label for="phone" class="form-label">Phone Number (Optional)</label>
              <input type="tel" id="phone" name="phone" value="<?= e($user['phone'] ?? '') ?>" placeholder="+91 98765 43210"
                     class="form-input">
              <?php if (isset($profile_errors['phone'])): ?>
                <p class="form-error"><?= e($profile_errors['phone']) ?></p>
              <?php endif; ?>
            </div>

            <div>
              <label for="gender" class="form-label">Gender</label>
              <select id="gender" name="gender" class="form-input bg-white">
                <option value="">-- Not specified --</option>
                <option value="male"   <?= ($user['gender'] ?? '') === 'male' ? 'selected' : '' ?>>Male</option>
                <option value="female" <?= ($user['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Female</option>
                <option value="other"  <?= ($user['gender'] ?? '') === 'other' ? 'selected' : '' ?>>Other</option>
              </select>
              <p class="text-[11px] text-[#7A8D86] mt-1">Required when booking gender-restricted rides.</p>
              <?php if (isset($profile_errors['gender'])): ?>
                <p class="form-error"><?= e($profile_errors['gender']) ?></p>
              <?php endif; ?>
            </div>
          </div>

          <div class="pt-2 text-right">
            <button type="submit" class="btn-primary py-2.5 px-5 text-xs uppercase tracking-wider">
              Save Changes
            </button>
          </div>
        </form>
      </div>

      <!-- 2. Manage Vehicles (Drivers only) -->
      <?php if ($user['role'] === 'driver'): ?>
        <div class="card p-6 sm:p-8">
          <div class="flex items-center justify-between mb-4">
            <h3 class="text-lg font-bold text-[#0B2E25] font-['Sora']">Registered Vehicles</h3>
            <span class="text-xs font-semibold text-[#4A5A54]"><?= count($vehicles) ?> registered</span>
          </div>

          <?php if (isset($vehicle_errors['general'])): ?>
            <div class="mb-4 p-3 rounded-xl bg-[#FEE2E2] border border-[#FECACA] text-[#991B1B] text-xs">
              <?= e($vehicle_errors['general']) ?>
            </div>
          <?php endif; ?>

          <?php if (!empty($vehicles)): ?>
            <div class="divide-y divide-[#E5DFD1] mb-6">
              <?php foreach ($vehicles as $v): ?>
                <div class="py-3.5 flex items-center justify-between gap-4">
                  <div>
                    <div class="flex items-center gap-2 flex-wrap">
                      <span class="px-2 py-0.5 rounded bg-[#FFF6DB] text-[#0F3D2E] border border-[#FFE699] text-[10px] font-bold uppercase font-['Sora']">
                        <?= e(vehicle_category_label($v['vehicle_category'] ?? 'four_wheeler')) ?>
                      </span>
                      <h4 class="font-bold text-[#0B2E25] text-sm font-['Sora']">
                        <?= e(vehicle_category_label($v['vehicle_category'] ?? 'four_wheeler')) ?> &mdash; <?= e($v['make_model']) ?>
                      </h4>
                    </div>
                    <p class="text-xs text-[#4A5A54] mt-1">
                      <?= $v['registration_number'] ? e($v['registration_number']) : 'No Reg Number' ?>
                      <?= $v['color'] ? ' · ' . e($v['color']) : '' ?>
                      · Capacity: <?= (int)$v['seat_capacity'] ?> seats
                    </p>
                  </div>
                  <form action="/profile.php" method="POST" onsubmit="return confirm('Remove this vehicle?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_action" value="delete_vehicle">
                    <input type="hidden" name="vehicle_id" value="<?= $v['id'] ?>">
                    <button type="submit" class="text-xs text-red-600 hover:text-red-700 font-semibold px-2.5 py-1 rounded-lg hover:bg-red-50">
                      Delete
                    </button>
                  </form>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <!-- Add Vehicle Inline Form with Searchable Catalog -->
          <div class="p-5 rounded-2xl bg-[#FAF6EE] border border-[#E5DFD1]">
            <h4 class="text-xs font-bold text-[#0F3D2E] uppercase tracking-wider font-['Sora'] mb-3">+ Register a Vehicle</h4>
            <form action="/profile.php" method="POST" class="space-y-3">
              <?= csrf_field() ?>
              <input type="hidden" name="form_action" value="add_vehicle">

              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label for="profile_vehicle_category" class="form-label">Vehicle Category *</label>
                  <select id="profile_vehicle_category" name="vehicle_category" class="form-input bg-white text-xs"
                          onchange="updateProfileVehicleSuggestions()">
                    <option value="four_wheeler">Four-wheeler</option>
                    <option value="three_wheeler">Three-wheeler</option>
                    <option value="two_wheeler">Two-wheeler</option>
                  </select>
                  <?php if (isset($vehicle_errors['vehicle_category'])): ?>
                    <p class="form-error"><?= e($vehicle_errors['vehicle_category']) ?></p>
                  <?php endif; ?>
                </div>

                <div>
                  <label for="profile_make_model" class="form-label">Make &amp; Model (Search or type) *</label>
                  <input type="text" id="profile_make_model" name="make_model" list="profileVehicleCatalog"
                         placeholder="Type e.g. Swift, Activa, Bajaj RE..." required autocomplete="off"
                         class="form-input text-xs" oninput="updateProfileVehicleSuggestions()">
                  <datalist id="profileVehicleCatalog"></datalist>
                  <?php if (isset($vehicle_errors['make_model'])): ?>
                    <p class="form-error"><?= e($vehicle_errors['make_model']) ?></p>
                  <?php endif; ?>
                </div>
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                  <label for="profile_reg" class="form-label">Registration Plate</label>
                  <input type="text" id="profile_reg" name="registration_number" placeholder="MP 09 AB 1234"
                         class="form-input text-xs">
                </div>
                <div>
                  <label for="profile_color" class="form-label">Color</label>
                  <input type="text" id="profile_color" name="color" placeholder="White / Silver"
                         class="form-input text-xs">
                </div>
                <div>
                  <label for="profile_cap" class="form-label">Seat Capacity</label>
                  <input type="number" id="profile_cap" name="seat_capacity" min="1" max="20" value="4"
                         class="form-input text-xs">
                </div>
              </div>

              <div class="pt-2 text-right">
                <button type="submit" class="btn-primary py-2 px-5 text-xs uppercase tracking-wider">
                  Add Vehicle
                </button>
              </div>
            </form>
          </div>
        </div>
      <?php endif; ?>

      <!-- 3. Change Password -->
      <div class="card p-6 sm:p-8">
        <h3 class="text-lg font-bold text-[#0B2E25] font-['Sora'] mb-4">Security &amp; Password</h3>

        <form action="/profile.php" method="POST" class="space-y-4">
          <?= csrf_field() ?>
          <input type="hidden" name="form_action" value="change_password">

          <div>
            <label for="current_password" class="form-label">Current Password *</label>
            <input type="password" id="current_password" name="current_password" required class="form-input">
            <?php if (isset($pw_errors['current_password'])): ?>
              <p class="form-error"><?= e($pw_errors['current_password']) ?></p>
            <?php endif; ?>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label for="new_password" class="form-label">New Password *</label>
              <input type="password" id="new_password" name="new_password" required minlength="8" class="form-input">
              <?php if (isset($pw_errors['new_password'])): ?>
                <p class="form-error"><?= e($pw_errors['new_password']) ?></p>
              <?php endif; ?>
            </div>

            <div>
              <label for="confirm_password" class="form-label">Confirm New Password *</label>
              <input type="password" id="confirm_password" name="confirm_password" required minlength="8" class="form-input">
              <?php if (isset($pw_errors['confirm_password'])): ?>
                <p class="form-error"><?= e($pw_errors['confirm_password']) ?></p>
              <?php endif; ?>
            </div>
          </div>

          <div class="pt-2 text-right">
            <button type="submit" class="btn-pine py-2.5 px-5 text-xs uppercase tracking-wider">
              Update Password
            </button>
          </div>
        </form>
      </div>

    </div>
  </div>
</div>

<?php if ($user['role'] === 'driver'): ?>
<script>
const vehicleCatalog = <?= json_encode($vehicle_catalog, JSON_UNESCAPED_UNICODE) ?>;

function updateProfileVehicleSuggestions() {
  const catSel = document.getElementById('profile_vehicle_category');
  const input  = document.getElementById('profile_make_model');
  const list   = document.getElementById('profileVehicleCatalog');
  if (!catSel || !input || !list) return;

  const items = vehicleCatalog[catSel.value] || [];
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
document.addEventListener('DOMContentLoaded', updateProfileVehicleSuggestions);
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
