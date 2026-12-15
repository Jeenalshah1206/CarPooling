<?php
/**
 * login.php — User authentication
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

redirect_if_logged_in();

$errors  = [];
$old_email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $email    = strtolower(trim($_POST['email']    ?? ''));
    $password = $_POST['password'] ?? '';
    $old_email = $email;

    // ── Validate inputs ────────────────────────────────────────
    if ($email === '') {
        $errors['email'] = 'Email address is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    if ($password === '') {
        $errors['password'] = 'Password is required.';
    }

    // ── Authenticate ───────────────────────────────────────────
    if (empty($errors)) {
        try {
            $stmt = db()->prepare(
                'SELECT id, name, email, gender, password_hash, role, status
                   FROM users
                  WHERE email = ?
                  LIMIT 1'
            );
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password_hash'])) {
                $errors['general'] = 'Invalid email or password.';
            } elseif ($user['status'] === 'suspended') {
                $errors['general'] = 'Your account has been suspended. Please contact support.';
            } else {
                login_user($user);
                flash_set('success', 'Welcome back, ' . $user['name'] . '!');

                $next = $_GET['next'] ?? '/dashboard.php';
                if (!str_starts_with($next, '/') || str_starts_with($next, '//')) {
                    $next = '/dashboard.php';
                }
                redirect($next);
            }
        } catch (Throwable $e) {
            error_log('[Login] Auth error: ' . $e->getMessage());
            $errors['general'] = 'Unable to sign in right now. Please try again.';
        }
    }
}

$page_title       = 'Sign In';
$page_description = 'Sign in to your RideShare account to find and manage rides.';
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

<div class="min-h-screen bg-[#FAF6EE] flex items-center justify-center py-12 px-4">
  <div class="w-full max-w-md">

    <!-- Heading -->
    <div class="text-center mb-8">
      <a href="/index.php" class="inline-flex items-center gap-2.5 text-[#0B2E25] font-extrabold text-2xl font-['Sora'] mb-4">
        <img src="/assets/images/logo-mark.svg" alt="RideShare" class="w-9 h-9">
        <span>Ride<span class="text-[#FF6B4A]">Share</span><span class="text-[#FFC531]">.</span></span>
      </a>
      <h1 class="text-3xl font-extrabold text-[#0B2E25] font-['Sora']">Welcome back</h1>
      <p class="text-[#4A5A54] mt-2 text-sm">Sign in to continue your journey</p>
    </div>

    <!-- Card -->
    <div class="card">

      <?php if (isset($errors['general'])): ?>
        <div class="bg-red-50 border-l-4 border-red-400 text-red-800 p-4 rounded mb-6" role="alert">
          <p><?= e($errors['general']) ?></p>
        </div>
      <?php endif; ?>

      <form method="POST" action="/login.php" novalidate>
        <?php csrf_field(); ?>

        <!-- Email -->
        <div class="form-group">
          <label for="email" class="form-label">Email Address</label>
          <input type="email" id="email" name="email" class="form-input"
                 value="<?= e($old_email) ?>"
                 placeholder="you@example.com"
                 autocomplete="email" required>
          <?php if (isset($errors['email'])): ?>
            <p class="form-error"><?= e($errors['email']) ?></p>
          <?php endif; ?>
        </div>

        <!-- Password -->
        <div class="form-group">
          <div class="flex justify-between items-center mb-1">
            <label for="password" class="form-label mb-0">Password</label>
          </div>
          <div class="relative">
            <input type="password" id="password" name="password" class="form-input pr-10"
                   placeholder="Your password"
                   autocomplete="current-password" required>
            <button type="button"
                    class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
                    data-toggle-password="password" aria-label="Toggle password visibility">
              <svg class="eye-icon w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7
                     -1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
              </svg>
              <svg class="eye-off-icon w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7
                     a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243
                     M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29
                     m7.532 7.532l3.29 3.29M3 3l3.59 3.59
                     m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7
                     a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
              </svg>
            </button>
          </div>
          <?php if (isset($errors['password'])): ?>
            <p class="form-error"><?= e($errors['password']) ?></p>
          <?php endif; ?>
        </div>

        <!-- Submit -->
        <button type="submit" id="loginBtn" class="btn-primary w-full py-3 mt-2">
          Sign In
        </button>

        <p class="text-center text-sm text-gray-500 mt-5">
          Don&rsquo;t have an account?
          <a href="/register.php" class="text-blue-600 font-medium hover:underline">Create one</a>
        </p>
      </form>
    </div>

    <!-- Info -->
    <div class="mt-6 text-center">
      <div class="inline-flex items-center gap-2 text-xs text-gray-400">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
        </svg>
        Secured with bcrypt password hashing
      </div>
    </div>

  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
