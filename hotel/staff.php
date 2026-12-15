<?php
/** Staff (and admin) portal: manage arrivals, check-in / check-out, walk-in bookings. */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_shell.php';
$user = require_role('hotel', ['Admin', 'Staff']);
$pdo = db('hotel');
hotel_release_expired_holds();

// Status transitions allowed from the staff screen.
$transitions = [
    'checkin'  => ['from' => 'Confirmed',  'to' => 'Checked-in',  'msg' => 'Customer checked in.'],
    'checkout' => ['from' => 'Checked-in', 'to' => 'Checked-out', 'msg' => 'Customer checked out.'],
    'cancel'   => ['from' => 'Confirmed',  'to' => 'Cancelled',   'msg' => 'Reservation cancelled.'],
];

if (is_post()) {
    verify_csrf();
    $t = $transitions[post('action')] ?? null;
    if ($t) {
        $stmt = $pdo->prepare('UPDATE reservations SET status = ?, staff_id = COALESCE(staff_id, ?) WHERE id = ? AND status = ?');
        $stmt->execute([$t['to'], $user['id'], (int) post('id'), $t['from']]);
        flash($stmt->rowCount() ? 'success' : 'error', $stmt->rowCount() ? $t['msg'] : 'That reservation could not be updated.');
    }
    redirect('hotel/staff.php?' . http_build_query(['status' => $_GET['status'] ?? '', 'q' => $_GET['q'] ?? '']));
}

$statuses = ['Confirmed', 'Checked-in', 'Checked-out', 'Cancelled'];
$status = in_array($_GET['status'] ?? '', $statuses, true) ? $_GET['status'] : '';
$q = trim((string) ($_GET['q'] ?? ''));

$where = ["r.status <> 'Pending'"];
$params = [];
if ($status) {
    $where[] = 'r.status = ?';
    $params[] = $status;
}
if ($q !== '') {
    $where[] = '(u.name LIKE ? OR rm.room_number LIKE ? OR r.id = ?)';
    array_push($params, "%$q%", "%$q%", (int) ltrim($q, '#'));
}
$stmt = $pdo->prepare(
    'SELECT r.*, u.name AS gname, u.email, rm.room_number, rm.room_type FROM reservations r
     JOIN users u ON r.guest_id = u.id JOIN rooms rm ON r.room_id = rm.id '
    . 'WHERE ' . implode(' AND ', $where) .
    " ORDER BY FIELD(r.status, 'Checked-in', 'Confirmed', 'Checked-out', 'Cancelled'), r.check_in"
);
$stmt->execute($params);
$reservations = $stmt->fetchAll();

$counts = $pdo->query('SELECT status, COUNT(*) c FROM reservations GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);

hotel_shell_start('Manage Reservations', 'hotel/staff.php', $user);
?>
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
  <?= stat_card('Arriving (confirmed)', (string) ($counts['Confirmed'] ?? 0), 'calendar', 'sky') ?>
  <?= stat_card('In-house', (string) ($counts['Checked-in'] ?? 0), 'key', 'emerald') ?>
  <?= stat_card('Checked out', (string) ($counts['Checked-out'] ?? 0), 'logout') ?>
  <?= stat_card('Cancelled', (string) ($counts['Cancelled'] ?? 0), 'ban', 'rose') ?>
</div>

<div class="mt-6 flex flex-wrap items-center justify-between gap-3">
  <p class="text-slate-500">Walk-in or phone booking? Use the booking steps, with cash payment.</p>
  <a href="<?= e(url('hotel/book.php')) ?>" class="btn btn-primary"><?= icon('plus', 'h-4 w-4') ?> New booking</a>
</div>

<div class="card mt-6 overflow-hidden">
  <div class="card-header flex-wrap">
    <div class="flex flex-wrap gap-1">
      <?php foreach (array_merge([''], $statuses) as $s): ?>
        <a href="?<?= e(http_build_query(['status' => $s, 'q' => $q])) ?>" class="rounded-md px-2.5 py-1 text-xs font-medium <?= $status === $s ? 'bg-slate-100 text-slate-900' : 'text-slate-500 hover:text-slate-900' ?>"><?= $s ?: 'All' ?></a>
      <?php endforeach; ?>
    </div>
    <form class="relative">
      <input type="hidden" name="status" value="<?= e($status) ?>">
      <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400"><?= icon('search', 'h-4 w-4') ?></span>
      <input class="input w-64 py-2 pl-9" name="q" value="<?= e($q) ?>" placeholder="Customer, room or #ID">
    </form>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>#</th><th>Customer</th><th>Room</th><th>Check-in</th><th>Check-out</th><th>Total</th><th>Status</th><th class="text-right">Action</th></tr></thead>
      <tbody>
      <?php foreach ($reservations as $row): ?>
        <tr>
          <td class="text-slate-500">#<?= (int) $row['id'] ?></td>
          <td><div class="font-medium text-slate-900"><?= e($row['guest_name'] ?: $row['gname']) ?></div><div class="text-xs text-slate-500"><?= e($row['contact_number'] ?: $row['email']) ?> · <?= (int) $row['guest_count'] ?> guest(s)</div></td>
          <td>Room <?= e($row['room_number']) ?> <span class="text-slate-400">· <?= e($row['room_type']) ?></span></td>
          <td><?= e(date('M d, Y', strtotime($row['check_in']))) ?></td>
          <td><?= e(date('M d, Y', strtotime($row['check_out']))) ?></td>
          <td><?= money($row['total_price']) ?></td>
          <td><?= status_badge($row['status']) ?></td>
          <td class="space-x-1 text-right">
            <?php foreach (['checkin' => ['Check-in', 'btn-primary'], 'checkout' => ['Check-out', 'btn-success'], 'cancel' => ['Cancel', 'btn-secondary']] as $act => [$label, $cls]):
                if ($transitions[$act]['from'] !== $row['status']) continue; ?>
              <form method="post" class="inline"><?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $act ?>"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                <button class="btn btn-sm <?= $cls ?>" <?= $act === 'cancel' ? 'data-confirm="Cancel this reservation?"' : '' ?>><?= $label ?></button>
              </form>
            <?php endforeach; ?>
            <a href="<?= e(url('hotel/summary.php?id=' . (int) $row['id'])) ?>" class="btn btn-ghost btn-sm"><?= icon('receipt', 'h-4 w-4') ?> Summary</a>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$reservations): ?><tr><td colspan="8" class="py-10 text-center text-slate-400">No reservations found.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php app_shell_end();
