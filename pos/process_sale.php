<?php
/**
 * Records a sale. Prices and totals are recomputed from the database (never
 * trusted from the browser), stock is locked while the sale is written, and
 * low-stock notifications go to every admin.
 */
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('pos', ['staff', 'admin']);

if (!is_post()) {
    redirect('pos/staff_dashboard.php');
}
verify_csrf();

// Merge cart lines into product_id => qty
$ids = (array) ($_POST['p_ids'] ?? []);
$qtys = (array) ($_POST['p_qtys'] ?? []);
$lines = [];
foreach ($ids as $idx => $pid) {
    $pid = (int) $pid;
    $qty = (int) ($qtys[$idx] ?? 0);
    if ($pid > 0 && $qty > 0) {
        $lines[$pid] = ($lines[$pid] ?? 0) + $qty;
    }
}
if (!$lines) {
    flash('error', 'The cart is empty.');
    redirect('pos/staff_dashboard.php');
}

$methods = ['Cash', 'GCash', 'Card'];
$method = in_array(post('payment_method'), $methods, true) ? post('payment_method') : 'Cash';
$paid = round((float) post('amount_paid'), 2);

$pdo = db('pos');
try {
    $pdo->beginTransaction();

    $placeholders = implode(',', array_fill(0, count($lines), '?'));
    $stmt = $pdo->prepare("SELECT id, name, price, stock, low_stock_threshold FROM products WHERE id IN ($placeholders) AND status = 'active' FOR UPDATE");
    $stmt->execute(array_keys($lines));
    $products = [];
    foreach ($stmt->fetchAll() as $p) {
        $products[(int) $p['id']] = $p;
    }

    $total = 0.0;
    foreach ($lines as $pid => $qty) {
        if (!isset($products[$pid])) {
            throw new RuntimeException('A product in the cart is no longer available.');
        }
        if ($products[$pid]['stock'] < $qty) {
            throw new RuntimeException("Not enough stock for {$products[$pid]['name']} (only {$products[$pid]['stock']} left).");
        }
        $total += $products[$pid]['price'] * $qty;
    }
    $total = round($total, 2);
    if ($paid + 0.0001 < $total) {
        throw new RuntimeException('Amount received is less than the total (' . money($total) . ').');
    }

    $vatRate = (float) cfg('vat_rate');
    $tax = round($total - $total / (1 + $vatRate), 2);

    $pdo->prepare('INSERT INTO transactions (staff_id, total_amount, tax_amount, payment_method, amount_paid, change_amount) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$user['id'], $total, $tax, $method, $paid, round($paid - $total, 2)]);
    $tid = (int) $pdo->lastInsertId();

    $item = $pdo->prepare('INSERT INTO transaction_items (transaction_id, product_id, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?)');
    $dec = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ?');
    $lowAlerts = [];
    foreach ($lines as $pid => $qty) {
        $p = $products[$pid];
        $item->execute([$tid, $pid, $qty, $p['price'], round($p['price'] * $qty, 2)]);
        $dec->execute([$qty, $pid]);
        $left = $p['stock'] - $qty;
        if ($left === 0) {
            $lowAlerts[] = "Out of stock: {$p['name']}.";
        } elseif ($left <= $p['low_stock_threshold'] && $p['stock'] > $p['low_stock_threshold']) {
            $lowAlerts[] = "Low stock: {$p['name']} has $left left.";
        }
    }

    if ($lowAlerts) {
        $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll(PDO::FETCH_COLUMN);
        $note = $pdo->prepare('INSERT INTO notifications (user_id, message) VALUES (?, ?)');
        foreach ($admins as $adminId) {
            foreach (array_unique($lowAlerts) as $msg) {
                $note->execute([$adminId, $msg]);
            }
        }
    }

    pos_log($user['id'], 'Sale', "Transaction #$tid Total: " . money($total) . " ($method)");
    $pdo->commit();
} catch (RuntimeException $e) {
    $pdo->rollBack();
    flash('error', $e->getMessage());
    redirect('pos/staff_dashboard.php');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[pos] sale failed: ' . $e->getMessage());
    flash('error', 'The sale could not be saved. Please try again.');
    redirect('pos/staff_dashboard.php');
}

flash('success', 'Sale completed.');
redirect('pos/view_receipt.php?id=' . $tid);
