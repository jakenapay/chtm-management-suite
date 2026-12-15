<?php
/** Customer self-registration (the original had no way to create these accounts). */
require __DIR__ . '/../includes/bootstrap.php';
require_portal();

$name = $email = '';
if (is_post()) {
    verify_csrf();
    $name = (string) post('name');
    $email = (string) post('email');
    $password = (string) post('password');

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('error', 'Please enter your name and a valid email.');
    } elseif (strlen($password) < 6 || $password !== post('password_confirm')) {
        flash('error', 'Passwords must match and be at least 6 characters.');
    } else {
        try {
            $pdo = db('hotel');
            $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'Customer')")
                ->execute([$name, $email, password_hash($password, PASSWORD_BCRYPT)]);
            login_user('hotel', ['id' => (int) $pdo->lastInsertId(), 'name' => $name, 'email' => $email, 'role' => 'Customer']);
            flash('success', 'Welcome! Your customer account is ready.');
            redirect('hotel/customer.php');
        } catch (PDOException $e) {
            flash('error', 'An account with that email already exists.');
        }
    }
}

auth_page_start('Create customer account', 'hotel', 'Book rooms and track your reservations', 'user');
?>
<form method="post" class="space-y-4">
  <?= csrf_field() ?>
  <div><label class="label">Full name</label><input class="input" name="name" value="<?= e($name) ?>" required></div>
  <div><label class="label">Email</label><input class="input" type="email" name="email" value="<?= e($email) ?>" required></div>
  <div class="grid grid-cols-2 gap-3">
    <div><label class="label">Password</label><input class="input" type="password" name="password" minlength="6" required></div>
    <div><label class="label">Confirm</label><input class="input" type="password" name="password_confirm" minlength="6" required></div>
  </div>
  <button class="btn btn-primary w-full py-3">Create account</button>
  <p class="text-center text-sm text-slate-500">Already registered? <a class="font-medium text-accent hover:underline" href="<?= e(url('hotel/index.php')) ?>">Sign in</a></p>
</form>
<?php auth_page_end();
