<?php
/** Hotel login (needs the master portal login first). */
require __DIR__ . '/../includes/bootstrap.php';
require_portal();

if ($u = current_user('hotel')) {
    redirect('hotel/' . home_for('hotel', $u['role']));
}

$email = '';
if (is_post()) {
    verify_csrf();
    $email = (string) post('email');
    $stmt = db('hotel')->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $row = $stmt->fetch();

    if ($row && password_verify((string) post('password'), $row['password'])) {
        login_user('hotel', ['id' => (int) $row['id'], 'name' => $row['name'], 'email' => $row['email'], 'role' => $row['role']]);
        redirect('hotel/' . home_for('hotel', $row['role']));
    }
    flash('error', 'Invalid email or password.');
}

auth_page_start('Hotel Reservation', 'hotel', 'Sign in with your hotel account', 'building');
?>
<form method="post" class="space-y-5">
  <?= csrf_field() ?>
  <div>
    <label class="label" for="email">Email</label>
    <input class="input" type="email" id="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="username">
  </div>
  <div>
    <label class="label" for="password">Password</label>
    <input class="input" type="password" id="password" name="password" required autocomplete="current-password">
  </div>
  <button class="btn btn-primary w-full py-3"><?= icon('login', 'h-4 w-4') ?> Sign in</button>
  <p class="text-center text-sm text-slate-500">New customer? <a class="font-medium text-accent hover:underline" href="<?= e(url('hotel/register.php')) ?>">Create an account</a></p>
</form>
<?php auth_page_end('<a class="hover:text-slate-900" href="' . e(url('portal.php')) . '">&larr; Back to system selection</a>');
