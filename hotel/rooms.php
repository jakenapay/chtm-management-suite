<?php
/** Admin: add rooms, list rooms, toggle maintenance, remove rooms. */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_shell.php';
$user = require_role('hotel', ['Admin']);
$pdo = db('hotel');

if (is_post()) {
    verify_csrf();
    $action = post('action');

    if ($action === 'add') {
        $num = (string) post('num');
        $type = (string) post('type');
        $price = (float) post('price');
        $capacity = (int) post('capacity');
        if ($num === '' || $type === '' || $price <= 0 || $capacity < 1 || $capacity > 20) {
            flash('error', 'Room number, type, a price above zero and a capacity of 1–20 guests are required.');
        } else {
            try {
                $pdo->prepare('INSERT INTO rooms (room_number, room_type, price, capacity) VALUES (?, ?, ?, ?)')->execute([$num, $type, $price, $capacity]);
                flash('success', "Room $num added.");
            } catch (PDOException $e) {
                flash('error', "Room $num already exists.");
            }
        }
    } elseif ($action === 'toggle') {
        $pdo->prepare("UPDATE rooms SET status = IF(status = 'Available', 'Maintenance', 'Available') WHERE id = ?")
            ->execute([(int) post('id')]);
        flash('success', 'Room status updated.');
    } elseif ($action === 'update_price') {
        $price = (float) post('price');
        $capacity = (int) post('capacity');
        if ($price > 0 && $capacity >= 1 && $capacity <= 20) {
            $pdo->prepare('UPDATE rooms SET price = ?, capacity = ? WHERE id = ?')->execute([$price, $capacity, (int) post('id')]);
            flash('success', 'Room updated.');
        } else {
            flash('error', 'Price must be above zero and capacity 1–20 guests.');
        }
    } elseif ($action === 'delete') {
        $id = (int) post('id');
        $active = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE room_id = ? AND status IN ('Confirmed','Checked-in')");
        $active->execute([$id]);
        if ((int) $active->fetchColumn() > 0) {
            flash('error', 'This room has active reservations. Set it to maintenance instead.');
        } else {
            $pdo->prepare('DELETE FROM rooms WHERE id = ?')->execute([$id]);
            flash('success', 'Room removed.');
        }
    }
    redirect('hotel/rooms.php');
}

$rooms = $pdo->query(
    "SELECT rm.*, (SELECT COUNT(*) FROM reservations r WHERE r.room_id = rm.id AND r.status = 'Checked-in') AS occupied
     FROM rooms rm ORDER BY rm.room_number"
)->fetchAll();

hotel_shell_start('Rooms', 'hotel/rooms.php', $user);
?>
<div class="grid gap-6 xl:grid-cols-3">
  <form method="post" class="card h-fit space-y-4 p-6">
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <h2 class="card-title">Add new room</h2>
    <div><label class="label">Room number</label><input class="input" name="num" placeholder="e.g. 301" required></div>
    <div><label class="label">Type</label><input class="input" name="type" list="types" placeholder="e.g. Deluxe" required>
      <datalist id="types"><option>Standard</option><option>Deluxe</option><option>Suite</option><option>Family</option></datalist></div>
    <div><label class="label">Price per night (<?= e(cfg('currency')) ?>)</label><input class="input" type="number" name="price" min="1" step="0.01" required></div>
    <div><label class="label">Max guests</label><input class="input" type="number" name="capacity" min="1" max="20" value="2" required></div>
    <button class="btn btn-primary w-full"><?= icon('plus', 'h-4 w-4') ?> Save room</button>
  </form>

  <div class="card overflow-hidden xl:col-span-2">
    <div class="card-header"><h2 class="card-title">Existing rooms</h2><span class="text-sm text-slate-500"><?= count($rooms) ?> rooms</span></div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Number</th><th>Type</th><th>Price / night · max guests</th><th>Status</th><th>Occupancy</th><th class="text-right">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($rooms as $rm): ?>
          <tr>
            <td class="font-semibold text-slate-900"><?= e($rm['room_number']) ?></td>
            <td><?= e($rm['room_type']) ?></td>
            <td>
              <form method="post" class="flex items-center gap-1"><?= csrf_field() ?>
                <input type="hidden" name="action" value="update_price"><input type="hidden" name="id" value="<?= (int) $rm['id'] ?>">
                <input class="input w-28 py-1.5" type="number" step="0.01" min="1" name="price" value="<?= e($rm['price']) ?>" aria-label="Price per night">
                <input class="input w-16 py-1.5" type="number" min="1" max="20" name="capacity" value="<?= (int) $rm['capacity'] ?>" aria-label="Max guests">
                <button class="btn btn-ghost btn-sm" title="Save"><?= icon('check', 'h-4 w-4') ?></button>
              </form>
            </td>
            <td><?= status_badge($rm['status']) ?></td>
            <td><?= $rm['occupied'] ? '<span class="text-emerald-700">Occupied</span>' : '<span class="text-slate-400">Vacant</span>' ?></td>
            <td class="text-right">
              <form method="post" class="inline"><?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $rm['id'] ?>">
                <button class="btn btn-secondary btn-sm"><?= $rm['status'] === 'Available' ? 'Set maintenance' : 'Set available' ?></button>
              </form>
              <form method="post" class="inline"><?= csrf_field() ?>
                <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $rm['id'] ?>">
                <button class="btn btn-ghost btn-sm text-rose-600" data-confirm="Remove room <?= e($rm['room_number']) ?>?"><?= icon('trash', 'h-4 w-4') ?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php app_shell_end();
