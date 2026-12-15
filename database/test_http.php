<?php
/**
 * HTTP smoke test — checks that pages return expected status codes.
 * Run: php database/test_http.php
 */
$base = 'http://localhost:8000';
$tests = [
    ['GET', '/login.php',     200, 'Sign In'],
    ['GET', '/register.php',  200, 'Create Account'],
    // Protected pages should redirect to login (302)
    ['GET', '/dashboard.php', 302, null],
    // logout.php GET should redirect to index (302)
    ['GET', '/logout.php',    302, null],
];

$pass = 0; $fail = 0;
echo "=== HTTP Smoke Tests ===\n";

foreach ($tests as [$method, $path, $expectedStatus, $expectedTitle]) {
    $ctx = stream_context_create(['http' => [
        'method'          => $method,
        'follow_location' => 0,
        'ignore_errors'   => true,
        'timeout'         => 5,
    ]]);
    $body    = @file_get_contents($base . $path, false, $ctx);
    $headers = $http_response_header ?? [];
    $status  = 0;
    foreach ($headers as $h) {
        if (preg_match('/HTTP\/\S+ (\d+)/', $h, $m)) { $status = (int)$m[1]; break; }
    }

    $statusOk = ($status === $expectedStatus);
    $titleOk  = !$expectedTitle || str_contains((string)$body, "<title>$expectedTitle");
    $ok = $statusOk && $titleOk;

    $icon = $ok ? 'PASS' : 'FAIL';
    $detail = "HTTP $status";
    if (!$statusOk) $detail .= " (expected $expectedStatus)";
    if ($expectedTitle && !$titleOk) $detail .= " | title not found: '$expectedTitle'";

    echo "[$icon] $method $path — $detail\n";
    $ok ? $pass++ : $fail++;
}

echo "\nResult: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
