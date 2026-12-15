<?php
/** POS terminal for cashiers (and admins). */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_shell.php';
$user = require_role('pos', ['staff', 'admin']);
$pdo = db('pos');

$products = $pdo->query(
    "SELECT p.id, p.name, p.price, p.stock, p.category_id, c.name AS category
     FROM products p LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.status = 'active' AND p.stock > 0 ORDER BY p.name"
)->fetchAll();
$categories = $pdo->query('SELECT id, name FROM categories ORDER BY id')->fetchAll();

$catColors = ['bg-sky-500', 'bg-amber-500', 'bg-emerald-500', 'bg-violet-500'];

pos_shell_start('POS Terminal', 'pos/staff_dashboard.php', $user);
?>
<div class="grid gap-6 xl:grid-cols-3">
  <!-- Products -->
  <section class="xl:col-span-2">
    <div class="mb-4 flex flex-wrap items-center gap-2">
      <div class="relative flex-1 min-w-[14rem]">
        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400"><?= icon('search', 'h-4 w-4') ?></span>
        <input id="search" class="input pl-9" placeholder="Search products…" autocomplete="off">
      </div>
      <div class="flex flex-wrap gap-1" id="cats">
        <button type="button" data-cat="" class="cat-btn rounded-md bg-slate-900 px-3 py-1.5 text-xs font-medium text-surface">All</button>
        <?php foreach ($categories as $c): ?>
          <button type="button" data-cat="<?= (int) $c['id'] ?>" class="cat-btn rounded-md border border-slate-200 bg-surface px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50"><?= e($c['name']) ?></button>
        <?php endforeach; ?>
      </div>
    </div>

    <div id="grid" class="grid grid-cols-2 gap-3 sm:grid-cols-3 2xl:grid-cols-4">
      <?php foreach ($products as $p): ?>
        <button type="button" class="product card group flex flex-col items-start p-4 text-left transition-colors hover:border-accent"
          data-id="<?= (int) $p['id'] ?>" data-cat="<?= (int) $p['category_id'] ?>" data-name="<?= e(strtolower($p['name'])) ?>">
          <span class="inline-flex items-center gap-1.5 text-xs text-slate-500"><span class="h-1.5 w-1.5 rounded-full <?= $catColors[((int) $p['category_id'] - 1) % 4] ?? $catColors[0] ?>"></span><?= e($p['category'] ?? 'Other') ?></span>
          <span class="mt-2 line-clamp-2 font-medium text-slate-900"><?= e($p['name']) ?></span>
          <span class="mt-auto flex w-full items-end justify-between pt-3">
            <span class="text-base font-semibold text-slate-900"><?= money($p['price']) ?></span>
            <span class="text-xs text-slate-400"><?= (int) $p['stock'] ?> left</span>
          </span>
        </button>
      <?php endforeach; ?>
    </div>
    <p id="empty" class="hidden py-16 text-center text-slate-400">No products match.</p>
    <?php if (!$products): ?><p class="py-16 text-center text-slate-400">No products in stock. An admin can add some under Products.</p><?php endif; ?>
  </section>

  <!-- Cart -->
  <aside class="xl:sticky xl:top-24 xl:self-start">
    <form action="<?= e(url('pos/process_sale.php')) ?>" method="post" id="sale" class="card flex flex-col">
      <?= csrf_field() ?>
      <div class="card-header">
        <h2 class="card-title flex items-center gap-2"><?= icon('cart', 'h-4 w-4 text-slate-400') ?> Cart</h2>
        <button type="button" id="clear" class="text-xs font-medium text-slate-500 hover:text-rose-600">Clear</button>
      </div>
      <div id="cart" class="max-h-80 min-h-[10rem] divide-y divide-slate-200 overflow-y-auto px-5"></div>
      <div id="h-in"></div>

      <div class="space-y-3 border-t border-slate-200 p-5">
        <div class="flex justify-between text-sm text-slate-500"><span>VAT (<?= (int) (cfg('vat_rate') * 100) ?>%, included)</span><span id="vat">₱0.00</span></div>
        <div class="flex items-end justify-between"><span class="font-medium text-slate-500">Total</span><span id="t-disp" class="text-2xl font-semibold text-slate-900">₱0.00</span></div>

        <div class="pt-2"><label class="label">Payment</label>
          <select class="input" name="payment_method" id="method">
            <option>Cash</option><option>GCash</option><option>Card</option>
          </select></div>
        <div><label class="label">Amount received</label>
          <input class="input text-base font-medium" type="number" step="0.01" min="0" name="amount_paid" id="paid" placeholder="0.00" required></div>
        <div class="flex justify-between rounded-md bg-slate-50 px-4 py-3"><span class="text-slate-500">Change</span><span id="change" class="font-semibold text-slate-900">₱0.00</span></div>
        <button id="checkout" class="btn btn-primary w-full py-3" disabled><?= icon('check', 'h-4 w-4') ?> Checkout</button>
      </div>
    </form>
  </aside>
</div>

<script>
(function () {
  var PRODUCTS = <?= json_encode(array_column(array_map(function ($p) {
      return ['id' => (int) $p['id'], 'name' => $p['name'], 'price' => (float) $p['price'], 'stock' => (int) $p['stock']];
  }, $products), null, 'id'), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var CUR = <?= json_encode(cfg('currency')) ?>, VAT = <?= json_encode((float) cfg('vat_rate')) ?>;
  var cart = [];
  var $ = function (id) { return document.getElementById(id); };
  var fmt = function (n) { return CUR + n.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2}); };

  function add(id) {
    var p = PRODUCTS[id], item = cart.find(function (i) { return i.id === id; });
    if (item) { if (item.qty < p.stock) item.qty++; else return flashLimit(p); }
    else cart.push({id: id, name: p.name, price: p.price, qty: 1});
    render();
  }
  function flashLimit(p) { alert('Only ' + p.stock + ' of "' + p.name + '" in stock.'); }
  function change(id, delta) {
    var item = cart.find(function (i) { return i.id === id; });
    if (!item) return;
    if (delta > 0 && item.qty >= PRODUCTS[id].stock) return flashLimit(PRODUCTS[id]);
    item.qty += delta;
    if (item.qty <= 0) cart = cart.filter(function (i) { return i.id !== id; });
    render();
  }
  function total() { return cart.reduce(function (s, i) { return s + i.price * i.qty; }, 0); }

  function render() {
    var box = $('cart'), hidden = $('h-in');
    box.innerHTML = ''; hidden.innerHTML = '';
    if (!cart.length) box.innerHTML = '<p class="py-12 text-center text-sm text-slate-400">Tap a product to add it.</p>';
    cart.forEach(function (i) {
      var row = document.createElement('div');
      row.className = 'flex items-center gap-3 py-3';
      row.innerHTML = '<div class="min-w-0 flex-1"><div class="truncate text-sm font-medium text-slate-900"></div><div class="text-xs text-slate-500"></div></div>'
        + '<div class="flex items-center rounded-lg ring-1 ring-slate-200"><button type="button" class="px-2 py-1 text-slate-600 hover:text-accent" data-d="-1">&minus;</button>'
        + '<span class="w-7 text-center text-sm font-semibold"></span><button type="button" class="px-2 py-1 text-slate-600 hover:text-accent" data-d="1">+</button></div>'
        + '<div class="w-20 text-right text-sm font-semibold"></div>';
      row.querySelector('.truncate').textContent = i.name;
      row.querySelector('.text-xs').textContent = fmt(i.price) + ' each';
      row.querySelector('span').textContent = i.qty;
      row.querySelector('.w-20').textContent = fmt(i.price * i.qty);
      row.querySelectorAll('[data-d]').forEach(function (b) { b.onclick = function () { change(i.id, +b.dataset.d); }; });
      box.appendChild(row);
      [['p_ids[]', i.id], ['p_qtys[]', i.qty]].forEach(function (f) {
        var inp = document.createElement('input');
        inp.type = 'hidden'; inp.name = f[0]; inp.value = f[1];
        hidden.appendChild(inp);
      });
    });
    var t = total();
    $('t-disp').textContent = fmt(t);
    $('vat').textContent = fmt(t - t / (1 + VAT));
    if ($('method').value !== 'Cash') $('paid').value = t ? t.toFixed(2) : '';
    updateChange();
  }
  function updateChange() {
    var t = total(), paid = parseFloat($('paid').value) || 0, ch = paid - t;
    $('change').textContent = ch >= 0 ? fmt(ch) : 'Insufficient';
    $('change').className = 'font-semibold ' + (ch >= 0 ? 'text-emerald-600' : 'text-rose-600');
    $('checkout').disabled = !cart.length || paid + 0.0001 < t;
  }

  document.querySelectorAll('.product').forEach(function (b) { b.addEventListener('click', function () { add(+b.dataset.id); }); });
  $('paid').addEventListener('input', updateChange);
  $('method').addEventListener('change', render);
  $('clear').addEventListener('click', function () { cart = []; render(); });

  var activeCat = '';
  function filter() {
    var q = $('search').value.toLowerCase().trim(), shown = 0;
    document.querySelectorAll('.product').forEach(function (b) {
      var ok = (!activeCat || b.dataset.cat === activeCat) && b.dataset.name.indexOf(q) !== -1;
      b.classList.toggle('hidden', !ok); if (ok) shown++;
    });
    $('empty').classList.toggle('hidden', shown > 0 || !Object.keys(PRODUCTS).length);
  }
  $('search').addEventListener('input', filter);
  document.querySelectorAll('.cat-btn').forEach(function (b) {
    b.addEventListener('click', function () {
      activeCat = b.dataset.cat;
      document.querySelectorAll('.cat-btn').forEach(function (x) {
        x.className = 'cat-btn rounded-md px-3 py-1.5 text-xs font-medium ' + (x === b ? 'bg-slate-900 text-surface' : 'border border-slate-200 bg-surface text-slate-600 hover:bg-slate-50');
      });
      filter();
    });
  });
  $('sale').addEventListener('submit', function () { $('checkout').disabled = true; });
  render();
})();
</script>
<?php app_shell_end();
