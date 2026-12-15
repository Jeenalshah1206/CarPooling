<?php
/**
 * admin/rides.php — Manage system ride listings with activity logging & pagination
 * Strict role check: admin only.
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_login('admin');

$pdo = db();
$admin_id   = current_user_id();
$admin_name = $_SESSION['user_name'] ?? 'Admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();

    $ride_id = (int)($_POST['ride_id'] ?? 0);
    $action  = $_POST['action'] ?? '';

    if ($ride_id > 0 && $action === 'cancel') {
        try {
            $pdo->beginTransaction();

            $r_get = $pdo->prepare("SELECT id, origin, destination, status FROM rides WHERE id = :id FOR UPDATE");
            $r_get->execute([':id' => $ride_id]);
            $ride = $r_get->fetch();

            if (!$ride) {
                $pdo->rollBack();
                flash_set('error', 'Ride not found.');
            } elseif ($ride['status'] !== 'published') {
                $pdo->rollBack();
                flash_set('error', 'Only published rides can be cancelled.');
            } else {
                $upd = $pdo->prepare("UPDATE rides SET status = 'cancelled', urgent_until = NULL WHERE id = :id");
                $upd->execute([':id' => $ride_id]);

                $b_upd = $pdo->prepare("UPDATE bookings SET status = 'cancelled' WHERE ride_id = :rid AND status IN ('pending', 'confirmed')");
                $b_upd->execute([':rid' => $ride_id]);

                log_activity(
                    $pdo,
                    $admin_id,
                    'admin',
                    'ride_cancelled',
                    'ride',
                    $ride_id,
                    "Admin {$admin_name} cancelled ride #{$ride_id}: {$ride['origin']} -> {$ride['destination']}"
                );

                $pdo->commit();
                flash_set('success', 'Ride listing #' . $ride_id . ' has been cancelled by admin.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[AdminRides] Cancel error: ' . $e->getMessage());
            flash_set('error', 'Failed to cancel the ride.');
        }
    }
    redirect('/admin/rides.php');
}

$status_filter = $_GET['status'] ?? 'all';
$q             = trim($_GET['q'] ?? '');
$page          = max(1, (int)($_GET['page'] ?? 1));

$conditions = ['1=1'];
$params     = [];

if ($status_filter !== 'all' && in_array($status_filter, ['published', 'completed', 'cancelled'], true)) {
    $conditions[]      = "r.status = :status";
    $params[':status'] = $status_filter;
} else {
    $status_filter = 'all';
}

if ($q !== '') {
    $conditions[] = "(r.origin LIKE :q1 OR r.destination LIKE :q2 OR u.name LIKE :q3)";
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
    $params[':q3'] = '%' . $q . '%';
}

$where = implode(' AND ', $conditions);
$sql   = "
    SELECT r.*,
           u.name AS driver_name, u.email AS driver_email,
           v.vehicle_category, v.make_model AS vehicle_name,
           (SELECT COUNT(*) FROM bookings b WHERE b.ride_id = r.id) AS bookings_count
    FROM rides r
    JOIN users u ON r.driver_id = u.id
    LEFT JOIN vehicles v ON r.vehicle_id = v.id
    WHERE $where
    ORDER BY r.id DESC
";

try {
    $result = paginate($sql, $params, $page, 20);
    $rides  = $result['items'];
} catch (Throwable $e) {
    error_log('[AdminRides] Query error: ' . $e->getMessage());
    $result = ['items' => [], 'total' => 0, 'pages' => 1, 'page' => 1, 'per_page' => 20];
    $rides  = [];
    flash_set('error', 'Unable to load rides.');
}

$page_title = 'Manage Rides — Admin';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container">
  <div class="mb-6">
    <span class="text-xs font-bold uppercase tracking-wider text-[#DC2626] font-['Sora']">Admin Portal</span>
    <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0B2E25] font-['Sora'] mt-1">Ride Listings Management</h1>
    <p class="text-[#4A5A54] text-sm mt-1">Review all published, completed, or cancelled rides across the platform.</p>
  </div>

  <?php include __DIR__ . '/_nav.php'; ?>
  <?php render_flash(); ?>

  <div class="card p-4 sm:p-5 mb-6 flex flex-col sm:flex-row gap-4 items-center justify-between">
    <form action="/admin/rides.php" method="GET" class="flex flex-1 items-center gap-3 w-full sm:w-auto flex-wrap">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search route or driver name..." class="form-input sm:w-72">
      <select name="status" class="form-input sm:w-44 bg-white">
        <option value="all"       <?= $status_filter === 'all' ? 'selected' : '' ?>>All Statuses</option>
        <option value="published" <?= $status_filter === 'published' ? 'selected' : '' ?>>Published</option>
        <option value="completed" <?= $status_filter === 'completed' ? 'selected' : '' ?>>Completed</option>
        <option value="cancelled" <?= $status_filter === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
      </select>
      <button type="submit" class="btn-primary py-2.5 px-4 text-xs uppercase tracking-wider">Filter</button>
      <?php if ($q !== '' || $status_filter !== 'all'): ?>
        <a href="/admin/rides.php" class="text-xs text-[#4A5A54] hover:underline">Clear</a>
      <?php endif; ?>
    </form>
    <div class="text-xs font-semibold text-[#4A5A54]">
      Total: <?= (int)$result['total'] ?> listings
    </div>
  </div>

  <div class="card p-0 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-left text-sm">
        <thead class="bg-[#FAF6EE] border-b border-[#E5DFD1] text-xs uppercase font-bold text-[#4A5A54] tracking-wider font-['Sora']">
          <tr>
            <th class="px-6 py-3.5">ID / Route</th>
            <th class="px-6 py-3.5">Driver &amp; Vehicle</th>
            <th class="px-6 py-3.5">Departure</th>
            <th class="px-6 py-3.5">Seats &amp; Price</th>
            <th class="px-6 py-3.5">Status</th>
            <th class="px-6 py-3.5 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-[#E5DFD1]">
          <?php foreach ($rides as $r): ?>
            <tr class="hover:bg-[#FAF6EE]/60 transition-colors">
              <td class="px-6 py-4">
                <span class="text-xs text-[#7A8D86] font-mono">#<?= $r['id'] ?></span>
                <div class="font-bold text-[#0B2E25] mt-0.5">
                  <?= e($r['origin']) ?> &rarr; <?= e($r['destination']) ?>
                </div>
                <?php if (($r['gender_preference'] ?? 'any') !== 'any'): ?>
                  <span class="text-[11px] font-semibold text-[#9A6700]"><?= e(gender_preference_label($r['gender_preference'])) ?></span>
                <?php endif; ?>
              </td>
              <td class="px-6 py-4">
                <div class="font-semibold text-[#0B2E25]"><?= e($r['driver_name']) ?></div>
                <div class="text-xs text-[#4A5A54]">
                  <?= $r['vehicle_name'] ? e(vehicle_category_label($r['vehicle_category'] ?? 'four_wheeler') . ' — ' . $r['vehicle_name']) : e($r['driver_email']) ?>
                </div>
              </td>
              <td class="px-6 py-4 text-xs text-[#4A5A54]">
                <?= date('d-m-Y h:i A', strtotime($r['departure_at'])) ?>
              </td>
              <td class="px-6 py-4 text-xs">
                <div><strong><?= (int)$r['available_seats'] ?></strong>/<?= (int)$r['total_seats'] ?> seats avail</div>
                <div class="text-[#0B2E25] font-bold mt-0.5"><?= format_currency($r['price_per_seat']) ?></div>
              </td>
              <td class="px-6 py-4">
                <?= render_badge($r['status']) ?>
              </td>
              <td class="px-6 py-4 text-right space-x-2">
                <a href="/ride-details.php?id=<?= $r['id'] ?>" class="text-xs text-[#0F3D2E] hover:underline font-semibold" target="_blank">View</a>
                <?php if ($r['status'] === 'published'): ?>
                  <form action="/admin/rides.php" method="POST" class="inline" onsubmit="return confirm('Cancel this ride listing as admin?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="ride_id" value="<?= $r['id'] ?>">
                    <input type="hidden" name="action" value="cancel">
                    <button type="submit" class="text-xs text-red-600 hover:text-red-800 font-semibold px-2 py-1 rounded hover:bg-red-50">
                      Cancel
                    </button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="px-6 pb-4">
      <?= render_pagination($result['page'], $result['pages'], ['q' => $q, 'status' => $status_filter]) ?>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
