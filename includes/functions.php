<?php
/**
 * General utility functions, constants, activity logging, and pagination helpers.
 */

if (!defined('URGENT_WINDOW_MINUTES')) {
    define('URGENT_WINDOW_MINUTES', 30);
}

/** Safely escape a value for HTML output. */
function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

/** Redirect to a URL and exit. */
function redirect(string $url): never {
    header('Location: ' . $url);
    exit;
}

/** Format a DATETIME string for display (e.g. "28 Oct 2026, 14:30"). */
function fmt_datetime(string $dt): string {
    try {
        return (new DateTimeImmutable($dt))->format('d M Y, H:i');
    } catch (Exception) {
        return e($dt);
    }
}

/** Format a DATETIME string as date only (e.g. "28 Oct 2026"). */
function fmt_date(string $dt): string {
    try {
        return (new DateTimeImmutable($dt))->format('d M Y');
    } catch (Exception) {
        return e($dt);
    }
}

/** Format a DATETIME/TIMESTAMP string as d-m-Y h:i A (for activity logs). */
function fmt_log_datetime(string $dt): string {
    try {
        return (new DateTimeImmutable($dt))->format('d-m-Y h:i A');
    } catch (Exception) {
        return e($dt);
    }
}

/** Format money (e.g. "₹ 250.00"). */
function fmt_money(string|float $amount, string $symbol = '₹'): string {
    return $symbol . ' ' . number_format((float)$amount, 2);
}

/** Alias for fmt_money() */
function format_currency(string|float $amount, string $symbol = '₹'): string {
    return fmt_money($amount, $symbol);
}

/** Human-readable label for vehicle categories. */
function vehicle_category_label(?string $category): string {
    return match ($category) {
        'two_wheeler'   => 'Two-wheeler',
        'three_wheeler' => 'Three-wheeler',
        'four_wheeler'  => 'Four-wheeler',
        default         => 'Four-wheeler',
    };
}

/** Human-readable label for ride gender preference. */
function gender_preference_label(?string $pref): string {
    return match ($pref) {
        'female' => 'Female passengers only',
        'male'   => 'Male passengers only',
        default  => 'Anyone',
    };
}

/**
 * Return a Tailwind badge class for a booking/ride/user status.
 */
function status_badge(string $status): array {
    return match ($status) {
        'published'  => ['bg' => 'bg-green-100',  'text' => 'text-green-800'],
        'confirmed'  => ['bg' => 'bg-green-100',  'text' => 'text-green-800'],
        'active'     => ['bg' => 'bg-green-100',  'text' => 'text-green-800'],
        'pending'    => ['bg' => 'bg-amber-100',  'text' => 'text-amber-800'],
        'completed'  => ['bg' => 'bg-blue-100',   'text' => 'text-blue-800'],
        'rejected'   => ['bg' => 'bg-red-100',    'text' => 'text-red-800'],
        'suspended'  => ['bg' => 'bg-red-100',    'text' => 'text-red-800'],
        'cancelled'  => ['bg' => 'bg-gray-100',   'text' => 'text-gray-600'],
        default      => ['bg' => 'bg-gray-100',   'text' => 'text-gray-600'],
    };
}

/** Render a status badge <span>. */
function render_badge(string $status): string {
    $b = status_badge($status);
    return sprintf(
        '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold %s %s capitalize">%s</span>',
        $b['bg'], $b['text'], e($status)
    );
}

/**
 * Flash message helpers.
 * Store a one-time message in session; retrieve and clear it on next page.
 */
function flash_set(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_get(): ?array {
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/** Render the flash message if one exists. */
function render_flash(): void {
    $flash = flash_get();
    if ($flash === null) return;

    $style = match ($flash['type']) {
        'success' => 'bg-[#E8F5E9] border-[#C8E6C9] text-[#1B5E20]',
        'error'   => 'bg-[#FEE2E2] border-[#FECACA] text-[#991B1B]',
        'warning' => 'bg-[#FFF6DB] border-[#FFE699] text-[#9A6700]',
        default   => 'bg-[#FFF6DB] border-[#FFE699] text-[#9A6700]',
    };

    printf(
        '<div class="p-4 mb-6 rounded-xl border flex items-center justify-between text-sm shadow-sm %s" role="alert">
           <span class="font-medium">%s</span>
           <button type="button" onclick="this.parentElement.remove()" class="opacity-70 hover:opacity-100 font-bold ml-4">&times;</button>
         </div>',
        $style,
        e($flash['message'])
    );
}

/**
 * Record an activity audit log entry.
 * Call inside the same DB transaction as the state-changing operation.
 */
function log_activity(
    PDO $pdo,
    ?int $actorId,
    string $actorRole,
    string $action,
    string $entityType,
    ?int $entityId,
    string $description
): void {
    $allowedRoles = ['passenger', 'driver', 'admin', 'system'];
    if (!in_array($actorRole, $allowedRoles, true)) {
        $actorRole = 'system';
    }
    $cleanDesc = mb_substr(trim($description), 0, 255);
    $stmt = $pdo->prepare("
        INSERT INTO activity_logs (actor_id, actor_role, action, entity_type, entity_id, description)
        VALUES (:actor_id, :actor_role, :action, :entity_type, :entity_id, :description)
    ");
    $stmt->execute([
        ':actor_id'    => $actorId,
        ':actor_role'  => $actorRole,
        ':action'      => mb_substr($action, 0, 60),
        ':entity_type' => mb_substr($entityType, 0, 30),
        ':entity_id'   => $entityId,
        ':description' => $cleanDesc,
    ]);
}

/**
 * Paginate a list query safely with LIMIT/OFFSET.
 * Returns ['items' => array, 'total' => int, 'pages' => int, 'page' => int, 'per_page' => int]
 */
function paginate(string $sql, array $params, int $page, int $per_page = 15): array {
    $pdo      = db();
    $per_page = max(1, min(100, $per_page));
    $count    = $pdo->prepare("SELECT COUNT(*) FROM ($sql) AS sub");
    $count->execute($params);
    $total  = (int)$count->fetchColumn();
    $pages  = max(1, (int)ceil($total / $per_page));
    $page   = max(1, min($page, $pages));
    $offset = ($page - 1) * $per_page;

    $stmt = $pdo->prepare("$sql LIMIT $per_page OFFSET $offset");
    $stmt->execute($params);
    return [
        'items'    => $stmt->fetchAll(),
        'total'    => $total,
        'pages'    => $pages,
        'page'     => $page,
        'per_page' => $per_page,
    ];
}

/**
 * Render accessible pagination controls preserving existing query parameters.
 */
function render_pagination(int $page, int $pages, array $queryParams = []): string {
    if ($pages <= 1) {
        return '';
    }
    unset($queryParams['page']);
    $buildUrl = static function (int $targetPage) use ($queryParams): string {
        $params = array_merge($queryParams, ['page' => $targetPage]);
        return '?' . http_build_query($params);
    };

    $html = '<nav class="flex flex-wrap items-center justify-between gap-3 mt-6 pt-4 border-t border-[#E5DFD1]" aria-label="Pagination">';
    $html .= '<span class="text-xs text-[#4A5A54] font-medium">Page <strong class="text-[#0B2E25]">' . $page . '</strong> of <strong class="text-[#0B2E25]">' . $pages . '</strong></span>';
    $html .= '<div class="flex items-center gap-1.5">';

    if ($page > 1) {
        $html .= '<a href="' . e($buildUrl($page - 1)) . '" class="px-3 py-1.5 rounded-lg border border-[#E5DFD1] bg-white text-xs font-semibold text-[#0B2E25] hover:bg-[#FAF6EE]">&larr; Prev</a>';
    }

    $start = max(1, $page - 2);
    $end   = min($pages, $page + 2);
    for ($i = $start; $i <= $end; $i++) {
        $active = ($i === $page)
            ? 'bg-[#0F3D2E] text-white border-[#0F3D2E]'
            : 'bg-white text-[#0B2E25] border-[#E5DFD1] hover:bg-[#FAF6EE]';
        $html .= '<a href="' . e($buildUrl($i)) . '" class="px-3 py-1.5 rounded-lg border text-xs font-bold ' . $active . '">' . $i . '</a>';
    }

    if ($page < $pages) {
        $html .= '<a href="' . e($buildUrl($page + 1)) . '" class="px-3 py-1.5 rounded-lg border border-[#E5DFD1] bg-white text-xs font-semibold text-[#0B2E25] hover:bg-[#FAF6EE]">Next &rarr;</a>';
    }

    $html .= '</div></nav>';
    return $html;
}

/**
 * Validate passenger exact pickup location (coordinates and/or Google Maps URL + optional landmark).
 * Returns ['ok' => bool, 'error' => ?string, 'lat' => ?float, 'lng' => ?float, 'maps_url' => ?string, 'address' => ?string].
 */
function validate_pickup_location(string $latRaw, string $lngRaw, string $mapsUrlRaw, string $addressRaw = ''): array {
    $latRaw     = trim($latRaw);
    $lngRaw     = trim($lngRaw);
    $mapsUrlRaw = trim($mapsUrlRaw);
    $addressRaw = trim($addressRaw);

    $lat     = null;
    $lng     = null;
    $mapsUrl = null;
    $address = $addressRaw !== '' ? mb_substr($addressRaw, 0, 255) : null;

    if ($latRaw !== '' || $lngRaw !== '') {
        if ($latRaw === '' || $lngRaw === '' || !is_numeric($latRaw) || !is_numeric($lngRaw)) {
            return ['ok' => false, 'error' => 'Invalid pickup coordinates. Please capture your GPS location again or paste a Google Maps link.', 'lat' => null, 'lng' => null, 'maps_url' => null, 'address' => $address];
        }
        $latVal = (float)$latRaw;
        $lngVal = (float)$lngRaw;
        if (!is_finite($latVal) || !is_finite($lngVal) || $latVal < -90 || $latVal > 90 || $lngVal < -180 || $lngVal > 180) {
            return ['ok' => false, 'error' => 'Pickup coordinates are out of valid range (-90..90, -180..180).', 'lat' => null, 'lng' => null, 'maps_url' => null, 'address' => $address];
        }
        $lat = round($latVal, 7);
        $lng = round($lngVal, 7);
    }

    if ($mapsUrlRaw !== '') {
        if (mb_strlen($mapsUrlRaw) > 500 || stripos($mapsUrlRaw, 'https://') !== 0 || !filter_var($mapsUrlRaw, FILTER_VALIDATE_URL)) {
            return ['ok' => false, 'error' => 'Google Maps link must be a valid https:// URL.', 'lat' => null, 'lng' => null, 'maps_url' => null, 'address' => $address];
        }
        $parts = parse_url($mapsUrlRaw);
        $host  = strtolower($parts['host'] ?? '');
        $path  = $parts['path'] ?? '';
        $isAllowedGoogleMaps = (
            $host === 'maps.app.goo.gl'
            || $host === 'maps.google.com'
            || (($host === 'www.google.com' || $host === 'google.com' || $host === 'goo.gl') && str_starts_with($path, '/maps'))
        );
        if (!$isAllowedGoogleMaps) {
            return ['ok' => false, 'error' => 'Only Google Maps links (maps.app.goo.gl, google.com/maps, maps.google.com, goo.gl/maps) are allowed.', 'lat' => null, 'lng' => null, 'maps_url' => null, 'address' => $address];
        }
        $mapsUrl = $mapsUrlRaw;
    }

    if ($lat === null && $mapsUrl === null) {
        return ['ok' => false, 'error' => 'Please share your exact pickup location using "Use my current location" or by pasting a Google Maps link.', 'lat' => null, 'lng' => null, 'maps_url' => null, 'address' => $address];
    }

    return ['ok' => true, 'error' => null, 'lat' => $lat, 'lng' => $lng, 'maps_url' => $mapsUrl, 'address' => $address];
}

/**
 * Build Google Maps driving directions URL for driver navigation, or return stored Maps URL.
 */
function pickup_directions_url(string|float|null $lat, string|float|null $lng, ?string $mapsUrl): ?string {
    if ($lat !== null && $lat !== '' && $lng !== null && $lng !== '') {
        return 'https://www.google.com/maps/dir/?api=1&destination=' . number_format((float)$lat, 7, '.', '') . ',' . number_format((float)$lng, 7, '.', '') . '&travelmode=driving';
    }
    if (!empty($mapsUrl)) {
        return $mapsUrl;
    }
    return null;
}

/**
 * Build Google Maps view/preview URL for passenger display.
 */
function pickup_view_url(string|float|null $lat, string|float|null $lng, ?string $mapsUrl): ?string {
    if ($lat !== null && $lat !== '' && $lng !== null && $lng !== '') {
        return 'https://www.google.com/maps/search/?api=1&query=' . number_format((float)$lat, 7, '.', '') . ',' . number_format((float)$lng, 7, '.', '');
    }
    if (!empty($mapsUrl)) {
        return $mapsUrl;
    }
    return null;
}

/**
 * Automatically expire published rides whose departure_at time has passed,
 * and cancel their pending/confirmed bookings so drivers & passengers are freed.
 */
function expire_past_rides(PDO $pdo): void {
    try {
        $expiredIds = $pdo->query("
            SELECT id FROM rides
            WHERE status = 'published' AND departure_at <= NOW()
        ")->fetchAll(PDO::FETCH_COLUMN);

        if (empty($expiredIds)) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($expiredIds), '?'));
        $pdo->prepare("
            UPDATE rides
            SET status = 'cancelled', urgent_until = NULL
            WHERE id IN ($placeholders) AND status = 'published'
        ")->execute($expiredIds);

        $pdo->prepare("
            UPDATE bookings
            SET status = 'cancelled'
            WHERE ride_id IN ($placeholders) AND status IN ('pending', 'confirmed')
        ")->execute($expiredIds);
    } catch (Throwable $e) {
        error_log('[ExpirePastRides] Failed: ' . $e->getMessage());
    }
}
