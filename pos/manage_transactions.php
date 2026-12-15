<?php
/**
 * Sales reports / transaction history. Admins see everything and can void;
 * staff see only their own sales.
 */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_shell.php';
$user = require_role('pos', ['admin', 'staff']);
$pdo = db('pos');
$isAdmin = $user['role'] === 'admin';

if (is_post() && post('action') === 'void') {
    verify_csrf();
    if (!$isAdmin) {
        flash('error', 'Only admins can void transactions.');
        redirect('pos/manage_transactions.php');
    }
    $tid = (int) post('id');
    try {
        $pdo->beginTransaction();
        $t = $pdo->prepare("SELECT * FROM transactions WHERE id = ? AND status = 'completed' FOR UPDATE");
        $t->execute([$tid]);
        $t = $t->fetch();
        if (!$t) {
            throw new RuntimeException('Transaction not found or already void.');
        }
        // Put the stock back
        $items = $pdo->prepare('SELECT product_id, quantity FROM transaction_items WHERE transaction_id = ?');
        $items->execute([$tid]);
        $restock = $pdo->prepare('UPDATE products SET stock = stock + ? WHERE id = ?');
        foreach ($items->fetchAll() as $i) {
            $restock->execute([$i['quantity'], $i['product_id']]);
        }
        $pdo->prepare("UPDATE transactions SET status = 'void' WHERE id = ?")->execute([$tid]);
        pos_log($user['id'], 'Void', "Transaction #$tid voided (" . money($t['total_amount']) . '), stock restored');
        $pdo->commit();
        flash('success', "Transaction #$tid voided and stock restored.");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Could not void the transaction.');
    }
    redirect('pos/manage_transactions.php?' . http_build_query(array_intersect_key($_GET, array_flip(['from', 'to', 'status']))));
}

$from = valid_date((string) ($_GET['from'] ?? '')) ? $_GET['from'] : date('Y-m-d', strtotime('-6 days'));
$to = valid_date((string) ($_GET['to'] ?? '')) ? $_GET['to'] : date('Y-m-d');
$status = in_array($_GET['status'] ?? '', ['completed', 'void'], true) ? $_GET['status'] : '';

$where = ['DATE(t.created_at) BETWEEN ? AND ?'];
$params = [$from, $to];
if ($status) { $where[] = 't.status = ?'; $params[] = $status; }
if (!$isAdmin) { $where[] = 't.staff_id = ?'; $params[] = $user['id']; }
$whereSql = implode(' AND ', $where);

$stmt = $pdo->prepare(
    "SELECT t.*, s.full_name AS cashier,
            (SELECT SUM(quantity) FROM transaction_items i WHERE i.transaction_id = t.id) AS items
     FROM transactions t LEFT JOIN users s ON s.id = t.staff_id
     WHERE $whereSql ORDER BY t.created_at DESC"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$completed = array_filter($rows, function ($r) { return $r['status'] === 'completed'; });
$revenue = array_sum(array_column($completed, 'total_amount'));
$vat = array_sum(array_column($completed, 'tax_amount'));
$voids = count($rows) - count($completed);

$top = [];
if ($isAdmin) {
    $topStmt = $pdo->prepare(
        "SELECT p.name, SUM(i.quantity) qty, SUM(i.subtotal) amount FROM transaction_items i
         JOIN transactions t ON t.id = i.transaction_id JOIN products p ON p.id = i.product_id
         WHERE t.status = 'completed' AND DATE(t.created_at) BETWEEN ? AND ?
         GROUP BY p.id, p.name ORDER BY qty DESC LIMIT 5"
    );
    $topStmt->execute([$from, $to]);
    $top = $topStmt->fetchAll();
}

pos_shell_start($isAdmin ? 'Sales Reports' : 'My Sales', 'pos/manage_transactions.php', $user);
?>
<form class="card mb-6 flex flex-wrap items-end gap-3 p-4">
  <div><label class="label">From</label><input class="input py-2" type="date" name="from" value="<?= e($from) ?>"></div>
  <div><label class="label">To</label><input class="input py-2" type="date" name="to" value="<?= e($to) ?>"></div>
  <div><label class="label">Status</label>
    <select class="input py-2" name="status"><option value="">All</option><option value="completed" <?= $status === 'completed' ? 'selected' : '' ?>>Completed</option><option value="void" <?= $status === 'void' ? 'selected' : '' ?>>Void</option></select></div>
  <button class="btn btn-primary"><?= icon('search', 'h-4 w-4') ?> Filter</button>
  <a class="btn btn-ghost" href="?from=<?= date('Y-m-d') ?>&to=<?= date('Y-m-d') ?>">Today</a>
  <button type="button" onclick="window.print()" class="btn btn-secondary ml-auto print:hidden"><?= icon('printer', 'h-4 w-4') ?> Print report</button>
</form>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
  <?= stat_card('Revenue', money($revenue), 'cash', 'emerald') ?>
  <?= stat_card('Transactions', (string) count($completed), 'receipt') ?>
  <?= stat_card('VAT collected', money($vat), 'chart', 'sky') ?>
  <?= stat_card('Voided', (string) $voids, 'ban', 'rose') ?>
</div>

<div class="mt-6 grid gap-6 <?= $isAdmin ? 'xl:grid-cols-4' : '' ?>">
  <div class="card overflow-hidden <?= $isAdmin ? 'xl:col-span-3' : '' ?>">
    <div class="card-header"><h2 class="card-title">Transactions</h2><span class="text-sm text-slate-500"><?= e(date('M d', strtotime($from))) ?> – <?= e(date('M d, Y', strtotime($to))) ?></span></div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>#</th><th>Date</th><th>Cashier</th><th>Items</th><th>Method</th><th>Total</th><th>Status</th><th class="text-right print:hidden">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr class="<?= $r['status'] === 'void' ? 'text-slate-400 line-through decoration-slate-300' : '' ?>">
            <td class="font-medium">#<?= (int) $r['id'] ?></td>
            <td><?= e(date('M d, g:i A', strtotime($r['created_at']))) ?></td>
            <td><?= e($r['cashier'] ?? '—') ?></td>
            <td><?= (int) $r['items'] ?></td>
            <td><?= e($r['payment_method'] ?: 'Cash') ?></td>
            <td class="font-semibold"><?= money($r['total_amount']) ?></td>
            <td class="no-underline"><?= status_badge($r['status']) ?></td>
            <td class="space-x-1 text-right print:hidden">
              <a href="<?= e(url('pos/view_receipt.php?id=' . (int) $r['id'])) ?>" class="btn btn-ghost btn-sm" title="Receipt"><?= icon('receipt', 'h-4 w-4') ?></a>
              <?php if ($isAdmin && $r['status'] === 'completed'): ?>
                <form method="post" class="inline"><?= csrf_field() ?>
                  <input type="hidden" name="action" value="void"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                  <button class="btn btn-ghost btn-sm text-rose-600" title="Void" data-confirm="Void transaction #<?= (int) $r['id'] ?>? Stock will be restored."><?= icon('ban', 'h-4 w-4') ?></button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="8" class="py-10 text-center text-slate-400">No transactions in this period.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php if ($isAdmin): ?>
  <div class="card h-fit p-5">
    <h2 class="card-title">Top sellers</h2>
    <ol class="mt-4 space-y-3">
      <?php foreach ($top as $n => $p): ?>
        <li class="flex items-center gap-3">
          <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-slate-100 text-xs font-semibold text-slate-600"><?= $n + 1 ?></span>
          <div class="min-w-0 flex-1"><div class="truncate text-sm font-medium text-slate-900"><?= e($p['name']) ?></div><div class="text-xs text-slate-500"><?= (int) $p['qty'] ?> sold</div></div>
          <span class="text-sm font-semibold"><?= money($p['amount']) ?></span>
        </li>
      <?php endforeach; ?>
      <?php if (!$top): ?><li class="text-sm text-slate-400">No sales in this period.</li><?php endif; ?>
    </ol>
  </div>
  <?php endif; ?>
</div>
<?php app_shell_end();
