<?php
/**
 * Inventory. Same rule as the original: saving a name that already exists
 * adds the stock to it and updates the price; otherwise a new product is created.
 */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_shell.php';
$user = require_role('pos', ['admin']);
$pdo = db('pos');
$categories = $pdo->query('SELECT * FROM categories ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);

if (is_post()) {
    verify_csrf();
    $action = post('action');

    if ($action === 'save') {
        $name = (string) post('n');
        $price = (float) post('p');
        $stock = (int) post('s');
        $cat = array_key_exists((int) post('c'), $categories) ? (int) post('c') : null;
        $threshold = max(0, (int) post('t', 5));

        if ($name === '' || $price <= 0 || $stock < 0) {
            flash('error', 'Name, a price above zero and a stock of 0 or more are required.');
        } else {
            $check = $pdo->prepare("SELECT id FROM products WHERE name = ? AND status = 'active'");
            $check->execute([$name]);
            if ($id = $check->fetchColumn()) {
                $pdo->prepare('UPDATE products SET stock = stock + ?, price = ?, low_stock_threshold = ? WHERE id = ?')->execute([$stock, $price, $threshold, $id]);
                pos_log($user['id'], 'Restock', "$name +$stock (price " . money($price) . ')');
                flash('success', "Stock updated for $name.");
            } else {
                $pdo->prepare('INSERT INTO products (name, price, stock, category_id, low_stock_threshold) VALUES (?, ?, ?, ?, ?)')->execute([$name, $price, $stock, $cat, $threshold]);
                pos_log($user['id'], 'Add Product', "$name, stock $stock, " . money($price));
                flash('success', "New product added: $name.");
            }
        }
    } elseif ($action === 'archive') {
        $id = (int) post('id');
        $stmt = $pdo->prepare("UPDATE products SET status = 'archived' WHERE id = ?");
        $stmt->execute([$id]);
        pos_log($user['id'], 'Archive Product', "Product #$id archived");
        flash('success', 'Product archived.');
    }
    redirect('pos/admin_products.php');
}

$q = trim((string) ($_GET['q'] ?? ''));
$stmt = $pdo->prepare(
    "SELECT p.*, c.name AS category FROM products p LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.status = 'active' AND p.name LIKE ? ORDER BY p.name ASC"
);
$stmt->execute(["%$q%"]);
$products = $stmt->fetchAll();

pos_shell_start('Inventory', 'pos/admin_products.php', $user);
?>
<div class="grid gap-6 xl:grid-cols-3">
  <form method="post" class="card h-fit space-y-4 p-6">
    <?= csrf_field() ?><input type="hidden" name="action" value="save">
    <div>
      <h2 class="card-title">Item entry</h2>
      <p class="mt-1 text-xs text-slate-500">Entering an existing product name adds to its stock and updates its price.</p>
    </div>
    <div><label class="label">Product name</label><input class="input" name="n" list="names" required>
      <datalist id="names"><?php foreach ($products as $p): ?><option value="<?= e($p['name']) ?>"><?php endforeach; ?></datalist></div>
    <div class="grid grid-cols-2 gap-3">
      <div><label class="label">Price (<?= e(cfg('currency')) ?>)</label><input class="input" type="number" step="0.01" min="0.01" name="p" required></div>
      <div><label class="label">Stock to add</label><input class="input" type="number" min="0" name="s" required></div>
    </div>
    <div class="grid grid-cols-2 gap-3">
      <div><label class="label">Category</label>
        <select class="input" name="c"><?php foreach ($categories as $id => $name): ?><option value="<?= (int) $id ?>"><?= e($name) ?></option><?php endforeach; ?></select></div>
      <div><label class="label">Low-stock alert</label><input class="input" type="number" min="0" name="t" value="5"></div>
    </div>
    <button class="btn btn-primary w-full"><?= icon('check', 'h-4 w-4') ?> Save item</button>
  </form>

  <div class="card overflow-hidden xl:col-span-2">
    <div class="card-header">
      <h2 class="card-title">Products <span class="ml-1 text-sm font-normal text-slate-500">(<?= count($products) ?>)</span></h2>
      <form class="relative">
        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400"><?= icon('search', 'h-4 w-4') ?></span>
        <input class="input w-56 py-2 pl-9" name="q" value="<?= e($q) ?>" placeholder="Search products">
      </form>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Product</th><th>Category</th><th>Price</th><th>Stock</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($products as $r):
            $low = $r['stock'] <= $r['low_stock_threshold']; ?>
          <tr>
            <td class="font-semibold text-slate-900"><?= e($r['name']) ?></td>
            <td><?= e($r['category'] ?? '—') ?></td>
            <td><?= money($r['price']) ?></td>
            <td><span class="<?= $low ? 'font-semibold text-rose-600' : '' ?>"><?= (int) $r['stock'] ?></span><?= $low ? ' <span class="ml-1 rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-rose-700">Low</span>' : '' ?></td>
            <td class="text-right">
              <form method="post" class="inline"><?= csrf_field() ?>
                <input type="hidden" name="action" value="archive"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <button class="btn btn-ghost btn-sm text-rose-600" title="Archive" data-confirm="Archive <?= e($r['name']) ?>? It will disappear from the terminal."><?= icon('trash', 'h-4 w-4') ?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$products): ?><tr><td colspan="5" class="py-10 text-center text-slate-400">No products found.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php app_shell_end();
