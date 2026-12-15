<?php
/** POS terminal login (needs the master portal login first). */
require __DIR__ . '/../includes/bootstrap.php';
require_portal();

if ($u = current_user('pos')) {
    redirect('pos/' . home_for('pos', $u['role']));
}

$username = '';
if (is_post()) {
    verify_csrf();
    $username = (string) post('username');
    $stmt = db('pos')->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $u = $stmt->fetch();

    if (!$u) {
        flash('error', 'Account not found.');
    } elseif (!password_verify((string) post('password'), $u['password'])) {
        flash('error', 'Invalid password.');
    } else {
        login_user('pos', ['id' => (int) $u['id'], 'name' => $u['full_name'] ?: $u['username'], 'role' => $u['role']]);
        pos_log((int) $u['id'], 'Login', 'Logged in via suite portal');
        redirect('pos/' . home_for('pos', $u['role']));
    }
}

auth_page_start('Terminal Login', 'pos', 'CHTM POS Management', 'cart');
?>
<form method="post" class="space-y-5">
  <?= csrf_field() ?>
  <div>
    <label class="label" for="username">Username</label>
    <input class="input" id="username" name="username" value="<?= e($username) ?>" required autofocus autocomplete="username">
  </div>
  <div>
    <label class="label" for="password">Password</label>
    <input class="input" type="password" id="password" name="password" required autocomplete="current-password">
  </div>
  <button class="btn btn-primary w-full py-3 tracking-wide"><?= icon('lock', 'h-4 w-4') ?> AUTHORIZE ACCESS</button>
</form>
<?php auth_page_end('<a class="hover:text-slate-900" href="' . e(url('portal.php')) . '">&larr; Back to system selection</a>');
