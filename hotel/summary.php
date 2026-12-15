<?php
/** Booking summary: viewed inside the app (no download). Customers may only open their own. */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_shell.php';
require __DIR__ . '/_receipt.php';
$user = require_role('hotel', ['Admin', 'Staff', 'Customer']);
$data = hotel_receipt_or_redirect($user);
$back = 'hotel/' . home_for('hotel', $user['role']);

$row = function (string $label, string $value, bool $strong = false): string {
    return '<div class="flex justify-between gap-6 py-2"><dt class="text-slate-500">' . e($label) . '</dt><dd class="text-right ' . ($strong ? 'font-semibold text-slate-900' : 'text-slate-900') . '">' . e($value) . '</dd></div>';
};

hotel_shell_start('Booking summary', $back, $user);
?>
<div class="mx-auto max-w-2xl">
  <div class="mb-4">
    <a href="<?= e(url($back)) ?>" class="btn btn-ghost btn-sm"><?= icon('arrow-left', 'h-4 w-4') ?> Back</a>
  </div>

  <div class="card">
    <div class="flex items-start justify-between gap-4 border-b border-slate-200 p-6">
      <div>
        <div class="text-xs font-medium uppercase tracking-wider text-slate-500">Booking summary</div>
        <div class="mt-1 text-xl font-semibold text-slate-900">Booking #<?= (int) $data['id'] ?></div>
        <div class="mt-1 text-slate-500">Booked <?= e(date('M d, Y g:i A', strtotime($data['created_at']))) ?><?= $data['staff_name'] ? ' · by ' . e($data['staff_name']) : ' · online' ?></div>
      </div>
      <?= status_badge($data['status']) ?>
    </div>

    <div class="grid gap-6 p-6 sm:grid-cols-2">
      <div>
        <div class="mb-1 text-xs font-medium uppercase tracking-wider text-slate-500">Guest</div>
        <dl class="divide-y divide-slate-200">
          <?= $row('Name', $data['guest_display']) ?>
          <?= $row('Contact', $data['contact_number'] ?: $data['email']) ?>
          <?= $row('Guests', (string) $data['guest_count']) ?>
        </dl>
      </div>
      <div>
        <div class="mb-1 text-xs font-medium uppercase tracking-wider text-slate-500">Stay</div>
        <dl class="divide-y divide-slate-200">
          <?= $row('Room', $data['room_number'] . ' · ' . $data['room_type']) ?>
          <?= $row('Check-in', date('D, M d, Y', strtotime($data['check_in']))) ?>
          <?= $row('Check-out', date('D, M d, Y', strtotime($data['check_out']))) ?>
        </dl>
      </div>
      <?php if ($data['special_requests']): ?>
        <p class="text-slate-500 sm:col-span-2">Requests: <?= e($data['special_requests']) ?></p>
      <?php endif; ?>
    </div>

    <div class="border-t border-slate-200 p-6">
      <div class="mb-1 text-xs font-medium uppercase tracking-wider text-slate-500">Payment summary</div>
      <dl class="divide-y divide-slate-200">
        <?= $row(money($data['price']) . ' × ' . $data['nights'] . ' night(s)', money($data['total_price'])) ?>
        <?php if ($data['amount_paid'] !== null): ?>
          <?= $row('Cash received', money($data['amount_paid'])) ?>
          <?= $row('Change', money($data['change_amount'])) ?>
          <?= $row('Paid on', date('M d, Y g:i A', strtotime($data['paid_at']))) ?>
        <?php else: ?>
          <?= $row('Payment', 'Not recorded') ?>
        <?php endif; ?>
      </dl>
      <div class="mt-4 flex items-end justify-between rounded-md bg-slate-50 px-4 py-3">
        <span class="text-slate-500">Total</span>
        <span class="text-2xl font-semibold text-slate-900"><?= money($data['total_price']) ?></span>
      </div>
    </div>
  </div>
</div>
<?php app_shell_end();
