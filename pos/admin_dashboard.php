<?php
/** POS admin overview: today's revenue, stock alerts, notifications, recent sales. */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_shell.php';
$user = require_role('pos', ['admin']);
$pdo = db('pos');

if (is_post() && post('action') === 'read_all') {
    verify_csrf();
    $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([$user['id']]);
    redirect('pos/admin_dashboard.php');
}

$today = $pdo->query("SELECT COALESCE(SUM(total_amount),0) total, COUNT(*) cnt FROM transactions WHERE status = 'completed' AND DATE(created_at) = CURDATE()")->fetch();
$lowItems = $pdo->query("SELECT p.*, c.name AS category FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.stock <= p.low_stock_threshold AND p.status = 'active' ORDER BY p.stock")->fetchAll();
$productCount = (int) $pdo->query("SELECT COUNT(*) FROM products WHERE status = 'active'")->fetchColumn();

$recent = $pdo->query(
    'SELECT t.*, u.full_name AS cashier FROM transactions t LEFT JOIN users u ON u.id = t.staff_id ORDER BY t.created_at DESC LIMIT 6'
)->fetchAll();

$notes = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC LIMIT 8');
$notes->execute([$user['id']]);
$notes = $notes->fetchAll();

// Last 7 days revenue
$rows = $pdo->query(
    "SELECT DATE(created_at) d, SUM(total_amount) s FROM transactions
     WHERE status = 'completed' AND created_at >= CURDATE() - INTERVAL 6 DAY GROUP BY DATE(created_at)"
)->fetchAll(PDO::FETCH_KEY_PAIR);
$week = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i day"));
    $week[$d] = (float) ($rows[$d] ?? 0);
}
$maxDay = max($week) ?: 1;

pos_shell_start('Dashboard Overview', 'pos/admin_dashboard.php', $user);
?>
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
  <?= stat_card("Today's revenue", money($today['total']), 'cash', 'emerald') ?>
  <?= stat_card("Today's transactions", (string) $today['cnt'], 'receipt') ?>
  <?= stat_card('Stock alerts', (string) count($lowItems), 'bell', 'rose') ?>
  <?= stat_card('Active products', (string) $productCount, 'box', 'sky') ?>
</div>

<div class="mt-6 grid gap-6 xl:grid-cols-3">
  <div class="card p-5 xl:col-span-2">
    <h2 class="card-title">Revenue — last 7 days</h2>
    <div class="mt-6 flex h-48 items-end gap-3">
      <?php foreach ($week as $d => $v): ?>
        <div class="group flex flex-1 flex-col items-center gap-2">
          <div class="text-[11px] font-medium text-slate-500 opacity-0 transition group-hover:opacity-100"><?= money($v) ?></div>
          <div class="w-full rounded-sm <?= $d === date('Y-m-d') ? 'bg-accent' : 'bg-accent/30' ?>" style="height: <?= max(4, round($v / $maxDay * 140)) ?>px"></div>
          <div class="text-xs text-slate-500"><?= date('D', strtotime($d)) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card overflow-hidden">
    <div class="card-header">
      <h2 class="card-title">Notifications</h2>
      <?php if ($notes): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_all"><button class="text-xs font-medium text-accent hover:underline">Mark all read</button></form>
      <?php endif; ?>
    </div>
    <ul class="divide-y divide-slate-100">
      <?php foreach ($notes as $n): ?>
        <li class="flex gap-3 px-5 py-3 text-sm"><span class="mt-0.5 text-rose-500"><?= icon('bell', 'h-4 w-4') ?></span>
          <div><div class="text-slate-700"><?= e($n['message']) ?></div><div class="text-xs text-slate-400"><?= e(date('M d, g:i A', strtotime($n['created_at']))) ?></div></div></li>
      <?php endforeach; ?>
      <?php if (!$notes): ?><li class="px-5 py-10 text-center text-sm text-slate-400">You're all caught up.</li><?php endif; ?>
    </ul>
  </div>
</div>

<div class="mt-6 grid gap-6 xl:grid-cols-2">
  <div class="card overflow-hidden">
    <div class="card-header"><h2 class="card-title">Low stock</h2><a href="<?= e(url('pos/admin_products.php')) ?>" class="font-medium text-accent hover:underline">Restock</a></div>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Product</th><th>Category</th><th>Stock</th><th>Alert at</th></tr></thead>
      <tbody>
      <?php foreach ($lowItems as $p): ?>
        <tr><td class="font-medium text-slate-900"><?= e($p['name']) ?></td><td><?= e($p['category'] ?? '—') ?></td>
          <td><span class="font-semibold <?= $p['stock'] == 0 ? 'text-rose-600' : 'text-amber-600' ?>"><?= (int) $p['stock'] ?></span></td><td><?= (int) $p['low_stock_threshold'] ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$lowItems): ?><tr><td colspan="4" class="py-8 text-center text-slate-400">All products are well stocked.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>

  <div class="card overflow-hidden">
    <div class="card-header"><h2 class="card-title">Recent transactions</h2><a href="<?= e(url('pos/manage_transactions.php')) ?>" class="font-medium text-accent hover:underline">All reports</a></div>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>#</th><th>Cashier</th><th>Total</th><th>Status</th><th>Time</th></tr></thead>
      <tbody>
      <?php foreach ($recent as $t): ?>
        <tr><td><a class="font-medium text-accent hover:underline" href="<?= e(url('pos/view_receipt.php?id=' . (int) $t['id'])) ?>">#<?= (int) $t['id'] ?></a></td>
          <td><?= e($t['cashier'] ?? '—') ?></td><td><?= money($t['total_amount']) ?></td><td><?= status_badge($t['status']) ?></td>
          <td class="text-slate-500"><?= e(date('M d, g:i A', strtotime($t['created_at']))) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$recent): ?><tr><td colspan="5" class="py-8 text-center text-slate-400">No sales yet.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
</div>
<?php app_shell_end();
