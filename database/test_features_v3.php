<?php
/**
 * Features v3 End-to-End Tests:
 * 1. Driver completes ride -> booking becomes 'completed'
 * 2. Passenger CANNOT submit a review before confirming ride completion
 * 3. Passenger confirms ride completion -> passenger_confirmed_at set, logged
 * 4. Passenger submits 5-star rating + review -> stored, logged, duplicate blocked
 * 5. Rating & review appear on my-bookings.php, driver-logs.php, find-rides.php, ride-details.php, admin/logs.php
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

$baseUrl = $argv[1] ?? 'http://127.0.0.1:8012';
$pdo = db();

$pass = 0;
$fail = 0;

function check_v3(string $label, bool $ok, string $detail = ''): void {
    global $pass, $fail;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . ($detail ? " ($detail)" : '') . "\n";
    $ok ? $pass++ : $fail++;
}

class V3Client {
    public string $cookieFile;
    public string $baseUrl;
    public int $lastCode = 0;

    public function __construct(string $baseUrl) {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->cookieFile = tempnam(sys_get_temp_dir(), 'v3_cookie_');
    }
    public function __destruct() {
        if (is_file($this->cookieFile)) @unlink($this->cookieFile);
    }
    public function req(string $method, string $path, array $post = []): string {
        $ch = curl_init($this->baseUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_COOKIEJAR      => $this->cookieFile,
            CURLOPT_COOKIEFILE     => $this->cookieFile,
            CURLOPT_TIMEOUT        => 15,
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        $body = (string)curl_exec($ch);
        $this->lastCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $body;
    }
    public function csrf(string $path): string {
        $html = $this->req('GET', $path);
        return preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m) ? $m[1] : '';
    }
}

function cleanupV3(PDO $pdo): void {
    $emails = ['v3_driver@example.com', 'v3_pass@example.com', 'v3_admin@example.com'];
    $in = implode(',', array_fill(0, count($emails), '?'));
    $st = $pdo->prepare("SELECT id FROM users WHERE email IN ($in)");
    $st->execute($emails);
    $ids = $st->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($ids)) {
        $idIn = implode(',', array_map('intval', $ids));
        $pdo->exec("DELETE FROM driver_reviews WHERE driver_id IN ($idIn) OR passenger_id IN ($idIn)");
        $pdo->exec("DELETE FROM activity_logs WHERE actor_id IN ($idIn)");
        $pdo->exec("DELETE FROM bookings WHERE passenger_id IN ($idIn) OR ride_id IN (SELECT id FROM rides WHERE driver_id IN ($idIn))");
        $pdo->exec("DELETE FROM rides WHERE driver_id IN ($idIn)");
        $pdo->exec("DELETE FROM vehicles WHERE driver_id IN ($idIn)");
        $pdo->exec("DELETE FROM users WHERE id IN ($idIn)");
    }
}

cleanupV3($pdo);

$hash = password_hash('TestPass123!', PASSWORD_BCRYPT);
$pdo->prepare("INSERT INTO users (name, email, gender, password_hash, role, status) VALUES
    ('V3 Driver', 'v3_driver@example.com', 'male', ?, 'driver', 'active'),
    ('V3 Passenger', 'v3_pass@example.com', 'female', ?, 'passenger', 'active'),
    ('V3 Admin', 'v3_admin@example.com', 'male', ?, 'admin', 'active')
")->execute([$hash, $hash, $hash]);

$driverId = (int)$pdo->query("SELECT id FROM users WHERE email='v3_driver@example.com'")->fetchColumn();
$passId   = (int)$pdo->query("SELECT id FROM users WHERE email='v3_pass@example.com'")->fetchColumn();

$cDriver = new V3Client($baseUrl);
$cPass   = new V3Client($baseUrl);
$cAdmin  = new V3Client($baseUrl);

foreach ([[$cDriver, 'v3_driver@example.com'], [$cPass, 'v3_pass@example.com'], [$cAdmin, 'v3_admin@example.com']] as [$cli, $em]) {
    $cli->req('POST', '/login.php', ['csrf_token' => $cli->csrf('/login.php'), 'email' => $em, 'password' => 'TestPass123!']);
}

// Create ride + confirmed booking, then driver marks completed via my-rides.php
$pdo->prepare("INSERT INTO rides (driver_id, origin, destination, departure_at, total_seats, available_seats, price_per_seat, status)
    VALUES (?, 'V3 Indore', 'V3 Bhopal', ?, 3, 2, 250.00, 'published')")
    ->execute([$driverId, date('Y-m-d H:i:s', strtotime('+1 day'))]);
$rideId = (int)$pdo->lastInsertId();

$pdo->prepare("INSERT INTO bookings (ride_id, passenger_id, seats_requested, price_per_seat_snapshot, total_price, status)
    VALUES (?, ?, 1, 250.00, 250.00, 'confirmed')")
    ->execute([$rideId, $passId]);
$bookingId = (int)$pdo->lastInsertId();

// 1. Driver completes ride
$cDriver->req('POST', '/my-rides.php', [
    'csrf_token' => $cDriver->csrf('/my-rides.php'),
    'ride_id'    => $rideId,
    'action'     => 'complete',
]);
$bRow = $pdo->query("SELECT status, passenger_confirmed_at FROM bookings WHERE id=$bookingId")->fetch();
check_v3('Driver completes ride -> booking status=completed, passenger_confirmed_at=NULL',
    $bRow['status'] === 'completed' && $bRow['passenger_confirmed_at'] === null);

// 2. Passenger tries to submit review BEFORE confirming completion -> rejected
$preReviewHtml = $cPass->req('POST', '/my-bookings.php', [
    'csrf_token'  => $cPass->csrf('/my-bookings.php?tab=completed'),
    'booking_id'  => $bookingId,
    'action'      => 'submit_review',
    'rating'      => 5,
    'review_text' => 'Too early review',
]);
$revCountBefore = (int)$pdo->query("SELECT COUNT(*) FROM driver_reviews WHERE booking_id=$bookingId")->fetchColumn();
check_v3('Review blocked before passenger confirms completion',
    $revCountBefore === 0 && str_contains($preReviewHtml, 'confirm ride completion before submitting'));

// 3. Passenger confirms ride completion
$confirmHtml = $cPass->req('POST', '/my-bookings.php', [
    'csrf_token' => $cPass->csrf('/my-bookings.php?tab=completed'),
    'booking_id' => $bookingId,
    'action'     => 'confirm_completion',
]);
$confirmedAt = $pdo->query("SELECT passenger_confirmed_at FROM bookings WHERE id=$bookingId")->fetchColumn();
check_v3('Passenger confirms ride completion -> passenger_confirmed_at set',
    !empty($confirmedAt) && str_contains($confirmHtml, 'Ride completion confirmed'));

// 4. Passenger submits 5-star rating & review
$reviewHtml = $cPass->req('POST', '/my-bookings.php', [
    'csrf_token'  => $cPass->csrf('/my-bookings.php?tab=completed'),
    'booking_id'  => $bookingId,
    'action'      => 'submit_review',
    'rating'      => 5,
    'review_text' => 'Smooth and punctual drive from Indore to Bhopal!',
]);
$revRow = $pdo->query("SELECT rating, review_text FROM driver_reviews WHERE booking_id=$bookingId")->fetch();
check_v3('Passenger submits 5-star rating & review',
    $revRow && (int)$revRow['rating'] === 5 && str_contains((string)$revRow['review_text'], 'Smooth and punctual'));

// Duplicate review attempt blocked
$dupHtml = $cPass->req('POST', '/my-bookings.php', [
    'csrf_token'  => $cPass->csrf('/my-bookings.php?tab=completed'),
    'booking_id'  => $bookingId,
    'action'      => 'submit_review',
    'rating'      => 1,
    'review_text' => 'Duplicate attempt',
]);
$revCountAfter = (int)$pdo->query("SELECT COUNT(*) FROM driver_reviews WHERE booking_id=$bookingId")->fetchColumn();
check_v3('Duplicate review rejected cleanly', $revCountAfter === 1 && str_contains($dupHtml, 'already submitted'));

// 5. Verify display on driver-logs, ride-details, find-rides (new published ride by same driver), admin/logs
$pdo->prepare("INSERT INTO rides (driver_id, origin, destination, departure_at, total_seats, available_seats, price_per_seat, status)
    VALUES (?, 'V3 Indore', 'V3 Ujjain', ?, 3, 3, 150.00, 'published')")
    ->execute([$driverId, date('Y-m-d H:i:s', strtotime('+2 days'))]);
$futureRideId = (int)$pdo->lastInsertId();

$driverLogsHtml  = $cDriver->req('GET', '/driver-logs.php');
$rideDetailsHtml = $cPass->req('GET', '/ride-details.php?id=' . $futureRideId);
$findRidesHtml   = $cPass->req('GET', '/find-rides.php?origin=V3+Indore');
$adminLogsHtml   = $cAdmin->req('GET', '/admin/logs.php');

check_v3('Confirmed status & rating shown in driver-logs.php',
    str_contains($driverLogsHtml, 'Confirmed by passenger') && str_contains($driverLogsHtml, '5/5'));
check_v3('Driver rating & review shown on ride-details.php',
    str_contains($rideDetailsHtml, '5.0') && str_contains($rideDetailsHtml, 'Smooth and punctual'));
check_v3('Driver rating badge shown on find-rides.php',
    str_contains($findRidesHtml, '★ 5.0 (1)'));
check_v3('Confirmation & review events logged in admin/logs.php',
    str_contains($adminLogsHtml, 'passenger_confirmed_ride') && str_contains($adminLogsHtml, 'driver_reviewed'));

cleanupV3($pdo);
echo "\nResult: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
