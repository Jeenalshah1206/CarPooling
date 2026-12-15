<?php
/**
 * Comprehensive Acceptance Tests for Features v2 (Tests 1 - 12).
 * Starts/uses a local PHP server on http://127.0.0.1:8011 and runs real HTTP + DB checks.
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

$baseUrl = $argv[1] ?? 'http://127.0.0.1:8011';
$pdo = db();

$pass = 0;
$fail = 0;
$results = [];

function record_test(int $num, string $name, bool $ok, string $evidence): void {
    global $pass, $fail, $results;
    $status = $ok ? 'PASS' : 'FAIL';
    $results[] = "Test $num [$status] $name\n    Evidence: $evidence";
    if ($ok) $pass++; else $fail++;
}

class HttpClient {
    public string $cookieFile;
    public string $baseUrl;
    public array $lastHeaders = [];
    public int $lastCode = 0;

    public function __construct(string $baseUrl) {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->cookieFile = tempnam(sys_get_temp_dir(), 'rs_cookie_');
    }

    public function __destruct() {
        if (is_file($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
    }

    public function request(string $method, string $path, array $postData = [], bool $follow = true): string {
        $ch = curl_init($this->baseUrl . $path);
        $headers = [];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => $follow,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_COOKIEJAR      => $this->cookieFile,
            CURLOPT_COOKIEFILE     => $this->cookieFile,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HEADERFUNCTION => function ($curl, $line) use (&$headers) {
                $len = strlen($line);
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $len;
            },
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        }
        $body = (string)curl_exec($ch);
        $this->lastCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $this->lastHeaders = $headers;
        curl_close($ch);
        return $body;
    }

    public function get(string $path, bool $follow = true): string {
        return $this->request('GET', $path, [], $follow);
    }

    public function post(string $path, array $data, bool $follow = true): string {
        return $this->request('POST', $path, $data, $follow);
    }

    public function csrfFrom(string $path): string {
        $html = $this->get($path);
        if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m)) {
            return $m[1];
        }
        return '';
    }
}

function hasPhpErrors(string $html): bool {
    return (bool)preg_match('/(Fatal error|Parse error|Warning:|Notice:|Uncaught PDOException|SQLSTATE\[)/i', $html);
}

// Cleanup helper for test users/rides
function cleanupTestData(PDO $pdo): void {
    $emails = [
        'v2_driver@example.com',
        'v2_female@example.com',
        'v2_female2@example.com',
        'v2_male@example.com',
        'v2_unset@example.com',
        'v2_admin@example.com',
        'v2_legacy@example.com',
    ];
    $in = implode(',', array_fill(0, count($emails), '?'));
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email IN ($in)");
    $stmt->execute($emails);
    $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($ids)) {
        $idIn = implode(',', array_map('intval', $ids));
        $pdo->exec("DELETE FROM activity_logs WHERE actor_id IN ($idIn)");
        $pdo->exec("DELETE FROM bookings WHERE passenger_id IN ($idIn) OR ride_id IN (SELECT id FROM rides WHERE driver_id IN ($idIn))");
        $pdo->exec("DELETE FROM rides WHERE driver_id IN ($idIn)");
        $pdo->exec("DELETE FROM vehicles WHERE driver_id IN ($idIn)");
        $pdo->exec("DELETE FROM users WHERE id IN ($idIn)");
    }
    $pdo->exec("DELETE FROM activity_logs WHERE description LIKE '%V2Test%' OR description LIKE '%v2_%'");
}

cleanupTestData($pdo);

// Create test accounts directly / via register
$pwHash = password_hash('TestPass123!', PASSWORD_BCRYPT);
$pdo->prepare("INSERT INTO users (name, email, phone, gender, password_hash, role, status) VALUES
    ('V2 Driver', 'v2_driver@example.com', '9800000001', 'female', ?, 'driver', 'active'),
    ('V2 Female', 'v2_female@example.com', '9800000002', 'female', ?, 'passenger', 'active'),
    ('V2 Female2', 'v2_female2@example.com', '9800000005', 'female', ?, 'passenger', 'active'),
    ('V2 Male', 'v2_male@example.com', '9800000003', 'male', ?, 'passenger', 'active'),
    ('V2 Unset', 'v2_unset@example.com', '9800000004', NULL, ?, 'passenger', 'active'),
    ('V2 Admin', 'v2_admin@example.com', '9800000000', 'male', ?, 'admin', 'active'),
    ('V2 Legacy', 'v2_legacy@example.com', NULL, NULL, ?, 'passenger', 'active')
")->execute([$pwHash, $pwHash, $pwHash, $pwHash, $pwHash, $pwHash, $pwHash]);

$driverId = (int)$pdo->query("SELECT id FROM users WHERE email='v2_driver@example.com'")->fetchColumn();
$femaleId = (int)$pdo->query("SELECT id FROM users WHERE email='v2_female@example.com'")->fetchColumn();
$female2Id = (int)$pdo->query("SELECT id FROM users WHERE email='v2_female2@example.com'")->fetchColumn();
$maleId   = (int)$pdo->query("SELECT id FROM users WHERE email='v2_male@example.com'")->fetchColumn();
$adminId  = (int)$pdo->query("SELECT id FROM users WHERE email='v2_admin@example.com'")->fetchColumn();
$legacyId = (int)$pdo->query("SELECT id FROM users WHERE email='v2_legacy@example.com'")->fetchColumn();

$cDriver = new HttpClient($baseUrl);
$cFemale = new HttpClient($baseUrl);
$cFemale2 = new HttpClient($baseUrl);
$cMale   = new HttpClient($baseUrl);
$cUnset  = new HttpClient($baseUrl);
$cAdmin  = new HttpClient($baseUrl);
$cLegacy = new HttpClient($baseUrl);

// Login all clients
foreach ([
    [$cDriver, 'v2_driver@example.com'],
    [$cFemale, 'v2_female@example.com'],
    [$cFemale2, 'v2_female2@example.com'],
    [$cMale,   'v2_male@example.com'],
    [$cUnset,  'v2_unset@example.com'],
    [$cAdmin,  'v2_admin@example.com'],
    [$cLegacy, 'v2_legacy@example.com'],
] as [$client, $email]) {
    $csrf = $client->csrfFrom('/login.php');
    $client->post('/login.php', ['csrf_token' => $csrf, 'email' => $email, 'password' => 'TestPass123!']);
}

// ── Test 1: Female-only + three_wheeler ("Bajaj RE Compact") ──────
$csrf = $cDriver->csrfFrom('/offer-ride.php');
$depFuture = date('Y-m-d\TH:i', strtotime('+2 days'));
$cDriver->post('/offer-ride.php', [
    'csrf_token'           => $csrf,
    'origin'               => 'V2Test Indore',
    'destination'          => 'V2Test Ujjain',
    'departure_at'         => $depFuture,
    'total_seats'          => 2,
    'price_per_seat'       => '150',
    'gender_preference'    => 'female',
    'vehicle_id'           => 'new',
    'new_vehicle_category' => 'three_wheeler',
    'new_vehicle_make'     => 'Bajaj RE Compact',
    'new_vehicle_reg'      => 'MP09V2TEST',
    'new_vehicle_color'    => 'Yellow',
]);

$ride1 = $pdo->query("SELECT id, gender_preference, vehicle_id FROM rides WHERE origin='V2Test Indore' ORDER BY id DESC LIMIT 1")->fetch();
$ride1Id = (int)($ride1['id'] ?? 0);
$findHtml = $cFemale->get('/find-rides.php?origin=V2Test+Indore');
$detailsHtml = $cFemale->get('/ride-details.php?id=' . $ride1Id);

$t1Ok = $ride1Id > 0
    && str_contains($findHtml, 'Female passengers only')
    && str_contains($findHtml, 'Three-wheeler')
    && str_contains($findHtml, 'Bajaj RE Compact')
    && str_contains($detailsHtml, 'Female passengers only')
    && str_contains($detailsHtml, 'Three-wheeler')
    && !hasPhpErrors($findHtml) && !hasPhpErrors($detailsHtml);

record_test(1, 'Female-only preference + three-wheeler vehicle badges', $t1Ok,
    "ride_id=$ride1Id; find-rides & ride-details both contain Female passengers only + Three-wheeler — Bajaj RE Compact");

// ── Test 2: Server-side gender enforcement ────────────────────────
$csrfMale = $cMale->csrfFrom('/book-ride.php?ride_id=' . $ride1Id);
$maleResp = $cMale->post('/book-ride.php', [
    'csrf_token' => $csrfMale,
    'ride_id' => $ride1Id,
    'seats_requested' => 1,
]);
$maleCount = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE ride_id=$ride1Id AND passenger_id=$maleId")->fetchColumn();

$csrfUnset = $cUnset->csrfFrom('/book-ride.php?ride_id=' . $ride1Id);
$unsetResp = $cUnset->post('/book-ride.php', [
    'csrf_token' => $csrfUnset,
    'ride_id' => $ride1Id,
    'seats_requested' => 1,
]);

$csrfFem = $cFemale->csrfFrom('/book-ride.php?ride_id=' . $ride1Id);
$femResp = $cFemale->post('/book-ride.php', [
    'csrf_token' => $csrfFem,
    'ride_id' => $ride1Id,
    'seats_requested' => 1,
    'message' => 'Near gate 2',
]);
$booking1 = $pdo->query("SELECT id, status, seats_requested FROM bookings WHERE ride_id=$ride1Id AND passenger_id=$femaleId")->fetch();
$booking1Id = (int)($booking1['id'] ?? 0);

$t2Ok = $maleCount === 0
    && str_contains($maleResp, 'restricted to female passengers only')
    && str_contains($unsetResp, 'set your gender in your profile')
    && $booking1Id > 0 && $booking1['status'] === 'pending';

record_test(2, 'Server-side gender check rejects male & unset, allows female', $t2Ok,
    "male bookings=$maleCount (rejected); unset gender rejected; female booking_id=$booking1Id status=" . ($booking1['status'] ?? 'none'));

// ── Test 3: Driver accept, seat deduction, activity & driver logs ─
$csrfReq = $cDriver->csrfFrom('/ride-requests.php');
$cDriver->post('/ride-requests.php', [
    'csrf_token' => $csrfReq,
    'booking_id' => $booking1Id,
    'action'     => 'accept',
]);
$seatsAfterAccept = (int)$pdo->query("SELECT available_seats FROM rides WHERE id=$ride1Id")->fetchColumn();
$acceptLog = $pdo->query("SELECT description FROM activity_logs WHERE action='booking_accepted' AND entity_id=$booking1Id")->fetchColumn();
$driverLogHtml = $cDriver->get('/driver-logs.php');
$adminLogsHtml = $cAdmin->get('/admin/logs.php');

$t3Ok = $seatsAfterAccept === 1
    && is_string($acceptLog)
    && str_contains($acceptLog, 'V2 Driver')
    && str_contains($acceptLog, 'V2 Female')
    && str_contains($acceptLog, 'V2Test Indore')
    && str_contains($acceptLog, 'V2Test Ujjain')
    && str_contains($driverLogHtml, 'V2 Female')
    && str_contains($driverLogHtml, 'V2Test Indore')
    && str_contains($adminLogsHtml, 'booking_accepted');

record_test(3, 'Accept deducts seats once, logs actor/route, visible in driver & admin logs', $t3Ok,
    "available_seats=$seatsAfterAccept (was 2); log='$acceptLog'");

// ── Test 4: Urgent re-listing after cancel 8 min before departure ─
// Create a ride departing in +8 minutes with 1 booked seat (available_seats=0)
$depUrgent = date('Y-m-d H:i:s', strtotime('+8 minutes'));
$pdo->prepare("INSERT INTO rides (driver_id, origin, destination, departure_at, total_seats, available_seats, price_per_seat, status, gender_preference)
    VALUES (?, 'V2Test UrgentOrg', 'V2Test UrgentDest', ?, 1, 0, 200.00, 'published', 'any')")
    ->execute([$driverId, $depUrgent]);
$urgentRideId = (int)$pdo->lastInsertId();

$pdo->prepare("INSERT INTO bookings (ride_id, passenger_id, seats_requested, price_per_seat_snapshot, total_price, status)
    VALUES (?, ?, 1, 200.00, 200.00, 'confirmed')")
    ->execute([$urgentRideId, $femaleId]);
$urgentBookingId = (int)$pdo->lastInsertId();

$csrfCancel = $cFemale->csrfFrom('/my-bookings.php');
$cFemale->post('/my-bookings.php', [
    'csrf_token' => $csrfCancel,
    'booking_id' => $urgentBookingId,
    'action'     => 'cancel',
]);

$uRideRow = $pdo->query("SELECT available_seats, urgent_until FROM rides WHERE id=$urgentRideId")->fetch();
$searchAllHtml = $cFemale2->get('/find-rides.php');
$posUrgent = strpos($searchAllHtml, 'V2Test UrgentOrg');
$posNormal = strpos($searchAllHtml, 'V2Test Indore');

// Another passenger books the freed seat
$csrfRebook = $cFemale2->csrfFrom('/book-ride.php?ride_id=' . $urgentRideId);
$cFemale2->post('/book-ride.php', [
    'csrf_token' => $csrfRebook,
    'ride_id' => $urgentRideId,
    'seats_requested' => 1,
]);
$rebookedId = (int)$pdo->query("SELECT id FROM bookings WHERE ride_id=$urgentRideId AND passenger_id=$female2Id AND status='pending'")->fetchColumn();

$t4Ok = (int)$uRideRow['available_seats'] === 1
    && !empty($uRideRow['urgent_until'])
    && str_contains($searchAllHtml, 'URGENT - Leaving in')
    && $posUrgent !== false && ($posNormal === false || $posUrgent < $posNormal)
    && $rebookedId > 0;

record_test(4, 'Confirmed cancel 8 min before departure restores seat, sets URGENT & sorts first', $t4Ok,
    "available_seats={$uRideRow['available_seats']}, urgent_until={$uRideRow['urgent_until']}, posUrgent=$posUrgent < posNormal=$posNormal, rebooked_id=$rebookedId");

// ── Test 5: Pending cancel does NOT trigger urgent or change seats ─
$depPending = date('Y-m-d H:i:s', strtotime('+10 minutes'));
$pdo->prepare("INSERT INTO rides (driver_id, origin, destination, departure_at, total_seats, available_seats, price_per_seat, status)
    VALUES (?, 'V2Test PendOrg', 'V2Test PendDest', ?, 2, 2, 100.00, 'published')")
    ->execute([$driverId, $depPending]);
$pendRideId = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO bookings (ride_id, passenger_id, seats_requested, price_per_seat_snapshot, total_price, status)
    VALUES (?, ?, 1, 100.00, 100.00, 'pending')")
    ->execute([$pendRideId, $maleId]);
$pendBid = (int)$pdo->lastInsertId();

$csrfPendCancel = $cMale->csrfFrom('/my-bookings.php');
$cMale->post('/my-bookings.php', [
    'csrf_token' => $csrfPendCancel,
    'booking_id' => $pendBid,
    'action'     => 'cancel',
]);
$pRideRow = $pdo->query("SELECT available_seats, urgent_until FROM rides WHERE id=$pendRideId")->fetch();
$t5Ok = (int)$pRideRow['available_seats'] === 2 && $pRideRow['urgent_until'] === null;

record_test(5, 'Pending booking cancellation does not trigger urgent or change seats', $t5Ok,
    "available_seats={$pRideRow['available_seats']}, urgent_until=" . var_export($pRideRow['urgent_until'], true));

// ── Test 6: Admin logs filter, CSV export, PDF print view ─────────
$today = date('Y-m-d');
$filteredLogs = $cAdmin->get("/admin/logs.php?date_from=$today&date_to=$today&action=booking_accepted");
$csvBody = $cAdmin->get("/admin/logs.php?date_from=$today&date_to=$today&action=booking_accepted&export=csv");
$csvContentType = $cAdmin->lastHeaders['content-type'] ?? '';
$csvDisp = $cAdmin->lastHeaders['content-disposition'] ?? '';
$csvLines = array_filter(explode("\n", trim($csvBody)));
$csvHeader = str_getcsv($csvLines[0] ?? '');

$pdfBody = $cAdmin->get("/admin/logs.php?date_from=$today&date_to=$today&action=booking_accepted&export=pdf");

$t6Ok = str_contains($filteredLogs, 'booking_accepted')
    && str_contains($csvContentType, 'text/csv')
    && str_contains($csvDisp, 'rideshare-logs-')
    && ($csvHeader[0] ?? '') === 'ID' && ($csvHeader[4] ?? '') === 'Action'
    && count($csvLines) >= 2
    && str_contains($pdfBody, '@media print')
    && str_contains($pdfBody, 'RideShare')
    && str_contains($pdfBody, 'booking_accepted');

record_test(6, 'Admin logs filter + CSV export + print-ready PDF view', $t6Ok,
    "CSV type=$csvContentType, lines=" . count($csvLines) . ", header=" . implode(',', $csvHeader) . "; PDF contains @media print & table");

// ── Test 7: Admin suspends logged-in user + live role sync ────────
$csrfSusp = $cAdmin->csrfFrom('/admin/users.php');
$cAdmin->post('/admin/users.php', [
    'csrf_token' => $csrfSusp,
    'user_id'    => $maleId,
    'action'     => 'suspend',
]);
$maleDash = $cMale->get('/dashboard.php', false);
$maleCode = $cMale->lastCode;
$maleLoc  = $cMale->lastHeaders['location'] ?? '';

// Role change live sync without re-login on female2 (passenger -> driver)
$csrfRole = $cAdmin->csrfFrom('/admin/users.php');
$cAdmin->post('/admin/users.php', [
    'csrf_token' => $csrfRole,
    'user_id'    => $female2Id,
    'action'     => 'set_role',
    'new_role'   => 'driver',
]);
$f2OfferPage = $cFemale2->get('/offer-ride.php', false);
$f2Code = $cFemale2->lastCode;

$t7Ok = $maleCode === 302 && str_contains($maleLoc, '/login.php')
    && $f2Code === 200 && str_contains($f2OfferPage, 'Offer an Intercity Ride');

record_test(7, 'Suspension logs out active session immediately; role change applies live', $t7Ok,
    "Suspended user HTTP=$maleCode Location=$maleLoc; role-changed user GET /offer-ride.php HTTP=$f2Code");

// ── Test 8: Failed offer-ride with new vehicle leaves no orphan ───
$csrfOrp = $cDriver->csrfFrom('/offer-ride.php');
$orpResp = $cDriver->post('/offer-ride.php', [
    'csrf_token'           => $csrfOrp,
    'origin'               => 'Indore',
    'destination'          => 'Bhopal',
    'departure_at'         => date('Y-m-d\TH:i', strtotime('+3 days')),
    'total_seats'          => 3,
    'price_per_seat'       => '-50', // invalid negative price
    'gender_preference'    => 'any',
    'vehicle_id'           => 'new',
    'new_vehicle_category' => 'four_wheeler',
    'new_vehicle_make'     => 'OrphanTestCar999',
]);
$orphanCount = (int)$pdo->query("SELECT COUNT(*) FROM vehicles WHERE make_model='OrphanTestCar999'")->fetchColumn();
$t8Ok = $orphanCount === 0 && str_contains($orpResp, 'valid price per seat');

record_test(8, 'Failed offer-ride with invalid price creates zero orphan vehicles', $t8Ok,
    "orphanCount=$orphanCount");

// ── Test 9: Concurrent / last-seat protection (no negative seats) ─
$depLast = date('Y-m-d H:i:s', strtotime('+4 days'));
$pdo->prepare("INSERT INTO rides (driver_id, origin, destination, departure_at, total_seats, available_seats, price_per_seat, status)
    VALUES (?, 'V2Test LastOrg', 'V2Test LastDest', ?, 1, 1, 300.00, 'published')")
    ->execute([$driverId, $depLast]);
$lastRideId = (int)$pdo->lastInsertId();

// Reactivate male for Test 9 and set female2 back to passenger
$pdo->prepare("UPDATE users SET status='active' WHERE id=?")->execute([$maleId]);
$pdo->prepare("UPDATE users SET role='passenger' WHERE id=?")->execute([$female2Id]);
$cMale2 = new HttpClient($baseUrl);
$cMale2->post('/login.php', ['csrf_token' => $cMale2->csrfFrom('/login.php'), 'email' => 'v2_male@example.com', 'password' => 'TestPass123!']);

// Two different passengers book the last 1 seat
$cFemale->post('/book-ride.php', ['csrf_token' => $cFemale->csrfFrom('/book-ride.php?ride_id=' . $lastRideId), 'ride_id' => $lastRideId, 'seats_requested' => 1]);
$cMale2->post('/book-ride.php', ['csrf_token' => $cMale2->csrfFrom('/book-ride.php?ride_id=' . $lastRideId), 'ride_id' => $lastRideId, 'seats_requested' => 1]);

$bA = (int)$pdo->query("SELECT id FROM bookings WHERE ride_id=$lastRideId AND passenger_id=$femaleId")->fetchColumn();
$bB = (int)$pdo->query("SELECT id FROM bookings WHERE ride_id=$lastRideId AND passenger_id=$maleId")->fetchColumn();

// Driver tries to accept both; only first can succeed, second must be blocked
$cDriver->post('/ride-requests.php', ['csrf_token' => $cDriver->csrfFrom('/ride-requests.php'), 'booking_id' => $bA, 'action' => 'accept']);
$cDriver->post('/ride-requests.php', ['csrf_token' => $cDriver->csrfFrom('/ride-requests.php'), 'booking_id' => $bB, 'action' => 'accept']);

$availLast = (int)$pdo->query("SELECT available_seats FROM rides WHERE id=$lastRideId")->fetchColumn();
$stA = $pdo->query("SELECT status FROM bookings WHERE id=$bA")->fetchColumn();
$stB = $pdo->query("SELECT status FROM bookings WHERE id=$bB")->fetchColumn();

$t9Ok = $availLast === 0 && $stA === 'confirmed' && $stB === 'pending';

record_test(9, 'Two requests for last seat: only first confirms, seats stay 0', $t9Ok,
    "available_seats=$availLast, bookingA=$stA, bookingB=$stB");

// ── Test 10: Vehicle catalog search + custom model accepted ───────
$catalog = require __DIR__ . '/../includes/vehicle_catalog.php';
$swiftFound  = array_values(array_filter($catalog['four_wheeler'], fn($m) => stripos($m, 'swift') !== false));
$activaFound = array_values(array_filter($catalog['two_wheeler'],  fn($m) => stripos($m, 'activa') !== false));

$csrfProf = $cDriver->csrfFrom('/profile.php');
$cDriver->post('/profile.php', [
    'csrf_token'          => $csrfProf,
    'form_action'         => 'add_vehicle',
    'vehicle_category'    => 'three_wheeler',
    'make_model'          => 'Custom E-Rickshaw V2',
    'registration_number' => 'MP09CUST99',
    'color'               => 'Green',
    'seat_capacity'       => 4,
]);
$customVeh = $pdo->query("SELECT vehicle_category, make_model FROM vehicles WHERE driver_id=$driverId AND make_model='Custom E-Rickshaw V2'")->fetch();

$t10Ok = in_array('Maruti Swift', $swiftFound, true)
    && in_array('Honda Activa', $activaFound, true)
    && $customVeh && $customVeh['vehicle_category'] === 'three_wheeler';

record_test(10, 'Vehicle catalog suggestions & custom model name accepted', $t10Ok,
    "swift=>" . implode(',', $swiftFound) . "; activa=>" . implode(',', $activaFound) . "; custom=" . ($customVeh['make_model'] ?? 'none'));

// ── Test 11: Backward compatibility with existing data ────────────
$existingRide = $pdo->query("SELECT id, gender_preference FROM rides WHERE id=6")->fetch();
$csrfLeg = $cLegacy->csrfFrom('/profile.php');
$cLegacy->post('/profile.php', [
    'csrf_token'  => $csrfLeg,
    'form_action' => 'update_profile',
    'name'        => 'V2 Legacy Updated',
    'phone'       => '9876543210',
    'gender'      => 'female',
]);
$legGender = $pdo->query("SELECT gender FROM users WHERE id=$legacyId")->fetchColumn();
$existingBookingsCount = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE id IN (3,4)")->fetchColumn();

$t11Ok = ($existingRide['gender_preference'] ?? '') === 'any'
    && $legGender === 'female'
    && $existingBookingsCount === 2;

record_test(11, 'Existing rides default to Anyone, NULL-gender users can set gender, old bookings intact', $t11Ok,
    "ride#6 gender_preference=" . ($existingRide['gender_preference'] ?? 'missing') . ", legacy gender updated=$legGender, old bookings=$existingBookingsCount");

// ── Test 12: Page smoke test across all routes (no PHP errors) ────
$routesToCheck = [
    [$cAdmin, '/index.php'],
    [$cAdmin, '/about.php'],
    [$cAdmin, '/contact.php'],
    [$cAdmin, '/find-rides.php'],
    [$cAdmin, '/ride-details.php?id=' . $ride1Id],
    [$cAdmin, '/dashboard.php'],
    [$cAdmin, '/profile.php'],
    [$cAdmin, '/admin/index.php'],
    [$cAdmin, '/admin/users.php'],
    [$cAdmin, '/admin/rides.php'],
    [$cAdmin, '/admin/bookings.php'],
    [$cAdmin, '/admin/logs.php'],
    [$cAdmin, '/admin/messages.php'],
    [$cDriver, '/driver-logs.php'],
    [$cDriver, '/my-rides.php'],
    [$cDriver, '/ride-requests.php'],
    [$cDriver, '/offer-ride.php'],
    [$cFemale, '/my-bookings.php'],
];
$badRoutes = [];
foreach ($routesToCheck as [$cli, $path]) {
    $body = $cli->get($path);
    if ($cli->lastCode !== 200 || trim($body) === '' || hasPhpErrors($body)) {
        $badRoutes[] = "$path (HTTP {$cli->lastCode})";
    }
}
// Also check non-admin gets 403 on /admin/logs.php and /admin/messages.php
$cFemale->get('/admin/logs.php', false);
$fLogCode = $cFemale->lastCode;
$cFemale->get('/admin/messages.php', false);
$fMsgCode = $cFemale->lastCode;

$t12Ok = empty($badRoutes) && $fLogCode === 403 && $fMsgCode === 403;
record_test(12, 'All pages render HTTP 200 without PHP/SQL errors; non-admin blocked with 403', $t12Ok,
    "checked=" . count($routesToCheck) . " routes; failures=" . (empty($badRoutes) ? 'none' : implode(', ', $badRoutes)) . "; non-admin /admin/logs=$fLogCode, /admin/messages=$fMsgCode");

// Clean up temporary test records
cleanupTestData($pdo);

echo "\n=== RideShare Features v2 Acceptance Test Report ===\n";
foreach ($results as $r) {
    echo "$r\n";
}
echo "\nSummary: $pass passed, $fail failed (out of " . ($pass + $fail) . ")\n";
exit($fail > 0 ? 1 : 0);
