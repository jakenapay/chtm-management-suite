<?php
/** Hotel admin dashboard: quick report + recent bookings. */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_shell.php';
$user = require_role('hotel', ['Admin']);
$pdo = db('hotel');
hotel_release_expired_holds();

$totalBookings = (int) $pdo->query("SELECT COUNT(*) FROM reservations WHERE status <> 'Pending'")->fetchColumn();
$totalRooms    = (int) $pdo->query('SELECT COUNT(*) FROM rooms')->fetchColumn();
$inHouse       = (int) $pdo->query("SELECT COUNT(*) FROM reservations WHERE status = 'Checked-in'")->fetchColumn();
$revenue       = (float) $pdo->query("SELECT COALESCE(SUM(total_price), 0) FROM reservations WHERE status NOT IN ('Cancelled', 'Pending')")->fetchColumn();
$arrivals      = $pdo->query("SELECT COUNT(*) FROM reservations WHERE status = 'Confirmed' AND check_in = CURDATE()")->fetchColumn();

$recent = $pdo->query(
    'SELECT r.*, u.name AS gname, rm.room_number, rm.room_type FROM reservations r
     JOIN users u ON r.guest_id = u.id JOIN rooms rm ON r.room_id = rm.id
     WHERE r.status <> \'Pending\' ORDER BY r.created_at DESC LIMIT 8'
)->fetchAll();

$byType = $pdo->query(
    "SELECT rm.room_type, COUNT(r.id) AS bookings FROM rooms rm
     LEFT JOIN reservations r ON r.room_id = rm.id AND r.status NOT IN ('Cancelled', 'Pending')
     GROUP BY rm.room_type ORDER BY bookings DESC"
)->fetchAll();
$maxType = max(array_column($byType, 'bookings') ?: [1]) ?: 1;

hotel_shell_start('Admin Control Panel', 'hotel/admin.php', $user);
?>
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
  <?= stat_card('Total bookings to date', (string) $totalBookings, 'calendar') ?>
  <?= stat_card('Customers in-house', $inHouse . ' / ' . $totalRooms . ' rooms', 'key', 'emerald') ?>
  <?= stat_card('Arrivals today', (string) $arrivals, 'user', 'sky') ?>
  <?= stat_card('Booked revenue', money($revenue), 'cash', 'amber') ?>
</div>

<div class="mt-6 grid gap-6 xl:grid-cols-3">
  <div class="card overflow-hidden xl:col-span-2">
    <div class="card-header">
      <h2 class="card-title">Recent reservations</h2>
      <a href="<?= e(url('hotel/staff.php')) ?>" class="font-medium text-accent hover:underline">View all</a>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>#</th><th>Customer</th><th>Room</th><th>Stay</th><th>Total</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($recent as $r): ?>
          <tr>
            <td class="text-slate-500">#<?= (int) $r['id'] ?></td>
            <td class="font-medium text-slate-900"><?= e($r['guest_name'] ?: $r['gname']) ?></td>
            <td><?= e($r['room_number']) ?> <span class="text-slate-400">· <?= e($r['room_type']) ?></span></td>
            <td><?= e(date('M d', strtotime($r['check_in']))) ?> – <?= e(date('M d, Y', strtotime($r['check_out']))) ?></td>
            <td><?= money($r['total_price']) ?></td>
            <td><?= status_badge($r['status']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$recent): ?><tr><td colspan="6" class="py-10 text-center text-slate-400">No reservations yet.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card p-5">
    <h2 class="card-title">Bookings by room type</h2>
    <div class="mt-5 space-y-4">
      <?php foreach ($byType as $t): ?>
        <div>
          <div class="mb-1 flex justify-between text-sm"><span class="font-medium text-slate-700"><?= e($t['room_type']) ?></span><span class="text-slate-500"><?= (int) $t['bookings'] ?></span></div>
          <div class="h-2 rounded-full bg-slate-100"><div class="h-2 rounded-full bg-accent" style="width: <?= round($t['bookings'] / $maxType * 100) ?>%"></div></div>
        </div>
      <?php endforeach; ?>
    </div>
    <a href="<?= e(url('hotel/rooms.php')) ?>" class="btn btn-secondary mt-6 w-full"><?= icon('plus', 'h-4 w-4') ?> Add a room</a>
  </div>
</div>
<?php app_shell_end();
