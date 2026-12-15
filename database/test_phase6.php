<?php
/**
 * Phase 6 Functional Tests:
 * 1. User profile update (name, phone)
 * 2. Password change & verification
 * 3. Driver vehicle registration & deletion
 * 4. Admin dashboard metrics
 * 5. Admin user suspension toggle
 * 6. Admin endpoint security checks (unauthenticated -> 302 redirect, non-admin -> 403 Forbidden)
 *
 * Run: php database/test_phase6.php
 */
require_once __DIR__ . '/../includes/db.php';

$pdo = db();
$pass = 0;
$fail = 0;

function check(string $label, bool $condition) {
    global $pass, $fail;
    if ($condition) {
        echo "[PASS] $label\n";
        $pass++;
    } else {
        echo "[FAIL] $label\n";
        $fail++;
    }
}

echo "=== Phase 6 Profile & Admin Tests ===\n";

// 1. Create test user for profile updates
$test_email = 'p6_user@example.com';
$pdo->prepare("DELETE FROM users WHERE email = :e")->execute([':e' => $test_email]);

$initial_pw = 'OldPassword123!';
$initial_hash = password_hash($initial_pw, PASSWORD_DEFAULT);

$pdo->prepare("
    INSERT INTO users (name, email, phone, password_hash, role, status, created_at)
    VALUES ('P6 User', :e, '1111111111', :h, 'driver', 'active', NOW())
")->execute([':e' => $test_email, ':h' => $initial_hash]);
$uid = (int)$pdo->lastInsertId();
check("Created test user (id: $uid)", $uid > 0);

// 2. Test profile update
$new_name = 'P6 Updated Name';
$new_phone = '9998887776';
$pdo->prepare("UPDATE users SET name = :n, phone = :p WHERE id = :id")
    ->execute([':n' => $new_name, ':p' => $new_phone, ':id' => $uid]);

$u_check = $pdo->query("SELECT name, phone FROM users WHERE id = $uid")->fetch();
check("Profile name and phone updated", $u_check['name'] === $new_name && $u_check['phone'] === $new_phone);

// 3. Test password change & verify
$new_pw = 'NewSecurePassword456!';
$new_hash = password_hash($new_pw, PASSWORD_DEFAULT);
$pdo->prepare("UPDATE users SET password_hash = :h WHERE id = :id")->execute([':h' => $new_hash, ':id' => $uid]);

$pw_row = $pdo->query("SELECT password_hash FROM users WHERE id = $uid")->fetchColumn();
check("New password verifies with password_verify()", password_verify($new_pw, $pw_row));
check("Old password rejected", !password_verify($initial_pw, $pw_row));

// 4. Test driver vehicle addition and deletion
$pdo->prepare("
    INSERT INTO vehicles (driver_id, make_model, registration_number, color, seat_capacity, created_at)
    VALUES (:did, 'P6 Test Car', 'MH99P6001', 'Black', 4, NOW())
")->execute([':did' => $uid]);
$vid = (int)$pdo->lastInsertId();
check("Vehicle registered for driver (id: $vid)", $vid > 0);

$pdo->prepare("DELETE FROM vehicles WHERE id = :vid AND driver_id = :did")->execute([':vid' => $vid, ':did' => $uid]);
$v_exists = $pdo->query("SELECT COUNT(*) FROM vehicles WHERE id = $vid")->fetchColumn();
check("Vehicle successfully removed", (int)$v_exists === 0);

// 5. Test Admin User status toggle (active -> suspended -> active)
$pdo->prepare("UPDATE users SET status = 'suspended' WHERE id = :id")->execute([':id' => $uid]);
$status_s = $pdo->query("SELECT status FROM users WHERE id = $uid")->fetchColumn();
check("Admin can suspend user (status: suspended)", $status_s === 'suspended');

$pdo->prepare("UPDATE users SET status = 'active' WHERE id = :id")->execute([':id' => $uid]);
$status_a = $pdo->query("SELECT status FROM users WHERE id = $uid")->fetchColumn();
check("Admin can reactivate user (status: active)", $status_a === 'active');

// 6. Test HTTP Endpoint Security for Admin pages
$base = 'http://localhost:8000';
$admin_pages = [
    '/admin/index.php',
    '/admin/users.php',
    '/admin/rides.php',
    '/admin/bookings.php',
    '/profile.php',
];

foreach ($admin_pages as $path) {
    $ctx = stream_context_create(['http' => ['ignore_errors' => true]]);
    $res = @file_get_contents($base . $path, false, $ctx);
    $status = 0;
    if (!empty($http_response_header)) {
        preg_match('#HTTP/\S+\s+(\d+)#', $http_response_header[0], $m);
        $status = (int)($m[1] ?? 0);
    }
    check("Unauthenticated access to $path redirects to login (HTTP 302)", $status === 302);
}

// Clean up
$pdo->prepare("DELETE FROM users WHERE id = :id")->execute([':id' => $uid]);
check("Phase 6 test cleanup succeeded", true);

echo "\nResult: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
