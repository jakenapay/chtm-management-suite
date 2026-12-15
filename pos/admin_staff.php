<?php
/** Admin: manage POS accounts (admins and cashiers). */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_shell.php';
$user = require_role('pos', ['admin']);
$pdo = db('pos');
$roles = ['admin', 'staff'];

if (is_post()) {
    verify_csrf();
    $action = post('action');

    if ($action === 'add') {
        $username = (string) post('username');
        $name = (string) post('full_name');
        $contact = (string) post('contact');
        $password = (string) post('password');
        $role = in_array(post('role'), $roles, true) ? post('role') : 'staff';

        if (!preg_match('/^[A-Za-z0-9_.]{3,50}$/', $username)) {
            flash('error', 'Username must be 3–50 letters, numbers, dots or underscores.');
        } elseif ($name === '' || strlen($password) < 6) {
            flash('error', 'Full name is required and the password needs at least 6 characters.');
        } else {
            try {
                $pdo->prepare('INSERT INTO users (username, password, full_name, contact_details, role) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$username, password_hash($password, PASSWORD_BCRYPT), $name, substr($contact, 0, 20), $role]);
                pos_log($user['id'], 'Add User', "Created $role account '$username'");
                flash('success', "Account \"$username\" created.");
            } catch (PDOException $e) {
                flash('error', 'That username is already taken.');
            }
        }
    } elseif ($action === 'reset') {
        $password = (string) post('password');
        if (strlen($password) < 6) {
            flash('error', 'New password needs at least 6 characters.');
        } else {
            $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_BCRYPT), (int) post('id')]);
            pos_log($user['id'], 'Reset Password', 'User #' . (int) post('id'));
            flash('success', 'Password updated.');
        }
    } elseif ($action === 'delete') {
        $id = (int) post('id');
        if ($id === $user['id']) {
            flash('error', 'You cannot delete your own account.');
        } else {
            try {
                $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
                pos_log($user['id'], 'Delete User', "User #$id deleted");
                flash('success', 'Account deleted.');
            } catch (PDOException $e) {
                flash('error', 'This user has recorded sales and cannot be deleted (sales history must be kept).');
            }
        }
    }
    redirect('pos/admin_staff.php');
}

$users = $pdo->query(
    "SELECT u.*, (SELECT COUNT(*) FROM transactions t WHERE t.staff_id = u.id) AS sales
     FROM users u ORDER BY FIELD(u.role, 'admin', 'staff'), u.full_name"
)->fetchAll();

pos_shell_start('Manage Staff', 'pos/admin_staff.php', $user);
?>
<div class="grid gap-6 xl:grid-cols-3">
  <form method="post" class="card h-fit space-y-4 p-6">
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <h2 class="card-title">Add account</h2>
    <div><label class="label">Full name</label><input class="input" name="full_name" required></div>
    <div class="grid grid-cols-2 gap-3">
      <div><label class="label">Username</label><input class="input" name="username" required></div>
      <div><label class="label">Contact no.</label><input class="input" name="contact" maxlength="20"></div>
    </div>
    <div><label class="label">Password</label><input class="input" type="password" name="password" minlength="6" required></div>
    <div><label class="label">Role</label>
      <select class="input" name="role"><option value="staff">Staff (cashier)</option><option value="admin">Admin</option></select></div>
    <button class="btn btn-primary w-full"><?= icon('plus', 'h-4 w-4') ?> Create account</button>
  </form>

  <div class="card overflow-hidden xl:col-span-2">
    <div class="card-header"><h2 class="card-title">Accounts</h2><span class="text-sm text-slate-500"><?= count($users) ?> total</span></div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Contact</th><th>Sales</th><th class="text-right">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td class="font-medium text-slate-900"><?= e($u['full_name']) ?></td>
            <td><?= e($u['username']) ?></td>
            <td><?= status_badge($u['role']) ?></td>
            <td><?= e($u['contact_details'] ?: '—') ?></td>
            <td><?= (int) $u['sales'] ?></td>
            <td class="text-right">
              <form method="post" class="inline-flex items-center gap-1"><?= csrf_field() ?>
                <input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                <input class="input w-32 py-1.5 text-xs" type="password" name="password" placeholder="New password" minlength="6" required>
                <button class="btn btn-secondary btn-sm" title="Reset password"><?= icon('key', 'h-4 w-4') ?></button>
              </form>
              <?php if ((int) $u['id'] !== $user['id']): ?>
                <form method="post" class="inline"><?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                  <button class="btn btn-ghost btn-sm text-rose-600" data-confirm="Delete <?= e($u['username']) ?>?"><?= icon('trash', 'h-4 w-4') ?></button>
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
