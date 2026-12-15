<?php
/**
 * Authentication and authorisation helpers.
 * Always include after session_start() (or after csrf.php which starts it).
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ---------- Identity helpers ----------

/** Return true if a user is logged in. */
function is_logged_in(): bool {
    return !empty($_SESSION['user_id']);
}

/** Return the current user's ID, or null. */
function current_user_id(): ?int {
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

/** Return the current user's role string, or null. */
function current_role(): ?string {
    return $_SESSION['user_role'] ?? null;
}

/** Return true if the current user has the given role. */
function has_role(string $role): bool {
    return ($_SESSION['user_role'] ?? '') === $role;
}

function is_passenger(): bool { return has_role('passenger'); }
function is_driver():    bool { return has_role('driver');    }
function is_admin():     bool { return has_role('admin');     }

/**
 * Re-read role, name, email, gender, and status from DB for logged-in users.
 * Prevents stale session role/suspension after admin action.
 */
function sync_session_user(): void {
    static $synced = false;
    if ($synced || !is_logged_in() || !function_exists('db')) {
        return;
    }
    $synced = true;

    try {
        $stmt = db()->prepare('SELECT id, name, email, role, status, gender FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([current_user_id()]);
        $user = $stmt->fetch();

        if (!$user || $user['status'] !== 'active') {
            logout_user();
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
            $_SESSION['flash'] = [
                'type'    => 'error',
                'message' => 'Your account has been suspended or is no longer active.',
            ];
            if (PHP_SAPI !== 'cli' && !headers_sent()) {
                header('Location: /login.php');
                exit;
            }
            return;
        }

        $_SESSION['user_name']   = $user['name'];
        $_SESSION['user_email']  = $user['email'];
        $_SESSION['user_role']   = $user['role'];
        $_SESSION['user_gender'] = $user['gender'] ?? null;
    } catch (Throwable $e) {
        error_log('[Auth] Session sync failed: ' . $e->getMessage());
    }
}

// ---------- Enforcement helpers ----------

/**
 * Redirect to login if the user is not authenticated.
 * Syncs live DB status/role before enforcing role checks.
 * Optionally require a specific role; returns 403 on role mismatch.
 */
function require_login(string $required_role = ''): void {
    sync_session_user();

    if (!is_logged_in()) {
        header('Location: /login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? ''));
        exit;
    }
    if ($required_role !== '' && !has_role($required_role)) {
        http_response_code(403);
        include __DIR__ . '/../includes/header.php';
        echo '<div class="max-w-3xl mx-auto px-4 py-20 flex items-center justify-center">
                <div class="card text-center max-w-md w-full p-8">
                  <h1 class="text-3xl font-extrabold text-red-600 mb-2">403 — Forbidden</h1>
                  <p class="text-sm text-[#4A5A54]">You do not have permission to access this page.</p>
                  <a href="/dashboard.php" class="btn-primary mt-6 inline-flex">Return to dashboard</a>
                </div>
              </div>';
        include __DIR__ . '/../includes/footer.php';
        exit;
    }
}

/** Alias: require admin role. */
function require_admin(): void {
    require_login('admin');
}

/** Redirect to dashboard if already logged in (use on login/register pages). */
function redirect_if_logged_in(): void {
    sync_session_user();
    if (is_logged_in()) {
        header('Location: /dashboard.php');
        exit;
    }
}

// ---------- Session management ----------

/**
 * Log a user in: store identity in session and regenerate session ID.
 */
function login_user(array $user): void {
    session_regenerate_id(true);
    $_SESSION['user_id']     = (int)$user['id'];
    $_SESSION['user_name']   = $user['name'];
    $_SESSION['user_email']  = $user['email'];
    $_SESSION['user_role']   = $user['role'];
    $_SESSION['user_gender'] = $user['gender'] ?? null;
}

/** Destroy the session completely. */
function logout_user(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
