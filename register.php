<?php
/**
 * register.php — New user registration
 * Roles available: passenger, driver (admin is NOT allowed via public form)
 * Includes required gender field and transaction-wrapped activity logging.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

redirect_if_logged_in();

$errors = [];
$old    = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $name     = trim($_POST['name']     ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $phone    = trim($_POST['phone']    ?? '');
    $gender   = $_POST['gender']        ?? '';
    $password = $_POST['password']      ?? '';
    $confirm  = $_POST['confirm']       ?? '';
    $role     = $_POST['role']          ?? '';

    $old = compact('name', 'email', 'phone', 'gender', 'role');

    // Server-side validation
    if ($name === '')                    $errors['name']     = 'Full name is required.';
    elseif (mb_strlen($name) > 120)      $errors['name']     = 'Name must be 120 characters or fewer.';

    if ($email === '')                   $errors['email']    = 'Email address is required.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL))
                                         $errors['email']    = 'Please enter a valid email address.';

    if ($phone !== '' && !preg_match('/^\+?[\d\s\-().]{7,20}$/', $phone))
                                         $errors['phone']    = 'Phone number format is invalid.';

    if (!in_array($gender, ['male', 'female', 'other'], true))
                                         $errors['gender']   = 'Please select your gender.';

    if ($password === '')                $errors['password'] = 'Password is required.';
    elseif (strlen($password) < 8)       $errors['password'] = 'Password must be at least 8 characters.';
    elseif (strlen($password) > 255)     $errors['password'] = 'Password is too long.';

    if ($confirm === '')                 $errors['confirm']  = 'Please confirm your password.';
    elseif ($password !== $confirm)      $errors['confirm']  = 'Passwords do not match.';

    if (!in_array($role, ['passenger', 'driver'], true))
                                         $errors['role']     = 'Please select a valid role.';

    if (empty($errors)) {
        try {
            $pdo = db();
            $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            if ($stmt->fetchColumn()) {
                $errors['email'] = 'An account with this email already exists.';
            } else {
                $pdo->beginTransaction();

                $hash = password_hash($password, PASSWORD_BCRYPT);
                $ins = $pdo->prepare(
                    'INSERT INTO users (name, email, phone, gender, password_hash, role)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $ins->execute([
                    $name,
                    $email,
                    $phone !== '' ? $phone : null,
                    $gender,
                    $hash,
                    $role,
                ]);
                $new_id = (int)$pdo->lastInsertId();

                log_activity(
                    $pdo,
                    $new_id,
                    $role,
                    'user_registered',
                    'user',
                    $new_id,
                    "New {$role} registered: {$name} ({$email})"
                );

                $pdo->commit();

                login_user([
                    'id'     => $new_id,
                    'name'   => $name,
                    'email'  => $email,
                    'role'   => $role,
                    'gender' => $gender,
                ]);

                flash_set('success', 'Welcome to RideShare, ' . $name . '! Your account has been created.');
                redirect('/dashboard.php');
            }
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[Register] Error: ' . $e->getMessage());
            $errors['general'] = 'Unable to create your account right now. Please try again.';
        }
    }
}

$page_title       = 'Create Account';
$page_description = 'Register for a free RideShare account as a passenger or driver.';
require_once __DIR__ . '/includes/header.php';
?>

<div class="min-h-screen bg-[#FAF6EE] flex items-center justify-center py-12 px-4">
  <div class="w-full max-w-lg">

    <!-- Logo / heading -->
    <div class="text-center mb-8">
      <a href="/index.php" class="inline-flex items-center gap-2.5 font-extrabold text-2xl text-[#0B2E25] font-['Sora'] mb-4">
        <img src="/assets/images/logo-mark.svg" alt="RideShare" class="w-9 h-9">
        <span>Ride<span class="text-[#FF6B4A]">Share</span><span class="text-[#FFC531]">.</span></span>
      </a>
      <h1 class="text-3xl font-extrabold text-[#0B2E25] font-['Sora']">Create your account</h1>
      <p class="text-[#4A5A54] mt-2 text-sm">Join commuters sharing rides across daily Indian corridors</p>
    </div>

    <div class="card p-6 sm:p-8">

      <?php if (isset($errors['general'])): ?>
        <div class="bg-[#FEE2E2] border border-[#FECACA] text-[#991B1B] p-4 rounded-xl mb-6 text-sm" role="alert">
          <p class="font-medium"><?= e($errors['general']) ?></p>
        </div>
      <?php endif; ?>

      <form method="POST" action="/register.php" novalidate>
        <?php csrf_field(); ?>

        <!-- Full Name -->
        <div class="form-group">
          <label for="name" class="form-label">Full Name <span class="text-red-500">*</span></label>
          <input type="text" id="name" name="name" class="form-input"
                 value="<?= e($old['name'] ?? '') ?>"
                 placeholder="e.g. Ravi Kumar"
                 autocomplete="name" required maxlength="120">
          <?php if (isset($errors['name'])): ?>
            <p class="form-error"><?= e($errors['name']) ?></p>
          <?php endif; ?>
        </div>

        <!-- Email -->
        <div class="form-group">
          <label for="email" class="form-label">Email Address <span class="text-red-500">*</span></label>
          <input type="email" id="email" name="email" class="form-input"
                 value="<?= e($old['email'] ?? '') ?>"
                 placeholder="you@example.com"
                 autocomplete="email" required maxlength="255">
          <?php if (isset($errors['email'])): ?>
            <p class="form-error"><?= e($errors['email']) ?></p>
          <?php endif; ?>
        </div>

        <!-- Phone & Gender -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div class="form-group">
            <label for="phone" class="form-label">
              Phone Number
              <span class="text-[#7A8D86] font-normal lowercase">(optional)</span>
            </label>
            <input type="tel" id="phone" name="phone" class="form-input"
                   value="<?= e($old['phone'] ?? '') ?>"
                   placeholder="+91 98765 43210"
                   autocomplete="tel" maxlength="20">
            <?php if (isset($errors['phone'])): ?>
              <p class="form-error"><?= e($errors['phone']) ?></p>
            <?php endif; ?>
          </div>

          <div class="form-group">
            <label for="gender" class="form-label">Gender <span class="text-red-500">*</span></label>
            <select id="gender" name="gender" class="form-input bg-white" required>
              <option value="">-- Select Gender --</option>
              <option value="male"   <?= (($old['gender'] ?? '') === 'male') ? 'selected' : '' ?>>Male</option>
              <option value="female" <?= (($old['gender'] ?? '') === 'female') ? 'selected' : '' ?>>Female</option>
              <option value="other"  <?= (($old['gender'] ?? '') === 'other') ? 'selected' : '' ?>>Other</option>
            </select>
            <?php if (isset($errors['gender'])): ?>
              <p class="form-error"><?= e($errors['gender']) ?></p>
            <?php endif; ?>
          </div>
        </div>

        <!-- Password -->
        <div class="form-group">
          <label for="password" class="form-label">Password <span class="text-red-500">*</span></label>
          <div class="relative">
            <input type="password" id="password" name="password" class="form-input pr-10"
                   placeholder="Minimum 8 characters"
                   autocomplete="new-password" required minlength="8">
            <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-[#7A8D86] hover:text-[#0F3D2E]"
                    data-toggle-password="password" aria-label="Toggle password visibility">
              <svg class="eye-icon w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
              </svg>
              <svg class="eye-off-icon w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
              </svg>
            </button>
          </div>
          <?php if (isset($errors['password'])): ?>
            <p class="form-error"><?= e($errors['password']) ?></p>
          <?php endif; ?>
        </div>

        <!-- Confirm Password -->
        <div class="form-group">
          <label for="confirm" class="form-label">Confirm Password <span class="text-red-500">*</span></label>
          <div class="relative">
            <input type="password" id="confirm" name="confirm" class="form-input pr-10"
                   placeholder="Repeat your password"
                   autocomplete="new-password" required>
            <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-[#7A8D86] hover:text-[#0F3D2E]"
                    data-toggle-password="confirm" aria-label="Toggle confirm password visibility">
              <svg class="eye-icon w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
              </svg>
              <svg class="eye-off-icon w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
              </svg>
            </button>
          </div>
          <?php if (isset($errors['confirm'])): ?>
            <p class="form-error"><?= e($errors['confirm']) ?></p>
          <?php endif; ?>
        </div>

        <!-- Role -->
        <div class="form-group">
          <fieldset>
            <legend class="form-label">I want to <span class="text-red-500">*</span></legend>
            <div class="grid grid-cols-2 gap-3 mt-1">
              <label for="role_passenger"
                     class="role-card flex flex-col items-center gap-2 p-4 rounded-xl border-2 cursor-pointer transition-all duration-150
                            <?= (($old['role'] ?? 'passenger') === 'passenger') ? 'border-[#0F3D2E] bg-[#FAF6EE]' : 'border-[#E5DFD1] hover:border-[#0F3D2E]' ?>">
                <input type="radio" id="role_passenger" name="role" value="passenger" class="sr-only"
                       <?= (($old['role'] ?? 'passenger') === 'passenger') ? 'checked' : '' ?>>
                <svg class="w-8 h-8 text-[#0F3D2E]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                </svg>
                <span class="font-bold text-[#0B2E25] text-sm font-['Sora']">Passenger</span>
                <span class="text-xs text-[#4A5A54] text-center">Find &amp; book rides</span>
              </label>
              <label for="role_driver"
                     class="role-card flex flex-col items-center gap-2 p-4 rounded-xl border-2 cursor-pointer transition-all duration-150
                            <?= (($old['role'] ?? '') === 'driver') ? 'border-[#0F3D2E] bg-[#FAF6EE]' : 'border-[#E5DFD1] hover:border-[#0F3D2E]' ?>">
                <input type="radio" id="role_driver" name="role" value="driver" class="sr-only"
                       <?= (($old['role'] ?? '') === 'driver') ? 'checked' : '' ?>>
                <svg class="w-8 h-8 text-[#FF6B4A]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 13l1-4h16l1 4M5 13v5h14v-5M1 17h22M9 17v2m6-2v2"/>
                </svg>
                <span class="font-bold text-[#0B2E25] text-sm font-['Sora']">Driver</span>
                <span class="text-xs text-[#4A5A54] text-center">Offer rides &amp; share fuel</span>
              </label>
            </div>
          </fieldset>
          <?php if (isset($errors['role'])): ?>
            <p class="form-error mt-2"><?= e($errors['role']) ?></p>
          <?php endif; ?>
        </div>

        <button type="submit" id="registerBtn" class="btn-primary w-full mt-2 py-3 text-xs uppercase tracking-wider">
          Create Account
        </button>

        <p class="text-center text-sm text-[#4A5A54] mt-5">
          Already have an account?
          <a href="/login.php" class="text-[#0F3D2E] font-bold hover:underline">Sign in</a>
        </p>
      </form>
    </div>

  </div>
</div>

<script>
  document.querySelectorAll('.role-card input[type="radio"]').forEach(radio => {
    radio.addEventListener('change', () => {
      document.querySelectorAll('.role-card').forEach(card => {
        const isSelected = card.querySelector('input').checked;
        card.classList.toggle('border-[#0F3D2E]', isSelected);
        card.classList.toggle('bg-[#FAF6EE]', isSelected);
        card.classList.toggle('border-[#E5DFD1]', !isSelected);
      });
    });
  });

  const pw  = document.getElementById('password');
  const cpw = document.getElementById('confirm');
  if (pw && cpw) {
    cpw.addEventListener('input', () => {
      cpw.setCustomValidity(cpw.value !== pw.value ? 'Passwords do not match.' : '');
    });
  }
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
