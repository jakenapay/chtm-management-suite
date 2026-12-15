<?php
/**
 * Booking wizard, following the hotel booking flowchart:
 *  1. Dates + guest count  2. Room type  3. Room locked -> guest details
 *  4. Cash payment (failed payment releases the lock; retry re-locks)  5. Confirmation + receipt.
 * Used by customers (for themselves) and by staff/admin (walk-in / phone bookings).
 */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_shell.php';
$user = require_role('hotel', ['Admin', 'Staff', 'Customer']);
$isStaff = $user['role'] !== 'Customer';
$home = $isStaff ? 'hotel/staff.php' : 'hotel/customer.php';
$pdo = db('hotel');

const HOLD_MINUTES = 15;
const MAX_GUESTS = 10;

hotel_release_expired_holds();

$draft = $_SESSION['hotel_booking'] ?? [];
if (($draft['user_id'] ?? null) !== $user['id']) {
    $draft = ['user_id' => $user['id'], 'step' => 'search'];
}

/** Removes this draft's room lock, if any. */
function release_hold(PDO $pdo, array &$draft): void
{
    if (!empty($draft['reservation_id'])) {
        $pdo->prepare("DELETE FROM reservations WHERE id = ? AND status = 'Pending'")->execute([$draft['reservation_id']]);
    }
    $draft['reservation_id'] = null;
}

function hold_exists(PDO $pdo, ?int $id): bool
{
    if (!$id) {
        return false;
    }
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE id = ? AND status = 'Pending'");
    $stmt->execute([$id]);
    return (int) $stmt->fetchColumn() > 0;
}

/** Rooms of a type that fit the guests and are free for every night (no locking). */
function free_rooms(PDO $pdo, string $type, array $draft): array
{
    $stmt = $pdo->prepare("SELECT * FROM rooms WHERE room_type = ? AND status = 'Available' AND capacity >= ? ORDER BY price, room_number");
    $stmt->execute([$type, $draft['guests']]);
    return array_values(array_filter($stmt->fetchAll(), function ($r) use ($draft) {
        return hotel_room_available((int) $r['id'], $draft['check_in'], $draft['check_out'], $draft['reservation_id'] ?? null);
    }));
}

/**
 * "Lock selected room & dates": picks a free room of the chosen type with the
 * room rows locked, then creates (or renews) a Pending reservation for it.
 * Returns false when another booking got there first (conflict).
 */
function lock_room(PDO $pdo, array &$draft, array $user): bool
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "SELECT * FROM rooms WHERE room_type = ? AND status = 'Available' AND capacity >= ?
             ORDER BY (id = ?) DESC, price, room_number FOR UPDATE"
        );
        $stmt->execute([$draft['room_type'], $draft['guests'], (int) ($draft['room_id'] ?? 0)]);
        $own = hold_exists($pdo, $draft['reservation_id'] ?? null) ? (int) $draft['reservation_id'] : null;
        $room = null;
        foreach ($stmt->fetchAll() as $r) {
            if (hotel_room_available((int) $r['id'], $draft['check_in'], $draft['check_out'], $own)) {
                $room = $r;
                break;
            }
        }
        if (!$room) {
            $pdo->rollBack();
            return false;
        }

        $nights = (int) (new DateTime($draft['check_in']))->diff(new DateTime($draft['check_out']))->days;
        $total = round($nights * (float) $room['price'], 2);
        if ($own) {
            $pdo->prepare('UPDATE reservations SET room_id = ?, total_price = ?, hold_expires_at = NOW() + INTERVAL ' . HOLD_MINUTES . ' MINUTE WHERE id = ?')
                ->execute([$room['id'], $total, $own]);
        } else {
            // guest_id starts as the person booking; staff pick the customer in the details step.
            $pdo->prepare(
                'INSERT INTO reservations (guest_id, room_id, check_in, check_out, guest_count, total_price, status, hold_expires_at)
                 VALUES (?, ?, ?, ?, ?, ?, \'Pending\', NOW() + INTERVAL ' . HOLD_MINUTES . ' MINUTE)'
            )->execute([$draft['guest_id'] ?? $user['id'], $room['id'], $draft['check_in'], $draft['check_out'], $draft['guests'], $total]);
            $own = (int) $pdo->lastInsertId();
        }
        $until = $pdo->prepare('SELECT hold_expires_at FROM reservations WHERE id = ?');
        $until->execute([$own]);
        $pdo->commit();

        $draft['reservation_id'] = $own;
        $draft['room_id'] = (int) $room['id'];
        $draft['room_number'] = $room['room_number'];
        $draft['price'] = (float) $room['price'];
        $draft['nights'] = $nights;
        $draft['total'] = $total;
        $draft['hold_until'] = (string) $until->fetchColumn();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[hotel] room lock failed: ' . $e->getMessage());
        throw $e;
    }
}

function save_and_go(array $draft, string $step): void
{
    $draft['step'] = $step;
    $_SESSION['hotel_booking'] = $draft;
    redirect('hotel/book.php');
}

/* ------------------------------------------------------------- actions */
if (is_post()) {
    verify_csrf();
    $action = post('action');

    try {
        if ($action === 'search') {
            release_hold($pdo, $draft);
            $in = (string) post('check_in');
            $out = (string) post('check_out');
            $guests = (int) post('guests');
            if (!valid_date($in) || !valid_date($out)) {
                flash('error', 'Please choose valid dates.');
            } elseif ($in < date('Y-m-d')) {
                flash('error', 'Check-in cannot be in the past.');
            } elseif ($out <= $in) {
                flash('error', 'Check-out must be after check-in.');
            } elseif ($guests < 1 || $guests > MAX_GUESTS) {
                flash('error', 'Guest count must be between 1 and ' . MAX_GUESTS . '.');
            } else {
                $draft = ['user_id' => $user['id'], 'check_in' => $in, 'check_out' => $out, 'guests' => $guests];
                save_and_go($draft, 'type');
            }
            save_and_go(['user_id' => $user['id'], 'check_in' => $in, 'check_out' => $out, 'guests' => $guests ?: 1], 'search');
        }

        if ($action === 'select_type' && isset($draft['check_in'])) {
            release_hold($pdo, $draft);
            $draft['room_type'] = (string) post('room_type');
            $draft['room_id'] = null;
            if (!free_rooms($pdo, $draft['room_type'], $draft)) {
                $draft['reason'] = 'none';
                save_and_go($draft, 'unavailable');
            }
            if (!lock_room($pdo, $draft, $user)) {
                $draft['reason'] = 'conflict';
                save_and_go($draft, 'unavailable');
            }
            save_and_go($draft, 'details');
        }

        if ($action === 'details' && isset($draft['room_type'])) {
            $guestId = $user['id'];
            if ($isStaff) {
                $g = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'Customer'");
                $g->execute([(int) post('guest_id')]);
                $guestId = (int) $g->fetchColumn();
            }
            $name = (string) post('guest_name');
            $contact = (string) post('contact_number');
            $requests = mb_substr((string) post('special_requests'), 0, 255);
            $draft = array_merge($draft, ['guest_id' => $guestId, 'guest_name' => $name, 'contact_number' => $contact, 'special_requests' => $requests]);

            if (!$guestId) {
                flash('error', 'Please choose the customer account for this booking.');
                save_and_go($draft, 'details');
            }
            if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
                flash('error', 'Please enter the guest\'s full name.');
                save_and_go($draft, 'details');
            }
            if (!preg_match('/^[0-9+()\s-]{7,20}$/', $contact)) {
                flash('error', 'Please enter a valid contact number (7–20 digits).');
                save_and_go($draft, 'details');
            }
            if (!lock_room($pdo, $draft, $user)) {
                $draft['reason'] = 'conflict';
                save_and_go($draft, 'unavailable');
            }
            $pdo->prepare('UPDATE reservations SET guest_id = ?, guest_name = ?, contact_number = ?, special_requests = ? WHERE id = ?')
                ->execute([$guestId, $name, $contact, $requests ?: null, $draft['reservation_id']]);
            unset($draft['failed']);
            save_and_go($draft, 'payment');
        }

        if ($action === 'pay' && isset($draft['guest_name'])) {
            $cash = round((float) post('cash'), 2);
            if ($cash + 0.0001 < $draft['total']) {
                // Payment failed: release the room lock, then let the guest retry.
                release_hold($pdo, $draft);
                $draft['failed'] = true;
                flash('error', 'Payment failed: cash received (' . money($cash) . ') is less than the total (' . money($draft['total']) . '). The room lock was released. Please enter the cash again.');
                save_and_go($draft, 'payment');
            }
            // Retry or normal pay: make sure the room is (still / again) locked for us.
            if (!lock_room($pdo, $draft, $user)) {
                $draft['reason'] = 'conflict';
                save_and_go($draft, 'unavailable');
            }
            $guestId = $draft['guest_id'];
            $stmt = $pdo->prepare(
                "UPDATE reservations SET status = 'Confirmed', hold_expires_at = NULL, guest_id = ?, guest_name = ?,
                    contact_number = ?, special_requests = ?, amount_paid = ?, change_amount = ?, paid_at = NOW(), staff_id = ?
                 WHERE id = ? AND status = 'Pending'"
            );
            $stmt->execute([
                $guestId, $draft['guest_name'], $draft['contact_number'], $draft['special_requests'] ?: null,
                $cash, round($cash - $draft['total'], 2), $isStaff ? $user['id'] : null, $draft['reservation_id'],
            ]);
            $id = (int) $draft['reservation_id'];
            unset($_SESSION['hotel_booking']);
            flash('success', "Booking #$id confirmed. Room {$draft['room_number']} is booked for you.");
            redirect('hotel/summary.php?id=' . $id);
        }

        if ($action === 'back') {
            $to = (string) post('to');
            $allowed = ['search', 'type', 'details'];
            if (in_array($to, $allowed, true)) {
                if ($to !== 'details') {
                    release_hold($pdo, $draft);
                }
                save_and_go($draft, $to);
            }
        }

        if ($action === 'cancel') {
            release_hold($pdo, $draft);
            unset($_SESSION['hotel_booking']);
            flash('info', 'Booking cancelled. Nothing was charged.');
            redirect($home);
        }
    } catch (PDOException $e) {
        flash('error', 'Something went wrong while saving the booking. Please try again.');
    }
    save_and_go($draft, $draft['step'] ?? 'search');
}

/* ---------------------------------------------------------------- view */
$step = $draft['step'] ?? 'search';
if (in_array($step, ['details', 'payment'], true) && empty($draft['room_type'])) {
    $step = 'search';
}
$holdActive = hold_exists($pdo, $draft['reservation_id'] ?? null);

$steps = ['search' => 'Dates & guests', 'type' => 'Room type', 'details' => 'Guest details', 'payment' => 'Payment'];
$stepIndex = array_search($step === 'unavailable' ? 'type' : $step, array_keys($steps), true);
// Back / cancel buttons point at the stand-alone forms below (form="..."), so they
// can sit inside a step's own form without nesting forms.
$back = function (string $to, string $label = 'Back'): string {
    return '<button type="submit" form="f-back-' . e($to) . '" formnovalidate class="btn btn-secondary">' . icon('arrow-left', 'h-4 w-4') . ' ' . e($label) . '</button>';
};
$cancelBtn = '<button type="submit" form="f-cancel" formnovalidate class="btn btn-ghost" data-confirm="Cancel this booking?">Cancel booking</button>';
$fmtDate = function (string $d): string {
    return date('D, M d, Y', strtotime($d));
};

hotel_shell_start('Book a room', 'hotel/book.php', $user);
?>
<form method="post" id="f-cancel" hidden><?= csrf_field() ?><input type="hidden" name="action" value="cancel"></form>
<?php foreach (['search', 'type', 'details'] as $to): ?>
  <form method="post" id="f-back-<?= $to ?>" hidden><?= csrf_field() ?><input type="hidden" name="action" value="back"><input type="hidden" name="to" value="<?= $to ?>"></form>
<?php endforeach; ?>
<ol class="mb-6 flex flex-wrap items-center gap-x-6 gap-y-2">
  <?php $i = 0; foreach ($steps as $key => $label): ?>
    <li class="flex items-center gap-2 <?= $i <= $stepIndex ? 'text-slate-900' : 'text-slate-400' ?>">
      <span class="grid h-6 w-6 place-items-center rounded-full text-xs font-semibold <?= $i < $stepIndex ? 'bg-accent text-white' : ($i === $stepIndex ? 'border border-accent text-accent' : 'border border-slate-200') ?>">
        <?= $i < $stepIndex ? icon('check', 'h-3.5 w-3.5') : $i + 1 ?>
      </span>
      <span class="font-medium"><?= e($label) ?></span>
    </li>
  <?php $i++; endforeach; ?>
</ol>

<div class="grid gap-6 lg:grid-cols-3">
<div class="lg:col-span-2">

<?php if ($step === 'search'): ?>
  <form method="post" class="card">
    <?= csrf_field() ?><input type="hidden" name="action" value="search">
    <div class="card-header"><div><h2 class="card-title">When are you staying?</h2><p class="mt-0.5 text-slate-500">Enter your check-in and check-out dates and how many guests.</p></div></div>
    <div class="grid gap-4 p-5 sm:grid-cols-3">
      <div><label class="label" for="in">Check-in</label><input class="input" type="date" id="in" name="check_in" min="<?= date('Y-m-d') ?>" value="<?= e($draft['check_in'] ?? date('Y-m-d')) ?>" required></div>
      <div><label class="label" for="out">Check-out</label><input class="input" type="date" id="out" name="check_out" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" value="<?= e($draft['check_out'] ?? date('Y-m-d', strtotime('+1 day'))) ?>" required></div>
      <div><label class="label" for="guests">Guests</label><input class="input" type="number" id="guests" name="guests" min="1" max="<?= MAX_GUESTS ?>" value="<?= (int) ($draft['guests'] ?? 1) ?>" required></div>
    </div>
    <div class="flex justify-between gap-3 border-t border-slate-200 px-5 py-4">
      <?= $cancelBtn ?>
      <button class="btn btn-primary">Find rooms <?= icon('arrow-right', 'h-4 w-4') ?></button>
    </div>
  </form>
  <script>
    document.getElementById('in').addEventListener('change', function () {
      var d = new Date(this.value); d.setDate(d.getDate() + 1);
      var out = document.getElementById('out'); out.min = d.toISOString().slice(0, 10);
      if (out.value < out.min) out.value = out.min;
    });
  </script>

<?php elseif ($step === 'type'):
    $types = $pdo->query("SELECT room_type, MIN(price) AS price, MAX(capacity) AS capacity, COUNT(*) AS rooms FROM rooms WHERE status = 'Available' GROUP BY room_type ORDER BY MIN(price)")->fetchAll(); ?>
  <div class="card">
    <div class="card-header"><div><h2 class="card-title">Select a room type</h2><p class="mt-0.5 text-slate-500">We'll find a room of that type that's free for all your nights.</p></div></div>
    <div class="grid gap-3 p-5 sm:grid-cols-2">
      <?php foreach ($types as $t):
          $free = count(free_rooms($pdo, $t['room_type'], $draft));
          $fits = (int) $t['capacity'] >= $draft['guests']; ?>
        <form method="post" class="rounded-lg border border-slate-200 p-4">
          <?= csrf_field() ?><input type="hidden" name="action" value="select_type"><input type="hidden" name="room_type" value="<?= e($t['room_type']) ?>">
          <div class="flex items-start justify-between gap-3">
            <div>
              <div class="font-semibold text-slate-900"><?= e($t['room_type']) ?></div>
              <div class="mt-0.5 text-slate-500">Up to <?= (int) $t['capacity'] ?> guests</div>
            </div>
            <div class="text-right"><div class="font-semibold text-slate-900"><?= money($t['price']) ?></div><div class="text-xs text-slate-500">per night</div></div>
          </div>
          <div class="mt-4 flex items-center justify-between">
            <?php if (!$fits): ?>
              <span class="text-xs text-slate-500">Too small for <?= (int) $draft['guests'] ?> guests</span>
            <?php elseif ($free): ?>
              <span class="badge"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span><?= $free ?> free</span>
            <?php else: ?>
              <span class="badge"><span class="h-1.5 w-1.5 rounded-full bg-rose-500"></span>Fully booked</span>
            <?php endif; ?>
            <button class="btn btn-sm <?= $fits && $free ? 'btn-primary' : 'btn-secondary' ?>" <?= $fits ? '' : 'disabled' ?>>Select</button>
          </div>
        </form>
      <?php endforeach; ?>
      <?php if (!$types): ?><p class="text-slate-500">No rooms are open for booking right now.</p><?php endif; ?>
    </div>
    <div class="flex justify-between gap-3 border-t border-slate-200 px-5 py-4"><?= $back('search', 'Change dates') ?><?= $cancelBtn ?></div>
  </div>

<?php elseif ($step === 'unavailable'): ?>
  <div class="card">
    <div class="p-6">
      <span class="grid h-10 w-10 place-items-center rounded-full bg-rose-50 text-rose-600"><?= icon('ban', 'h-5 w-5') ?></span>
      <h2 class="mt-4 text-base font-semibold text-slate-900">
        <?= ($draft['reason'] ?? '') === 'conflict' ? 'Already booked' : 'No availability' ?>
      </h2>
      <p class="mt-1 text-slate-500">
        <?php if (($draft['reason'] ?? '') === 'conflict'): ?>
          Another guest booked the last <?= e($draft['room_type']) ?> room for these dates a moment ago. Double booking is not allowed.
        <?php else: ?>
          No <?= e($draft['room_type']) ?> room is free for all nights from <?= e($fmtDate($draft['check_in'])) ?> to <?= e($fmtDate($draft['check_out'])) ?>. Double booking is not allowed.
        <?php endif; ?>
      </p>
      <p class="mt-6 font-medium text-slate-900">Try another room type or dates?</p>
      <div class="mt-3 flex flex-wrap gap-2">
        <?= $back('type', 'Another room type') ?>
        <?= $back('search', 'Change dates') ?>
        <?= $cancelBtn ?>
      </div>
    </div>
  </div>

<?php elseif ($step === 'details'):
    $customers = $isStaff ? $pdo->query("SELECT id, name, email FROM users WHERE role = 'Customer' ORDER BY name")->fetchAll() : []; ?>
  <form method="post" class="card">
    <?= csrf_field() ?><input type="hidden" name="action" value="details">
    <div class="card-header"><div><h2 class="card-title">Guest details</h2><p class="mt-0.5 text-slate-500">Who is staying, and how can we reach them?</p></div></div>
    <div class="grid gap-4 p-5 sm:grid-cols-2">
      <?php if ($isStaff): ?>
        <div class="sm:col-span-2"><label class="label" for="guest_id">Customer account</label>
          <select class="input" id="guest_id" name="guest_id" required>
            <option value="">Choose a customer…</option>
            <?php foreach ($customers as $c): ?>
              <option value="<?= (int) $c['id'] ?>" data-name="<?= e($c['name']) ?>" <?= (int) ($draft['guest_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?> (<?= e($c['email']) ?>)</option>
            <?php endforeach; ?>
          </select>
          <?php if (!$customers): ?><p class="mt-1.5 text-xs text-rose-600">No customer accounts yet. The guest can sign up on the hotel login page<?= $user['role'] === 'Admin' ? ', or add one under Users' : '' ?>.</p><?php endif; ?>
        </div>
      <?php endif; ?>
      <div><label class="label" for="guest_name">Full name</label><input class="input" id="guest_name" name="guest_name" maxlength="100" value="<?= e($draft['guest_name'] ?? ($isStaff ? '' : $user['name'])) ?>" required></div>
      <div><label class="label" for="contact">Contact number</label><input class="input" id="contact" name="contact_number" maxlength="20" placeholder="09XX XXX XXXX" value="<?= e($draft['contact_number'] ?? '') ?>" required></div>
      <div class="sm:col-span-2"><label class="label" for="req">Special requests <span class="font-normal text-slate-400">(optional)</span></label><textarea class="input" id="req" name="special_requests" rows="2" maxlength="255"><?= e($draft['special_requests'] ?? '') ?></textarea></div>
    </div>
    <div class="flex justify-between gap-3 border-t border-slate-200 px-5 py-4">
      <?= $back('type', 'Room type') ?>
      <button class="btn btn-primary">Continue to payment <?= icon('arrow-right', 'h-4 w-4') ?></button>
    </div>
  </form>
  <?php if ($isStaff): ?>
  <script>
    document.getElementById('guest_id').addEventListener('change', function () {
      var n = document.getElementById('guest_name'), o = this.selectedOptions[0];
      if (o && o.dataset.name && !n.value) n.value = o.dataset.name;
    });
  </script>
  <?php endif; ?>

<?php elseif ($step === 'payment'): ?>
  <form method="post" class="card" id="pay-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="pay">
    <div class="card-header"><div><h2 class="card-title">Payment</h2><p class="mt-0.5 text-slate-500">Cash payment. Enter the amount received.</p></div></div>
    <div class="space-y-4 p-5">
      <div class="flex items-end justify-between rounded-md bg-slate-50 px-4 py-3">
        <span class="text-slate-500">Total amount due</span>
        <span class="text-2xl font-semibold text-slate-900"><?= money($draft['total']) ?></span>
      </div>
      <div><label class="label" for="cash">Cash received</label>
        <input class="input text-base font-medium" type="number" id="cash" name="cash" min="0" step="0.01" placeholder="0.00" required autofocus></div>
      <div class="flex items-center justify-between rounded-md border border-slate-200 px-4 py-3">
        <span class="text-slate-500">Change</span><span id="change" class="font-semibold text-slate-900"><?= money(0) ?></span>
      </div>
    </div>
    <div class="flex justify-between gap-3 border-t border-slate-200 px-5 py-4">
      <?= $back('details', 'Guest details') ?>
      <button class="btn btn-primary"><?= icon('check', 'h-4 w-4') ?> Pay &amp; confirm booking</button>
    </div>
  </form>
  <script>
    (function () {
      var total = <?= json_encode((float) $draft['total']) ?>, cur = <?= json_encode(cfg('currency')) ?>;
      var cash = document.getElementById('cash'), out = document.getElementById('change');
      cash.addEventListener('input', function () {
        var c = parseFloat(cash.value) || 0, ch = c - total;
        out.textContent = (ch < 0 ? 'Short by ' : '') + cur + Math.abs(ch).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        out.className = 'font-semibold ' + (ch < 0 ? 'text-rose-600' : 'text-emerald-600');
      });
    })();
  </script>
<?php endif; ?>
</div>

<!-- Booking summary -->
<aside class="card h-fit">
  <div class="card-header"><h2 class="card-title">Booking summary</h2></div>
  <dl class="space-y-3 p-5">
    <?php
    $rows = [];
    if (!empty($draft['check_in'])) {
        $rows['Check-in'] = $fmtDate($draft['check_in']);
        $rows['Check-out'] = $fmtDate($draft['check_out']);
        $rows['Guests'] = (int) $draft['guests'];
    }
    if (!empty($draft['room_type'])) {
        $rows['Room type'] = $draft['room_type'];
    }
    if ($holdActive && !empty($draft['room_number'])) {
        $rows['Room'] = $draft['room_number'];
        $rows['Rate'] = money($draft['price']) . ' / night';
        $rows['Nights'] = $draft['nights'];
    }
    foreach ($rows as $k => $v): ?>
      <div class="flex justify-between gap-4"><dt class="text-slate-500"><?= e($k) ?></dt><dd class="text-right font-medium text-slate-900"><?= e((string) $v) ?></dd></div>
    <?php endforeach; ?>
    <?php if (!$rows): ?><p class="text-slate-500">Your choices will show here.</p><?php endif; ?>
  </dl>
  <?php if (!empty($draft['total']) && in_array($step, ['details', 'payment'], true)): ?>
    <div class="flex items-end justify-between border-t border-slate-200 px-5 py-4">
      <span class="text-slate-500">Total</span><span class="text-lg font-semibold text-slate-900"><?= money($draft['total']) ?></span>
    </div>
  <?php endif; ?>
  <?php if ($holdActive && in_array($step, ['details', 'payment'], true)): ?>
    <p class="flex items-start gap-2 border-t border-slate-200 px-5 py-4 text-slate-500"><?= icon('lock', 'mt-0.5 h-4 w-4 shrink-0') ?>
      Room <?= e($draft['room_number']) ?> is held for you until <?= e(date('g:i A', strtotime($draft['hold_until']))) ?>.</p>
  <?php elseif ($step === 'payment'): ?>
    <p class="flex items-start gap-2 border-t border-slate-200 px-5 py-4 text-slate-500"><?= icon('lock', 'mt-0.5 h-4 w-4 shrink-0') ?>
      Room lock released. It will be locked again when you pay.</p>
  <?php endif; ?>
</aside>
</div>
<?php app_shell_end();
