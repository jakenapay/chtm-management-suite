<?php
/** Customer dashboard: book a room, see and cancel own reservations, print confirmations. */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_shell.php';
$user = require_role('hotel', ['Customer']);
$pdo = db('hotel');
hotel_release_expired_holds();

if (is_post() && post('action') === 'cancel') {
    verify_csrf();
    $stmt = $pdo->prepare("UPDATE reservations SET status = 'Cancelled' WHERE id = ? AND guest_id = ? AND status = 'Confirmed'");
    $stmt->execute([(int) post('id'), $user['id']]);
    flash($stmt->rowCount() ? 'success' : 'error', $stmt->rowCount() ? 'Reservation cancelled.' : 'Only confirmed reservations can be cancelled.');
    redirect('hotel/customer.php');
}

$stmt = $pdo->prepare(
    "SELECT r.*, rm.room_number, rm.room_type FROM reservations r JOIN rooms rm ON r.room_id = rm.id
     WHERE r.guest_id = ? AND r.status <> 'Pending' ORDER BY r.check_in DESC"
);
$stmt->execute([$user['id']]);
$mine = $stmt->fetchAll();

hotel_shell_start('Welcome, ' . $user['name'], 'hotel/customer.php', $user);
?>
<div class="card flex flex-wrap items-center justify-between gap-4 p-5">
  <div>
    <h2 class="card-title">Book a room</h2>
    <p class="mt-0.5 text-slate-500">Pick your dates and room type. We'll hold the room while you pay.</p>
  </div>
  <a href="<?= e(url('hotel/book.php')) ?>" class="btn btn-primary"><?= icon('plus', 'h-4 w-4') ?> New booking</a>
</div>

<div class="card mt-6 overflow-hidden">
  <div class="card-header"><h2 class="card-title">My reservations</h2></div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>ID</th><th>Room</th><th>Check-in</th><th>Check-out</th><th>Total</th><th>Status</th><th class="text-right">Action</th></tr></thead>
      <tbody>
      <?php foreach ($mine as $row): ?>
        <tr>
          <td class="text-slate-500">#<?= (int) $row['id'] ?></td>
          <td class="font-medium text-slate-900">Room <?= e($row['room_number']) ?> <span class="font-normal text-slate-400">· <?= e($row['room_type']) ?></span></td>
          <td><?= e(date('M d, Y', strtotime($row['check_in']))) ?></td>
          <td><?= e(date('M d, Y', strtotime($row['check_out']))) ?></td>
          <td><?= money($row['total_price']) ?></td>
          <td><?= status_badge($row['status']) ?></td>
          <td class="space-x-1 text-right">
            <?php if ($row['status'] === 'Confirmed'): ?>
              <form method="post" class="inline"><?= csrf_field() ?>
                <input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                <button class="btn btn-secondary btn-sm" data-confirm="Cancel reservation #<?= (int) $row['id'] ?>?">Cancel</button>
              </form>
            <?php endif; ?>
            <a href="<?= e(url('hotel/summary.php?id=' . (int) $row['id'])) ?>" class="btn btn-ghost btn-sm"><?= icon('receipt', 'h-4 w-4') ?> Summary</a>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$mine): ?><tr><td colspan="7" class="py-10 text-center text-slate-400">You have no reservations yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>


<?php app_shell_end();
