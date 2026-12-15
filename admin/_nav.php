<?php
/**
 * Reusable Admin Navigation Bar included by all /admin/*.php pages.
 */
$currentAdminPage = basename($_SERVER['PHP_SELF'] ?? '');
$adminLinks = [
    'index.php'    => 'Overview',
    'users.php'    => 'Users',
    'rides.php'    => 'Rides',
    'bookings.php' => 'Bookings',
    'logs.php'     => 'Logs',
    'messages.php' => 'Messages',
];
?>
<div class="flex flex-wrap items-center gap-2 mb-6 pb-4 border-b border-[#E5DFD1]">
  <?php foreach ($adminLinks as $file => $label): ?>
    <?php $isActive = ($currentAdminPage === $file); ?>
    <a href="/admin/<?= e($file) ?>"
       class="px-4 py-2 rounded-xl text-xs font-bold font-['Sora'] transition-all <?= $isActive ? 'bg-[#0F3D2E] text-[#FAF6EE] shadow-sm' : 'bg-white border border-[#E5DFD1] text-[#4A5A54] hover:border-[#0F3D2E] hover:text-[#0B2E25]' ?>">
      <?= e($label) ?>
    </a>
  <?php endforeach; ?>
</div>
