<?php
/** System chooser shown after the master login. */
require __DIR__ . '/includes/bootstrap.php';
$user = require_portal();

$systems = [
    [
        'key' => 'hotel', 'title' => 'Hotel Reservation', 'icon' => 'building',
        'desc' => 'Rooms, bookings with double-booking protection, check-in / check-out and printable confirmations.',
    ],
    [
        'key' => 'pos', 'title' => 'Point of Sale', 'icon' => 'cart',
        'desc' => 'Cashier terminal, inventory with low-stock alerts, receipts, sales reports, staff and activity logs.',
    ],
];

portal_shell_start('Choose a system', $user, 'portal.php');
?>
<div class="mb-8">
  <h1 class="text-xl font-semibold tracking-tight text-slate-900">Welcome back, <?= e($user['name']) ?></h1>
  <p class="mt-1 text-slate-500">Choose a system. Each one has its own accounts, so you'll sign in again.</p>
</div>

<div class="grid gap-4 md:grid-cols-2">
  <?php foreach ($systems as $s):
      $sysUser = current_user($s['key']);
      $theme = theme_get($s['key']);
      $rgb = 'rgb(' . str_replace(' ', ',', ACCENTS[$theme['accent']][1]) . ')'; ?>
    <a href="<?= e(url($s['key'] . '/index.php')) ?>" class="group card flex flex-col p-6 transition-colors hover:border-slate-300 hover:bg-slate-50">
      <div class="flex items-start justify-between">
        <span class="grid h-10 w-10 place-items-center rounded-md text-white" style="background: <?= e($rgb) ?>"><?= icon($s['icon'], 'h-5 w-5') ?></span>
        <?php if ($sysUser): ?>
          <span class="badge"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Signed in as <?= e($sysUser['name']) ?></span>
        <?php endif; ?>
      </div>
      <h2 class="mt-5 text-base font-semibold text-slate-900"><?= e($s['title']) ?></h2>
      <p class="mt-1 flex-1 leading-relaxed text-slate-500"><?= e($s['desc']) ?></p>
      <div class="mt-5 inline-flex items-center gap-1.5 font-medium text-slate-900">
        Open <?= icon('arrow-right', 'h-4 w-4 transition-transform group-hover:translate-x-0.5') ?>
      </div>
    </a>
  <?php endforeach; ?>
</div>
<?php portal_shell_end();
