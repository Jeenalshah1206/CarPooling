<?php
/**
 * CSRF token helpers.
 * Include this before using csrf_token() or csrf_field().
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/** Return (and generate) the current CSRF token for this session. */
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Echo a hidden input carrying the CSRF token. */
function csrf_field(): void {
    echo '<input type="hidden" name="csrf_token" value="'
        . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Validate the CSRF token from a POST request.
 * Dies with 403 if the token is missing or wrong.
 */
function csrf_verify(): void {
    $submitted = $_POST['csrf_token'] ?? '';
    if (!hash_equals(csrf_token(), $submitted)) {
        http_response_code(403);
        die('Invalid security token. Please go back and try again.');
    }
}

/** Alias for csrf_verify() */
function verify_csrf_or_die(): void {
    csrf_verify();
}
