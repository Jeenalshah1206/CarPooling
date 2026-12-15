<?php
/**
 * admin/logs.php — System-wide Activity Audit Logs with filtering, 50/page pagination,
 * CSV (Excel) download, and print-ready PDF view.
 * Strict role check: admin only (403 for others).
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_login('admin');

$pdo = db();

$available_actions = [
    'user_registered',
    'ride_published',
    'ride_cancelled',
    'ride_completed',
    'passenger_confirmed_ride',
    'driver_reviewed',
    'booking_requested',
    'booking_accepted',
    'booking_rejected',
    'booking_cancelled_by_passenger',
    'booking_cancelled_by_driver',
    'urgent_relisted',
    'user_suspended',
    'user_activated',
    'vehicle_added',
    'vehicle_deleted',
];

$date_from = trim($_GET['date_from'] ?? '');
$date_to   = trim($_GET['date_to'] ?? '');
$action    = trim($_GET['action'] ?? 'all');
$q         = trim($_GET['q'] ?? '');
$export    = $_GET['export'] ?? '';
$page      = max(1, (int)($_GET['page'] ?? 1));

$conditions = ['1=1'];
$params     = [];

if ($date_from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from)) {
    $conditions[]         = "DATE(al.created_at) >= :date_from";
    $params[':date_from'] = $date_from;
} else {
    $date_from = '';
}

if ($date_to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to)) {
    $conditions[]       = "DATE(al.created_at) <= :date_to";
    $params[':date_to'] = $date_to;
} else {
    $date_to = '';
}

if ($action !== 'all' && $action !== '') {
    $conditions[]      = "al.action = :action";
    $params[':action'] = $action;
} else {
    $action = 'all';
}

if ($q !== '') {
    $conditions[] = "(u.name LIKE :q_name OR al.description LIKE :q_desc)";
    $params[':q_name'] = '%' . $q . '%';
    $params[':q_desc'] = '%' . $q . '%';
}

$where = implode(' AND ', $conditions);

$base_sql = "
    SELECT al.id,
           al.actor_id,
           al.actor_role,
           al.action,
           al.entity_type,
           al.entity_id,
           al.description,
           al.created_at,
           u.name AS actor_name
    FROM activity_logs al
    LEFT JOIN users u ON al.actor_id = u.id
    WHERE $where
    ORDER BY al.created_at DESC, al.id DESC
";

// ── Export: CSV (Excel) ───────────────────────────────────────────
if ($export === 'csv') {
    try {
        $stmt = $pdo->prepare($base_sql);
        $stmt->execute($params);

        $filename = 'rideshare-logs-' . date('Ymd') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        fputcsv($out, ['ID', 'Date & Time', 'Actor', 'Role', 'Action', 'Entity Type', 'Entity ID', 'Description']);

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($out, [
                $row['id'],
                fmt_log_datetime($row['created_at']),
                $row['actor_name'] ?: 'System',
                $row['actor_role'],
                $row['action'],
                $row['entity_type'],
                $row['entity_id'] ?? '',
                $row['description'],
            ]);
        }
        fclose($out);
        exit;
    } catch (Throwable $e) {
        error_log('[AdminLogs] CSV export failed: ' . $e->getMessage());
        flash_set('error', 'Failed to export CSV logs.');
        redirect('/admin/logs.php');
    }
}

// ── Export: Print-friendly PDF view ───────────────────────────────
if ($export === 'pdf') {
    try {
        $stmt = $pdo->prepare($base_sql . " LIMIT 1000");
        $stmt->execute($params);
    } catch (Throwable $e) {
        error_log('[AdminLogs] PDF export failed: ' . $e->getMessage());
        flash_set('error', 'Failed to generate printable report.');
        redirect('/admin/logs.php');
    }
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="UTF-8">
      <title>RideShare Activity Audit Logs — <?= date('d-m-Y') ?></title>
      <style>
        body { font-family: Arial, Helvetica, sans-serif; color: #1A2421; margin: 24px; font-size: 12px; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0F3D2E; padding-bottom: 12px; margin-bottom: 16px; }
        h1 { margin: 0; font-size: 20px; color: #0B2E25; }
        .subtitle { margin: 4px 0 0; color: #4A5A54; font-size: 12px; }
        .meta { text-align: right; font-size: 11px; color: #4A5A54; }
        .actions { margin-bottom: 16px; }
        .btn { display: inline-block; padding: 8px 14px; background: #0F3D2E; color: #fff; text-decoration: none; border-radius: 6px; border: none; cursor: pointer; font-weight: bold; font-size: 12px; margin-right: 8px; }
        .btn-back { background: #FAF6EE; color: #0B2E25; border: 1px solid #E5DFD1; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #D5CEBF; padding: 7px 9px; text-align: left; vertical-align: top; }
        th { background-color: #FAF6EE; color: #0B2E25; font-weight: bold; text-transform: uppercase; font-size: 10px; letter-spacing: 0.04em; }
        tr:nth-child(even) td { background-color: #FCFBF8; }
        @media print {
          @page { size: landscape; margin: 12mm; }
          .no-print { display: none !important; }
          body { margin: 0; }
        }
      </style>
    </head>
    <body>
      <div class="actions no-print">
        <button type="button" onclick="window.print()" class="btn">Print / Save as PDF</button>
        <a href="/admin/logs.php?<?= e(http_build_query(array_filter(['date_from' => $date_from, 'date_to' => $date_to, 'action' => $action !== 'all' ? $action : '', 'q' => $q]))) ?>" class="btn btn-back">&larr; Back to Logs</a>
      </div>

      <div class="header">
        <div>
          <h1>RideShare — Online Car Pooling System</h1>
          <p class="subtitle">System Activity Audit Log Report (DBMS Project Administration)</p>
        </div>
        <div class="meta">
          <div><strong>Generated on:</strong> <?= e(date('d-m-Y h:i A')) ?></div>
          <div><strong>Filters:</strong>
            <?= $date_from !== '' ? 'From ' . e($date_from) : 'All dates' ?>
            <?= $date_to !== '' ? ' to ' . e($date_to) : '' ?>
            | Action: <?= e($action) ?>
            <?= $q !== '' ? ' | Search: "' . e($q) . '"' : '' ?>
          </div>
        </div>
      </div>

      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Date &amp; Time</th>
            <th>Actor</th>
            <th>Role</th>
            <th>Action</th>
            <th>Entity</th>
            <th>Description</th>
          </tr>
        </thead>
        <tbody>
          <?php $count = 0; while ($row = $stmt->fetch(PDO::FETCH_ASSOC)): $count++; ?>
            <tr>
              <td><?= (int)$row['id'] ?></td>
              <td style="white-space:nowrap;"><?= e(fmt_log_datetime($row['created_at'])) ?></td>
              <td><?= e($row['actor_name'] ?: 'System') ?></td>
              <td><?= e($row['actor_role']) ?></td>
              <td><?= e($row['action']) ?></td>
              <td><?= e($row['entity_type']) ?><?= $row['entity_id'] ? ' #' . (int)$row['entity_id'] : '' ?></td>
              <td><?= e($row['description']) ?></td>
            </tr>
          <?php endwhile; ?>
          <?php if ($count === 0): ?>
            <tr><td colspan="7" style="text-align:center; padding:16px;">No matching activity records found.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>

      <script>
        window.addEventListener('load', function () {
          window.print();
        });
      </script>
    </body>
    </html>
    <?php
    exit;
}

// ── Standard Paginated Web View (50 per page) ─────────────────────
try {
    $result = paginate($base_sql, $params, $page, 50);
    $logs   = $result['items'];
} catch (Throwable $e) {
    error_log('[AdminLogs] Query error: ' . $e->getMessage());
    $result = ['items' => [], 'total' => 0, 'pages' => 1, 'page' => 1, 'per_page' => 50];
    $logs   = [];
    flash_set('error', 'Unable to load activity logs right now.');
}

$filterQuery = [
    'date_from' => $date_from,
    'date_to'   => $date_to,
    'action'    => $action,
    'q'         => $q,
];
$csvUrl = '/admin/logs.php?' . http_build_query(array_merge($filterQuery, ['export' => 'csv']));
$pdfUrl = '/admin/logs.php?' . http_build_query(array_merge($filterQuery, ['export' => 'pdf']));

$page_title = 'Activity Logs — Admin';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
    <div>
      <span class="text-xs font-bold uppercase tracking-wider text-[#DC2626] font-['Sora']">Admin Audit Trail</span>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0B2E25] font-['Sora'] mt-1">System Activity Logs</h1>
      <p class="text-[#4A5A54] text-sm mt-1">Chronological record of who did what, and when, across the platform.</p>
    </div>

    <div class="flex items-center gap-2.5 flex-wrap">
      <a href="<?= e($csvUrl) ?>" class="btn-pine py-2 px-4 text-xs uppercase tracking-wider">
        Export Excel (CSV)
      </a>
      <a href="<?= e($pdfUrl) ?>" target="_blank" class="btn-primary py-2 px-4 text-xs uppercase tracking-wider">
        Export PDF
      </a>
    </div>
  </div>

  <?php include __DIR__ . '/_nav.php'; ?>
  <?php render_flash(); ?>

  <!-- Filter Bar -->
  <div class="card p-5 mb-6">
    <form action="/admin/logs.php" method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 items-end">
      <div>
        <label for="date_from" class="form-label">Date From</label>
        <input type="date" id="date_from" name="date_from" value="<?= e($date_from) ?>" class="form-input">
      </div>
      <div>
        <label for="date_to" class="form-label">Date To</label>
        <input type="date" id="date_to" name="date_to" value="<?= e($date_to) ?>" class="form-input">
      </div>
      <div>
        <label for="action" class="form-label">Action Type</label>
        <select id="action" name="action" class="form-input bg-white">
          <option value="all" <?= $action === 'all' ? 'selected' : '' ?>>All Actions</option>
          <?php foreach ($available_actions as $act): ?>
            <option value="<?= e($act) ?>" <?= $action === $act ? 'selected' : '' ?>><?= e($act) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="q" class="form-label">Search User / Text</label>
        <input type="text" id="q" name="q" value="<?= e($q) ?>" placeholder="Name or description..." class="form-input">
      </div>
      <div class="flex items-center gap-2">
        <button type="submit" class="btn-primary py-2.5 px-5 text-xs uppercase tracking-wider">Filter</button>
        <?php if ($date_from !== '' || $date_to !== '' || $action !== 'all' || $q !== ''): ?>
          <a href="/admin/logs.php" class="btn-secondary py-2.5 px-4 text-xs">Clear</a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <!-- Logs Table -->
  <div class="card p-0 overflow-hidden">
    <div class="px-5 py-3 bg-[#FAF6EE] border-b border-[#E5DFD1] flex items-center justify-between text-xs font-semibold text-[#4A5A54]">
      <span>Showing <?= count($logs) ?> of <?= (int)$result['total'] ?> log entries (50 per page)</span>
      <span>Timezone: Asia/Kolkata</span>
    </div>

    <?php if (empty($logs)): ?>
      <div class="p-12 text-center">
        <h3 class="text-lg font-bold text-[#0B2E25] font-['Sora'] mb-1">No Activity Logs Found</h3>
        <p class="text-sm text-[#4A5A54]">No recorded system events match your current filters.</p>
      </div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="bg-[#FAF6EE] border-b border-[#E5DFD1] text-xs uppercase font-bold text-[#4A5A54] tracking-wider font-['Sora']">
            <tr>
              <th class="px-5 py-3.5">Date &amp; Time</th>
              <th class="px-5 py-3.5">Actor</th>
              <th class="px-5 py-3.5">Action</th>
              <th class="px-5 py-3.5">Description</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[#E5DFD1]">
            <?php foreach ($logs as $log): ?>
              <tr class="hover:bg-[#FAF6EE]/60 transition-colors">
                <td class="px-5 py-3.5 text-xs text-[#4A5A54] whitespace-nowrap tabular-nums">
                  <?= e(fmt_log_datetime($log['created_at'])) ?>
                </td>
                <td class="px-5 py-3.5 whitespace-nowrap">
                  <div class="font-bold text-[#0B2E25] text-xs"><?= e($log['actor_name'] ?: 'System') ?></div>
                  <span class="inline-block mt-0.5 px-2 py-0.5 rounded bg-[#FAF6EE] border border-[#E5DFD1] text-[10px] font-bold uppercase text-[#4A5A54]">
                    <?= e($log['actor_role']) ?>
                  </span>
                </td>
                <td class="px-5 py-3.5 whitespace-nowrap">
                  <span class="px-2.5 py-1 rounded-full bg-[#FFF6DB] border border-[#FFE699] text-[#0F3D2E] text-[11px] font-bold font-mono">
                    <?= e($log['action']) ?>
                  </span>
                </td>
                <td class="px-5 py-3.5 text-xs text-[#1A2421]">
                  <?= e($log['description']) ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="px-5 pb-4">
        <?= render_pagination($result['page'], $result['pages'], $filterQuery) ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
