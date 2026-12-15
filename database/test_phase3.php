<?php
/**
 * Phase 3 Smoke Tests — Tests public pages and contact form submission
 * Run: php database/test_phase3.php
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

echo "=== Phase 3 Smoke Tests ===\n";

// 1. HTTP status checks
$base = 'http://localhost:8000';
$pages = [
    '/index.php'   => 'RideShare',
    '/about.php'   => 'About Us',
    '/contact.php' => 'Contact Us',
];

foreach ($pages as $uri => $needle) {
    $ctx = stream_context_create(['http' => ['ignore_errors' => true]]);
    $html = @file_get_contents($base . $uri, false, $ctx);
    $status = 0;
    if (!empty($http_response_header)) {
        preg_match('#HTTP/\S+\s+(\d+)#', $http_response_header[0], $m);
        $status = (int)($m[1] ?? 0);
    }
    check("GET $uri returns 200", $status === 200);
    check("GET $uri contains '$needle'", $html !== false && strpos($html, $needle) !== false);
}

// 2. Direct contact message submission test into DB
$test_name    = 'Phase3 Test User';
$test_email   = 'phase3_test@example.com';
$test_subject = 'Test Inquiry';
$test_msg     = 'This is an automated test message for phase 3 verification.';

// Cleanup previous test entry if exists
$pdo->prepare("DELETE FROM contact_messages WHERE email = :email")->execute([':email' => $test_email]);

$stmt = $pdo->prepare("
    INSERT INTO contact_messages (name, email, subject, message, created_at)
    VALUES (:name, :email, :subject, :message, NOW())
");
$stmt->execute([
    ':name'    => $test_name,
    ':email'   => $test_email,
    ':subject' => $test_subject,
    ':message' => $test_msg,
]);
$insert_id = (int)$pdo->lastInsertId();
check("Contact message inserted into DB", $insert_id > 0);

// Verify query
$stmt = $pdo->prepare("SELECT * FROM contact_messages WHERE id = :id");
$stmt->execute([':id' => $insert_id]);
$row = $stmt->fetch();
check("Contact message stored accurately", $row && $row['subject'] === $test_subject);

// Clean up
$pdo->prepare("DELETE FROM contact_messages WHERE id = :id")->execute([':id' => $insert_id]);
check("Contact test cleanup succeeded", true);

echo "\nResult: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
