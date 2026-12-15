<?php
/** Portal admins manage who can use the master login. */
require __DIR__ . '/includes/bootstrap.php';
$me = require_portal();
if ($me['role'] !== 'admin') {
    flash('error', 'Only portal admins can manage portal users.');
    redirect('portal.php');
}
$pdo = db('portal');

if (is_post()) {
    verify_csrf();
    $action = post('action');

    if ($action === 'add') {
        $username = (string) post('username');
        $name = (string) post('full_name');
        $password = (string) post('password');
        $role = post('role') === 'admin' ? 'admin' : 'user';

        if (!preg_match('/^[A-Za-z0-9_.]{3,50}$/', $username)) {
            flash('error', 'Username must be 3–50 letters, numbers, dots or underscores.');
        } elseif ($name === '' || strlen($password) < 6) {
            flash('error', 'Full name is required and the password needs at least 6 characters.');
        } else {
            try {
                $pdo->prepare('INSERT INTO portal_users (username, password, full_name, role) VALUES (?, ?, ?, ?)')
                    ->execute([$username, password_hash($password, PASSWORD_BCRYPT), $name, $role]);
                flash('success', "Portal user \"$username\" created.");
            } catch (PDOException $e) {
                flash('error', 'That username is already taken.');
            }
        }
    } elseif ($action === 'delete') {
        $id = (int) post('id');
        if ($id === $me['id']) {
            flash('error', 'You cannot delete your own account.');
        } else {
            $pdo->prepare('DELETE FROM portal_users WHERE id = ?')->execute([$id]);
            flash('success', 'Portal user removed.');
        }
    }
    redirect('portal_users.php');
}

$users = $pdo->query('SELECT id, username, full_name, role, last_login, created_at FROM portal_users ORDER BY id')->fetchAll();

portal_shell_start('Portal users', $me, 'portal_users.php');
?>
<div class="mb-8">
  <h1 class="text-xl font-semibold tracking-tight text-slate-900">Portal users</h1>
  <p class="mt-1 text-slate-500">People who can use the master login.</p>
</div>
<div class="grid gap-6 lg:grid-cols-3">
    <form method="post" class="card h-fit space-y-4 p-6">
      <?= csrf_field() ?><input type="hidden" name="action" value="add">
      <h2 class="card-title">Add portal user</h2>
      <div><label class="label">Full name</label><input class="input" name="full_name" required></div>
      <div><label class="label">Username</label><input class="input" name="username" required></div>
      <div><label class="label">Password</label><input class="input" type="password" name="password" minlength="6" required></div>
      <div><label class="label">Role</label>
        <select class="input" name="role"><option value="user">User</option><option value="admin">Admin</option></select>
      </div>
      <button class="btn btn-primary w-full"><?= icon('plus', 'h-4 w-4') ?> Create user</button>
    </form>

    <div class="card overflow-hidden lg:col-span-2">
      <div class="card-header"><h2 class="card-title">Accounts</h2><span class="text-sm text-slate-500"><?= count($users) ?> total</span></div>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Last login</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($users as $u): ?>
            <tr>
              <td class="font-medium text-slate-900"><?= e($u['full_name']) ?></td>
              <td><?= e($u['username']) ?></td>
              <td><?= status_badge($u['role']) ?></td>
              <td><?= $u['last_login'] ? e(date('M d, Y g:i A', strtotime($u['last_login']))) : '<span class="text-slate-400">Never</span>' ?></td>
              <td class="text-right">
                <?php if ((int) $u['id'] !== $me['id']): ?>
                  <form method="post" class="inline"><?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                    <button class="btn btn-ghost btn-sm text-rose-600" data-confirm="Delete this portal user?"><?= icon('trash', 'h-4 w-4') ?></button>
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
<?php portal_shell_end();
