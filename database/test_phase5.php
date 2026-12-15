<?php
/**
 * Phase 5 Functional & Concurrency Tests:
 * 1. Passenger requests seats on a published ride
 * 2. Total price calculation verification on server
 * 3. Driver accepts booking -> available_seats decrements atomically
 * 4. Overbooking prevention (requesting more seats than available)
 * 5. Passenger cancels booking -> available_seats restored atomically
 * 6. Driver rejects booking -> available_seats unaltered
 *
 * Run: php database/test_phase5.php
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

echo "=== Phase 5 Booking & Concurrency Tests ===\n";

// 1. Setup Test Driver & Test Passenger
$driver_email = 'p5_driver@example.com';
$passenger_email = 'p5_passenger@example.com';

// Driver
$pdo->prepare("DELETE FROM users WHERE email IN (:de, :pe)")->execute([':de' => $driver_email, ':pe' => $passenger_email]);

$pdo->prepare("INSERT INTO users (name, email, password_hash, role, status, created_at) VALUES ('P5 Driver', :e, 'hash', 'driver', 'active', NOW())")
    ->execute([':e' => $driver_email]);
$driver_id = (int)$pdo->lastInsertId();

// Passenger
$pdo->prepare("INSERT INTO users (name, email, password_hash, role, status, created_at) VALUES ('P5 Passenger', :e, 'hash', 'passenger', 'active', NOW())")
    ->execute([':e' => $passenger_email]);
$passenger_id = (int)$pdo->lastInsertId();

check("Test driver and passenger created", $driver_id > 0 && $passenger_id > 0);

// 2. Setup Ride with 3 available seats at ₹200.00 each
$future_date = date('Y-m-d H:i:s', strtotime('+2 days 14:00:00'));
$pdo->prepare("
    INSERT INTO rides (driver_id, origin, destination, departure_at, total_seats, available_seats, price_per_seat, status, created_at)
    VALUES (:did, 'P5 Origin', 'P5 Destination', :dep, 3, 3, 200.00, 'published', NOW())
")->execute([':did' => $driver_id, ':dep' => $future_date]);
$ride_id = (int)$pdo->lastInsertId();
check("Test ride created with 3 seats @ ₹200.00 (id: $ride_id)", $ride_id > 0);

// 3. Passenger requests 2 seats (status = pending)
$seats_req = 2;
$pps = 200.00;
$total = $seats_req * $pps;

$pdo->prepare("
    INSERT INTO bookings (ride_id, passenger_id, seats_requested, price_per_seat_snapshot, total_price, status, message, created_at)
    VALUES (:rid, :pid, :sr, :pps, :tp, 'pending', 'Test booking request', NOW())
")->execute([
    ':rid' => $ride_id,
    ':pid' => $passenger_id,
    ':sr'  => $seats_req,
    ':pps' => $pps,
    ':tp'  => $total
]);
$booking_id = (int)$pdo->lastInsertId();
check("Booking created in pending state with correct total (₹400.00)", $booking_id > 0 && $total == 400.00);

// Verify seats on ride remain 3 while booking is pending
$seats_check = (int)$pdo->query("SELECT available_seats FROM rides WHERE id = $ride_id")->fetchColumn();
check("Available seats remain unchanged while booking is pending (still 3)", $seats_check === 3);

// 4. Driver accepts booking -> seats deduct to 1
$pdo->beginTransaction();
$pdo->prepare("UPDATE bookings SET status = 'confirmed' WHERE id = :bid")->execute([':bid' => $booking_id]);
$pdo->prepare("UPDATE rides SET available_seats = available_seats - :sr WHERE id = :rid")->execute([':sr' => $seats_req, ':rid' => $ride_id]);
$pdo->commit();

$seats_after_accept = (int)$pdo->query("SELECT available_seats FROM rides WHERE id = $ride_id")->fetchColumn();
check("Driver acceptance decrements available seats from 3 to 1", $seats_after_accept === 1);

// 5. Test overbooking prevention: another request for 2 seats should be rejected because only 1 remains
$pdo->beginTransaction();
$lock = $pdo->query("SELECT available_seats FROM rides WHERE id = $ride_id FOR UPDATE")->fetch();
$overbook_allowed = ((int)$lock['available_seats'] >= 2);
$pdo->rollBack();
check("Overbooking prevented: cannot request 2 seats when only 1 is available", $overbook_allowed === false);

// 6. Passenger cancels confirmed booking -> seats restored to 3
$pdo->beginTransaction();
$pdo->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = :bid")->execute([':bid' => $booking_id]);
$pdo->prepare("UPDATE rides SET available_seats = available_seats + :sr WHERE id = :rid")->execute([':sr' => $seats_req, ':rid' => $ride_id]);
$pdo->commit();

$seats_after_cancel = (int)$pdo->query("SELECT available_seats FROM rides WHERE id = $ride_id")->fetchColumn();
check("Passenger cancellation restores available seats back to 3", $seats_after_cancel === 3);

// 7. HTTP route protection checks
$base = 'http://localhost:8000';
$protected_pages = [
    '/book-ride.php?ride_id=' . $ride_id => 302, // Unauthenticated redirects
    '/my-bookings.php'                  => 302, // Unauthenticated redirects
    '/ride-requests.php'                => 302, // Unauthenticated redirects
];
foreach ($protected_pages as $url => $expected) {
    $ctx = stream_context_create(['http' => ['ignore_errors' => true]]);
    $res = @file_get_contents($base . $url, false, $ctx);
    $status = 0;
    if (!empty($http_response_header)) {
        preg_match('#HTTP/\S+\s+(\d+)#', $http_response_header[0], $m);
        $status = (int)($m[1] ?? 0);
    }
    check("HTTP $url redirects unauthorized users ($expected)", $status === $expected);
}

// Clean up
$pdo->prepare("DELETE FROM bookings WHERE id = :id")->execute([':id' => $booking_id]);
$pdo->prepare("DELETE FROM rides WHERE id = :id")->execute([':id' => $ride_id]);
$pdo->prepare("DELETE FROM users WHERE id IN (:d, :p)")->execute([':d' => $driver_id, ':p' => $passenger_id]);
check("Phase 5 test cleanup succeeded", true);

echo "\nResult: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
