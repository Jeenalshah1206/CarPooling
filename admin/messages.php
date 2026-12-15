<?php
/**
 * admin/messages.php — Admin Contact Messages Viewer
 * Strict role check: admin only. Supports read/unread toggle and pagination.
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_login('admin');

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();

    $msg_id = (int)($_POST['message_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($msg_id > 0 && in_array($action, ['mark_read', 'mark_unread'], true)) {
        try {
            $new_state = ($action === 'mark_read') ? 1 : 0;
            $upd = $pdo->prepare("UPDATE contact_messages SET is_read = :st WHERE id = :id");
            $upd->execute([':st' => $new_state, ':id' => $msg_id]);
            flash_set('success', 'Message #' . $msg_id . ' marked as ' . ($new_state ? 'read' : 'unread') . '.');
        } catch (Throwable $e) {
            error_log('[AdminMessages] Update error: ' . $e->getMessage());
            flash_set('error', 'Failed to update message status.');
        }
    }
    redirect('/admin/messages.php');
}

$status_filter = $_GET['status'] ?? 'all';
$q             = trim($_GET['q'] ?? '');
$page          = max(1, (int)($_GET['page'] ?? 1));

$conditions = ['1=1'];
$params     = [];

if ($status_filter === 'unread') {
    $conditions[] = "is_read = 0";
} elseif ($status_filter === 'read') {
    $conditions[] = "is_read = 1";
} else {
    $status_filter = 'all';
}

if ($q !== '') {
    $conditions[] = "(name LIKE :q1 OR email LIKE :q2 OR subject LIKE :q3 OR message LIKE :q4)";
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
    $params[':q3'] = '%' . $q . '%';
    $params[':q4'] = '%' . $q . '%';
}

$where = implode(' AND ', $conditions);
$sql   = "SELECT * FROM contact_messages WHERE $where ORDER BY created_at DESC, id DESC";

try {
    $result   = paginate($sql, $params, $page, 20);
    $messages = $result['items'];
} catch (Throwable $e) {
    error_log('[AdminMessages] Query error: ' . $e->getMessage());
    $result   = ['items' => [], 'total' => 0, 'pages' => 1, 'page' => 1, 'per_page' => 20];
    $messages = [];
    flash_set('error', 'Unable to load contact messages right now.');
}

$page_title = 'Contact Messages — Admin';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container">
  <div class="mb-6">
    <span class="text-xs font-bold uppercase tracking-wider text-[#DC2626] font-['Sora']">Admin Support Inbox</span>
    <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0B2E25] font-['Sora'] mt-1">Contact Messages</h1>
    <p class="text-[#4A5A54] text-sm mt-1">Review inquiries submitted via the public contact form.</p>
  </div>

  <?php include __DIR__ . '/_nav.php'; ?>
  <?php render_flash(); ?>

  <!-- Filter Bar -->
  <div class="card p-4 sm:p-5 mb-6 flex flex-col sm:flex-row gap-4 items-center justify-between">
    <form action="/admin/messages.php" method="GET" class="flex flex-1 items-center gap-3 w-full sm:w-auto flex-wrap">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search sender, email, or message..."
             class="form-input sm:w-72">
      <select name="status" class="form-input sm:w-44 bg-white">
        <option value="all"    <?= $status_filter === 'all' ? 'selected' : '' ?>>All Messages</option>
        <option value="unread" <?= $status_filter === 'unread' ? 'selected' : '' ?>>Unread Only</option>
        <option value="read"   <?= $status_filter === 'read' ? 'selected' : '' ?>>Read Only</option>
      </select>
      <button type="submit" class="btn-primary py-2.5 px-4 text-xs uppercase tracking-wider">Filter</button>
      <?php if ($q !== '' || $status_filter !== 'all'): ?>
        <a href="/admin/messages.php" class="text-xs text-[#4A5A54] hover:underline">Clear</a>
      <?php endif; ?>
    </form>
    <div class="text-xs font-semibold text-[#4A5A54]">
      Total: <?= (int)$result['total'] ?> message(s)
    </div>
  </div>

  <?php if (empty($messages)): ?>
    <div class="card p-12 text-center">
      <h3 class="text-lg font-bold text-[#0B2E25] font-['Sora'] mb-1">No Contact Messages</h3>
      <p class="text-sm text-[#4A5A54]">No support inquiries match this filter.</p>
    </div>
  <?php else: ?>
    <div class="space-y-4">
      <?php foreach ($messages as $m): ?>
        <div class="card p-5 <?= !(int)$m['is_read'] ? 'border-[#FF6B4A] bg-[#FFFDF9]' : '' ?>">
          <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
            <div class="space-y-2 flex-1">
              <div class="flex items-center gap-2.5 flex-wrap">
                <span class="font-bold text-[#0B2E25] font-['Sora']"><?= e($m['subject'] ?: 'General Inquiry') ?></span>
                <?php if (!(int)$m['is_read']): ?>
                  <span class="px-2 py-0.5 rounded-full bg-[#FEE2E2] text-[#991B1B] text-[10px] font-bold uppercase">Unread</span>
                <?php else: ?>
                  <span class="px-2 py-0.5 rounded-full bg-[#E8F5E9] text-[#1B5E20] text-[10px] font-bold uppercase">Read</span>
                <?php endif; ?>
              </div>
              <p class="text-xs text-[#4A5A54]">
                From: <strong class="text-[#0B2E25]"><?= e($m['name']) ?></strong> (<?= e($m['email']) ?>)
                &middot; <?= e(fmt_log_datetime($m['created_at'])) ?>
              </p>
              <p class="text-sm text-[#1A2421] bg-[#FAF6EE] p-3.5 rounded-xl border border-[#E5DFD1] whitespace-pre-line">
                <?= e($m['message']) ?>
              </p>
            </div>

            <form action="/admin/messages.php" method="POST" class="shrink-0">
              <?= csrf_field() ?>
              <input type="hidden" name="message_id" value="<?= (int)$m['id'] ?>">
              <?php if (!(int)$m['is_read']): ?>
                <input type="hidden" name="action" value="mark_read">
                <button type="submit" class="btn-pine py-2 px-3.5 text-xs">Mark Read</button>
              <?php else: ?>
                <input type="hidden" name="action" value="mark_unread">
                <button type="submit" class="btn-secondary py-2 px-3.5 text-xs">Mark Unread</button>
              <?php endif; ?>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <?= render_pagination($result['page'], $result['pages'], [
        'status' => $status_filter,
        'q'      => $q,
    ]) ?>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
