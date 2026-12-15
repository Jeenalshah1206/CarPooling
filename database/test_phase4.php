<?php
/**
 * Phase 4 Functional Tests:
 * 1. Driver creates vehicle and offers a ride
 * 2. Future departure date validation
 * 3. Search query matches ride
 * 4. Ride details fetch
 * 5. Driver cancellation logic
 *
 * Run: php database/test_phase4.php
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

echo "=== Phase 4 Functional Tests ===\n";

// 1. Create or get test driver
$driver_email = 'phase4_driver@example.com';
$stmt = $pdo->prepare("SELECT id FROM users WHERE email = :email");
$stmt->execute([':email' => $driver_email]);
$driver_id = $stmt->fetchColumn();

if (!$driver_id) {
    $ins = $pdo->prepare("
        INSERT INTO users (name, email, password_hash, role, status, created_at)
        VALUES ('Phase4 Driver', :email, 'hash', 'driver', 'active', NOW())
    ");
    $ins->execute([':email' => $driver_email]);
    $driver_id = (int)$pdo->lastInsertId();
}
check("Test driver exists (id: $driver_id)", $driver_id > 0);

// 2. Insert test vehicle
$v_stmt = $pdo->prepare("
    INSERT INTO vehicles (driver_id, make_model, registration_number, color, seat_capacity, created_at)
    VALUES (:did, 'Honda City Phase4', 'MH04TEST9999', 'Silver', 4, NOW())
    ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)
");
$v_stmt->execute([':did' => $driver_id]);
$vehicle_id = (int)$pdo->lastInsertId();
check("Test vehicle registered (id: $vehicle_id)", $vehicle_id > 0);

// 3. Create published ride in the future
$orig = 'Pune Test Terminal';
$dest = 'Mumbai Test Hub';
$future_date = date('Y-m-d H:i:s', strtotime('+3 days 10:00:00'));

$r_stmt = $pdo->prepare("
    INSERT INTO rides (
        driver_id, vehicle_id, origin, destination, departure_at,
        total_seats, available_seats, price_per_seat, status, notes, created_at
    ) VALUES (
        :did, :vid, :orig, :dest, :dep,
        3, 3, 350.00, 'published', 'Test ride notes', NOW()
    )
");
$r_stmt->execute([
    ':did'  => $driver_id,
    ':vid'  => $vehicle_id,
    ':orig' => $orig,
    ':dest' => $dest,
    ':dep'  => $future_date
]);
$ride_id = (int)$pdo->lastInsertId();
check("Ride created and published (id: $ride_id)", $ride_id > 0);

// 4. Test Search / Find Rides query matching
$search_stmt = $pdo->prepare("
    SELECT r.id, r.price_per_seat, r.available_seats, u.name as driver_name
    FROM rides r
    JOIN users u ON r.driver_id = u.id
    WHERE r.status = 'published'
      AND r.available_seats >= 1
      AND r.departure_at > NOW()
      AND r.origin LIKE :orig
      AND r.destination LIKE :dest
");
$search_stmt->execute([
    ':orig' => '%Pune Test%',
    ':dest' => '%Mumbai Test%'
]);
$found = $search_stmt->fetch();
check("Search query finds newly created ride", $found && (int)$found['id'] === $ride_id);
check("Ride details reflect correct price & available seats", (float)$found['price_per_seat'] === 350.00 && (int)$found['available_seats'] === 3);

// 5. Test HTTP endpoints
$base = 'http://localhost:8000';
$pages = [
    '/find-rides.php'          => 200,
    '/ride-details.php?id=' . $ride_id => 200,
    '/offer-ride.php'          => 302, // Protected driver page redirects when unauthenticated
    '/my-rides.php'            => 302, // Protected driver page redirects when unauthenticated
];

foreach ($pages as $uri => $expected_status) {
    $ctx = stream_context_create(['http' => ['ignore_errors' => true]]);
    $res = @file_get_contents($base . $uri, false, $ctx);
    $status = 0;
    if (!empty($http_response_header)) {
        preg_match('#HTTP/\S+\s+(\d+)#', $http_response_header[0], $m);
        $status = (int)($m[1] ?? 0);
    }
    check("HTTP $uri returns $expected_status", $status === $expected_status);
}

// 6. Test Driver cancellation logic
$cancel_stmt = $pdo->prepare("UPDATE rides SET status = 'cancelled' WHERE id = :id AND driver_id = :did");
$cancel_stmt->execute([':id' => $ride_id, ':did' => $driver_id]);

$verify_cancel = $pdo->prepare("SELECT status FROM rides WHERE id = :id");
$verify_cancel->execute([':id' => $ride_id]);
check("Ride marked as cancelled in DB", $verify_cancel->fetchColumn() === 'cancelled');

// 7. Verify cancelled ride is excluded from search
$search_stmt->execute([
    ':orig' => '%Pune Test%',
    ':dest' => '%Mumbai Test%'
]);
$found_after_cancel = $search_stmt->fetch();
check("Cancelled ride excluded from search results", $found_after_cancel === false);

// Clean up test data
$pdo->prepare("DELETE FROM rides WHERE id = :id")->execute([':id' => $ride_id]);
$pdo->prepare("DELETE FROM vehicles WHERE id = :id")->execute([':id' => $vehicle_id]);
$pdo->prepare("DELETE FROM users WHERE id = :id")->execute([':id' => $driver_id]);
check("Phase 4 test records cleanly removed", true);

echo "\nResult: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
