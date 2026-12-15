<?php
/**
 * admin/users.php — Manage system users with activity logging and pagination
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

    $target_uid = (int)($_POST['user_id'] ?? 0);
    $action     = $_POST['action'] ?? '';

    if ($target_uid > 0 && in_array($action, ['suspend', 'activate', 'set_role'], true)) {
        if ($target_uid === $admin_id) {
            flash_set('error', 'You cannot modify your own admin status or role here.');
        } else {
            try {
                $pdo->beginTransaction();

                $u_stmt = $pdo->prepare("SELECT id, name, role, status FROM users WHERE id = :id FOR UPDATE");
                $u_stmt->execute([':id' => $target_uid]);
                $target_user = $u_stmt->fetch();

                if (!$target_user) {
                    $pdo->rollBack();
                    flash_set('error', 'User not found.');
                } elseif (in_array($action, ['suspend', 'activate'], true)) {
                    $new_status = ($action === 'suspend') ? 'suspended' : 'active';
                    $upd = $pdo->prepare("UPDATE users SET status = :st WHERE id = :id");
                    $upd->execute([':st' => $new_status, ':id' => $target_uid]);

                    $log_action = ($action === 'suspend') ? 'user_suspended' : 'user_activated';
                    $verb       = ($action === 'suspend') ? 'suspended' : 'activated';
                    log_activity(
                        $pdo,
                        $admin_id,
                        'admin',
                        $log_action,
                        'user',
                        $target_uid,
                        "Admin {$admin_name} {$verb} user {$target_user['name']} (#{$target_uid})"
                    );

                    $pdo->commit();
                    flash_set('success', 'User #' . $target_uid . ' has been updated to ' . $new_status . '.');
                } elseif ($action === 'set_role') {
                    $new_role = $_POST['new_role'] ?? '';
                    if (!in_array($new_role, ['passenger', 'driver'], true)) {
                        $pdo->rollBack();
                        flash_set('error', 'Invalid role selected.');
                    } else {
                        $upd = $pdo->prepare("UPDATE users SET role = :r WHERE id = :id");
                        $upd->execute([':r' => $new_role, ':id' => $target_uid]);

                        log_activity(
                            $pdo,
                            $admin_id,
                            'admin',
                            'user_activated',
                            'user',
                            $target_uid,
                            "Admin {$admin_name} changed role of {$target_user['name']} (#{$target_uid}) to {$new_role}"
                        );

                        $pdo->commit();
                        flash_set('success', 'User #' . $target_uid . ' role updated to ' . $new_role . '.');
                    }
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[AdminUsers] Update failed: ' . $e->getMessage());
                flash_set('error', 'Database error while updating user.');
            }
        }
    }
    redirect('/admin/users.php');
}

$q    = trim($_GET['q'] ?? '');
$role = $_GET['role'] ?? 'all';
$page = max(1, (int)($_GET['page'] ?? 1));

$conditions = ['1=1'];
$params     = [];

if ($q !== '') {
    $conditions[] = "(name LIKE :q1 OR email LIKE :q2 OR phone LIKE :q3)";
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
    $params[':q3'] = '%' . $q . '%';
}

if ($role !== 'all' && in_array($role, ['passenger', 'driver', 'admin'], true)) {
    $conditions[]    = "role = :role";
    $params[':role'] = $role;
} else {
    $role = 'all';
}

$where = implode(' AND ', $conditions);
$sql   = "
    SELECT u.*,
           (SELECT COUNT(*) FROM rides r WHERE r.driver_id = u.id) AS rides_offered,
           (SELECT COUNT(*) FROM bookings b WHERE b.passenger_id = u.id) AS bookings_count
    FROM users u
    WHERE $where
    ORDER BY u.id DESC
";

try {
    $result = paginate($sql, $params, $page, 20);
    $users  = $result['items'];
} catch (Throwable $e) {
    error_log('[AdminUsers] Query failed: ' . $e->getMessage());
    $result = ['items' => [], 'total' => 0, 'pages' => 1, 'page' => 1, 'per_page' => 20];
    $users  = [];
    flash_set('error', 'Unable to load users.');
}

$page_title = 'Manage Users — Admin';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container">
  <div class="mb-6">
    <span class="text-xs font-bold uppercase tracking-wider text-[#DC2626] font-['Sora']">Admin Portal</span>
    <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0B2E25] font-['Sora'] mt-1">User Management</h1>
    <p class="text-[#4A5A54] text-sm mt-1">Search, monitor, and manage platform accounts, roles, and suspensions.</p>
  </div>

  <?php include __DIR__ . '/_nav.php'; ?>
  <?php render_flash(); ?>

  <!-- Filter Controls -->
  <div class="card p-4 sm:p-5 mb-6 flex flex-col sm:flex-row gap-4 items-center justify-between">
    <form action="/admin/users.php" method="GET" class="flex flex-1 items-center gap-3 w-full sm:w-auto flex-wrap">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search name, email, or phone..."
             class="form-input sm:w-72">
      <select name="role" class="form-input sm:w-44 bg-white">
        <option value="all"       <?= $role === 'all' ? 'selected' : '' ?>>All Roles</option>
        <option value="passenger" <?= $role === 'passenger' ? 'selected' : '' ?>>Passengers</option>
        <option value="driver"    <?= $role === 'driver' ? 'selected' : '' ?>>Drivers</option>
        <option value="admin"     <?= $role === 'admin' ? 'selected' : '' ?>>Admins</option>
      </select>
      <button type="submit" class="btn-primary py-2.5 px-4 text-xs uppercase tracking-wider">Filter</button>
      <?php if ($q !== '' || $role !== 'all'): ?>
        <a href="/admin/users.php" class="text-xs text-[#4A5A54] hover:underline">Clear</a>
      <?php endif; ?>
    </form>
    <div class="text-xs font-semibold text-[#4A5A54]">
      Total: <?= (int)$result['total'] ?> accounts
    </div>
  </div>

  <!-- Users Table -->
  <div class="card p-0 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-left text-sm">
        <thead class="bg-[#FAF6EE] border-b border-[#E5DFD1] text-xs uppercase font-bold text-[#4A5A54] tracking-wider font-['Sora']">
          <tr>
            <th class="px-6 py-3.5">User</th>
            <th class="px-6 py-3.5">Role &amp; Gender</th>
            <th class="px-6 py-3.5">Activity</th>
            <th class="px-6 py-3.5">Status</th>
            <th class="px-6 py-3.5">Joined</th>
            <th class="px-6 py-3.5 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-[#E5DFD1]">
          <?php foreach ($users as $u): ?>
            <tr class="hover:bg-[#FAF6EE]/60 transition-colors">
              <td class="px-6 py-4">
                <div class="font-bold text-[#0B2E25]"><?= e($u['name']) ?></div>
                <div class="text-xs text-[#4A5A54]"><?= e($u['email']) ?></div>
                <?php if ($u['phone']): ?>
                  <div class="text-xs text-[#7A8D86]">📞 <?= e($u['phone']) ?></div>
                <?php endif; ?>
              </td>
              <td class="px-6 py-4">
                <?= render_badge($u['role']) ?>
                <div class="text-[11px] text-[#7A8D86] capitalize mt-1">
                  <?= e($u['gender'] ?? 'Gender unset') ?>
                </div>
              </td>
              <td class="px-6 py-4 text-xs text-[#4A5A54]">
                <?php if ($u['role'] === 'driver'): ?>
                  <span><?= (int)$u['rides_offered'] ?> rides offered</span>
                <?php elseif ($u['role'] === 'passenger'): ?>
                  <span><?= (int)$u['bookings_count'] ?> bookings requested</span>
                <?php else: ?>
                  <span class="text-[#7A8D86]">System admin</span>
                <?php endif; ?>
              </td>
              <td class="px-6 py-4">
                <?= render_badge($u['status']) ?>
              </td>
              <td class="px-6 py-4 text-xs text-[#4A5A54]">
                <?= date('M j, Y', strtotime($u['created_at'])) ?>
              </td>
              <td class="px-6 py-4 text-right space-x-2 whitespace-nowrap">
                <?php if ((int)$u['id'] !== $admin_id): ?>
                  <?php if ($u['role'] !== 'admin'): ?>
                    <form action="/admin/users.php" method="POST" class="inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                      <input type="hidden" name="action" value="set_role">
                      <input type="hidden" name="new_role" value="<?= $u['role'] === 'driver' ? 'passenger' : 'driver' ?>">
                      <button type="submit" class="text-xs text-[#0F3D2E] hover:underline font-semibold px-2 py-1 rounded hover:bg-[#FAF6EE]">
                        Make <?= $u['role'] === 'driver' ? 'Passenger' : 'Driver' ?>
                      </button>
                    </form>
                  <?php endif; ?>

                  <form action="/admin/users.php" method="POST" class="inline" onsubmit="return confirm('Are you sure you want to change this user status?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                    <?php if ($u['status'] === 'active'): ?>
                      <input type="hidden" name="action" value="suspend">
                      <button type="submit" class="text-xs text-red-600 hover:text-red-800 font-semibold px-2 py-1 rounded hover:bg-red-50">
                        Suspend
                      </button>
                    <?php else: ?>
                      <input type="hidden" name="action" value="activate">
                      <button type="submit" class="text-xs text-green-700 hover:text-green-900 font-semibold px-2 py-1 rounded hover:bg-green-50">
                        Activate
                      </button>
                    <?php endif; ?>
                  </form>
                <?php else: ?>
                  <span class="text-xs text-[#7A8D86] italic">Self</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="px-6 pb-4">
      <?= render_pagination($result['page'], $result['pages'], ['q' => $q, 'role' => $role]) ?>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
