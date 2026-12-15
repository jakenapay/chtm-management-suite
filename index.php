<?php
/** Master login: the single entry point to the suite. */
require __DIR__ . '/includes/bootstrap.php';

if (current_user('portal')) {
    redirect('portal.php');
}

$username = '';
if (is_post()) {
    verify_csrf();
    $username = (string) post('username');
    $password = (string) post('password');

    $stmt = db('portal')->prepare('SELECT * FROM portal_users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        db('portal')->prepare('UPDATE portal_users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);
        login_user('portal', ['id' => (int) $user['id'], 'name' => $user['full_name'], 'role' => $user['role'], 'username' => $user['username']]);
        redirect('portal.php');
    }
    flash('error', 'Invalid username or password.');
}

auth_page_start('CHTM Management Suite', 'portal', 'Master login — sign in to choose a system', 'shield');
?>
<form method="post" class="space-y-5">
  <?= csrf_field() ?>
  <div>
    <label class="label" for="username">Username</label>
    <input class="input" id="username" name="username" value="<?= e($username) ?>" required autofocus autocomplete="username">
  </div>
  <div>
    <label class="label" for="password">Password</label>
    <input class="input" id="password" type="password" name="password" required autocomplete="current-password">
  </div>
  <button class="btn btn-primary w-full py-3"><?= icon('login', 'h-4 w-4') ?> Sign in</button>
</form>
<?php auth_page_end('Hotel Reservation &middot; Point of Sale');
