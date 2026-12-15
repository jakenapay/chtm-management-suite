<?php
/** Admin: manage hotel accounts (admins, staff, customers). */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_shell.php';
$user = require_role('hotel', ['Admin']);
$pdo = db('hotel');
$roles = ['Admin', 'Staff', 'Customer'];

if (is_post()) {
    verify_csrf();
    if (post('action') === 'add') {
        $name = (string) post('name');
        $email = (string) post('email');
        $password = (string) post('password');
        $role = in_array(post('role'), $roles, true) ? post('role') : 'Staff';
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            flash('error', 'Name, a valid email and a password of at least 6 characters are required.');
        } else {
            try {
                $pdo->prepare('INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)')
                    ->execute([$name, $email, password_hash($password, PASSWORD_BCRYPT), $role]);
                flash('success', "$role account for $name created.");
            } catch (PDOException $e) {
                flash('error', 'That email is already registered.');
            }
        }
    } elseif (post('action') === 'delete') {
        $id = (int) post('id');
        if ($id === $user['id']) {
            flash('error', 'You cannot delete your own account.');
        } else {
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            flash('success', 'Account deleted (with its reservations).');
        }
    }
    redirect('hotel/users.php');
}

$filter = in_array($_GET['role'] ?? '', $roles, true) ? $_GET['role'] : '';
$stmt = $pdo->prepare(
    'SELECT u.*, (SELECT COUNT(*) FROM reservations r WHERE r.guest_id = u.id) AS bookings
     FROM users u ' . ($filter ? 'WHERE u.role = ? ' : '') . "ORDER BY FIELD(u.role, 'Admin', 'Staff', 'Customer'), u.name"
);
$stmt->execute($filter ? [$filter] : []);
$users = $stmt->fetchAll();

hotel_shell_start('Users', 'hotel/users.php', $user);
?>
<div class="grid gap-6 xl:grid-cols-3">
  <form method="post" class="card h-fit space-y-4 p-6">
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <h2 class="card-title">Add account</h2>
    <div><label class="label">Full name</label><input class="input" name="name" required></div>
    <div><label class="label">Email</label><input class="input" type="email" name="email" required></div>
    <div><label class="label">Password</label><input class="input" type="password" name="password" minlength="6" required></div>
    <div><label class="label">Role</label>
      <select class="input" name="role"><?php foreach ($roles as $r): ?><option <?= $r === 'Staff' ? 'selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select>
    </div>
    <button class="btn btn-primary w-full"><?= icon('plus', 'h-4 w-4') ?> Create account</button>
  </form>

  <div class="card overflow-hidden xl:col-span-2">
    <div class="card-header">
      <h2 class="card-title">Accounts</h2>
      <div class="flex gap-1">
        <?php foreach (array_merge([''], $roles) as $r): ?>
          <a href="?role=<?= e($r) ?>" class="rounded-md px-2.5 py-1 text-xs font-medium <?= $filter === $r ? 'bg-slate-100 text-slate-900' : 'text-slate-500 hover:text-slate-900' ?>"><?= $r ?: 'All' ?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Bookings</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td class="font-medium text-slate-900"><?= e($u['name']) ?></td>
            <td><?= e($u['email']) ?></td>
            <td><?= status_badge($u['role']) ?></td>
            <td><?= (int) $u['bookings'] ?></td>
            <td class="text-right">
              <?php if ((int) $u['id'] !== $user['id']): ?>
                <form method="post" class="inline"><?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                  <button class="btn btn-ghost btn-sm text-rose-600" data-confirm="Delete <?= e($u['name']) ?> and all their reservations?"><?= icon('trash', 'h-4 w-4') ?></button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php app_shell_end();
