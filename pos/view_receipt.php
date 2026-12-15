<?php
/** Printable sales receipt. */
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('pos', ['admin', 'staff']);
$pdo = db('pos');

$stmt = $pdo->prepare(
    'SELECT t.*, s.full_name AS cashier FROM transactions t
     LEFT JOIN users s ON s.id = t.staff_id WHERE t.id = ?'
);
$stmt->execute([(int) ($_GET['id'] ?? 0)]);
$t = $stmt->fetch();

if (!$t) {
    flash('error', 'Receipt not found.');
    redirect('pos/' . home_for('pos', $user['role']));
}

$items = $pdo->prepare('SELECT i.*, p.name FROM transaction_items i LEFT JOIN products p ON p.id = i.product_id WHERE i.transaction_id = ?');
$items->execute([$t['id']]);
$items = $items->fetchAll();

page_head('Receipt #' . $t['id'], 'pos', 'bg-slate-50 print:bg-white');
?>
<div class="mx-auto max-w-sm px-4 py-10 print:max-w-none print:p-0">
  <div class="mb-4 flex justify-between gap-2 print:hidden">
    <a href="<?= e(url('pos/staff_dashboard.php')) ?>" class="btn btn-ghost btn-sm"><?= icon('arrow-left', 'h-4 w-4') ?> New sale</a>
    <button onclick="window.print()" class="btn btn-primary btn-sm"><?= icon('printer', 'h-4 w-4') ?> Print</button>
  </div>
  <div class="print:hidden"><?php render_flashes(); ?></div>

  <div class="relative rounded-lg border border-slate-200 bg-surface p-6 font-mono text-sm print:border-0">
    <?php if ($t['status'] === 'void'): ?>
      <div class="pointer-events-none absolute inset-0 grid place-items-center"><span class="-rotate-12 rounded-lg border-4 border-rose-500 px-4 py-1 text-4xl font-black text-rose-500/80">VOID</span></div>
    <?php endif; ?>
    <div class="text-center">
      <div class="flex justify-center"><?= brand_mark('h-9 w-9') ?></div>
      <div class="mt-2 font-sans text-base font-semibold text-slate-900">CHTM POS</div>
      <div class="text-xs text-slate-500">Official Receipt</div>
    </div>
    <div class="my-4 border-t border-dashed border-slate-300"></div>
    <div class="space-y-0.5 text-xs text-slate-600">
      <div class="flex justify-between"><span>Receipt #</span><span><?= str_pad((string) $t['id'], 6, '0', STR_PAD_LEFT) ?></span></div>
      <div class="flex justify-between"><span>Date</span><span><?= e(date('M d, Y g:i A', strtotime($t['created_at']))) ?></span></div>
      <div class="flex justify-between"><span>Cashier</span><span><?= e($t['cashier'] ?? '—') ?></span></div>
    </div>
    <div class="my-4 border-t border-dashed border-slate-300"></div>
    <div class="space-y-2">
      <?php foreach ($items as $i): ?>
        <div>
          <div class="text-slate-900"><?= e($i['name'] ?? 'Removed product') ?></div>
          <div class="flex justify-between text-xs text-slate-500"><span><?= (int) $i['quantity'] ?> × <?= money($i['unit_price']) ?></span><span class="text-slate-900"><?= money($i['subtotal']) ?></span></div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="my-4 border-t border-dashed border-slate-300"></div>
    <div class="space-y-1">
      <div class="flex justify-between text-xs text-slate-500"><span>VATable sales</span><span><?= money($t['total_amount'] - $t['tax_amount']) ?></span></div>
      <div class="flex justify-between text-xs text-slate-500"><span>VAT (<?= (int) (cfg('vat_rate') * 100) ?>%)</span><span><?= money($t['tax_amount']) ?></span></div>
      <div class="flex justify-between pt-1 text-base font-semibold text-slate-900"><span>TOTAL</span><span><?= money($t['total_amount']) ?></span></div>
      <div class="flex justify-between text-xs text-slate-600"><span><?= e($t['payment_method'] ?: 'Cash') ?> received</span><span><?= money($t['amount_paid']) ?></span></div>
      <div class="flex justify-between text-xs text-slate-600"><span>Change</span><span><?= money($t['change_amount']) ?></span></div>
    </div>
    <div class="my-4 border-t border-dashed border-slate-300"></div>
    <p class="text-center text-xs text-slate-500">Thank you for your purchase!</p>
  </div>
</div>
<?php if (($_GET['print'] ?? '') === '1'): ?><script>window.print()</script><?php endif; ?>
<?php page_foot();
