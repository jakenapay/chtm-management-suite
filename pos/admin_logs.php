<?php
/** Admin: activity log viewer (logins, sales, voids, inventory changes). */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_shell.php';
$user = require_role('pos', ['admin']);
$pdo = db('pos');

$actions = $pdo->query('SELECT DISTINCT action FROM activity_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
$filter = in_array($_GET['action'] ?? '', $actions, true) ? $_GET['action'] : '';
$date = valid_date((string) ($_GET['date'] ?? '')) ? $_GET['date'] : '';

$where = [];
$params = [];
if ($filter) { $where[] = 'l.action = ?'; $params[] = $filter; }
if ($date)   { $where[] = 'DATE(l.created_at) = ?'; $params[] = $date; }

$stmt = $pdo->prepare(
    'SELECT l.*, u.username, u.full_name, u.role FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id '
    . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY l.created_at DESC, l.id DESC LIMIT 300'
);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$tones = ['Login' => 'bg-sky-100 text-sky-700', 'Logout' => 'bg-slate-200 text-slate-700', 'Sale' => 'bg-emerald-100 text-emerald-700', 'Void' => 'bg-rose-100 text-rose-700'];

pos_shell_start('Activity Logs', 'pos/admin_logs.php', $user);
?>
<div class="card overflow-hidden">
  <form class="card-header flex-wrap justify-start">
    <select class="input w-48 py-2" name="action" onchange="this.form.submit()">
      <option value="">All actions</option>
      <?php foreach ($actions as $a): ?><option <?= $a === $filter ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?>
    </select>
    <input class="input w-44 py-2" type="date" name="date" value="<?= e($date) ?>" onchange="this.form.submit()">
    <?php if ($filter || $date): ?><a href="<?= e(url('pos/admin_logs.php')) ?>" class="btn btn-ghost btn-sm">Clear</a><?php endif; ?>
    <span class="ml-auto text-sm text-slate-500">Showing latest <?= count($logs) ?></span>
  </form>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>When</th><th>User</th><th>Action</th><th>Details</th></tr></thead>
      <tbody>
      <?php foreach ($logs as $l): ?>
        <tr>
          <td class="text-slate-500"><?= e(date('M d, Y g:i:s A', strtotime($l['created_at']))) ?></td>
          <td><span class="font-medium text-slate-900"><?= e($l['full_name'] ?? 'Deleted user') ?></span> <span class="text-xs text-slate-400">@<?= e($l['username'] ?? '?') ?></span></td>
          <td><span class="rounded-full px-2.5 py-0.5 text-xs font-medium <?= $tones[$l['action']] ?? 'bg-amber-100 text-amber-700' ?>"><?= e($l['action']) ?></span></td>
          <td class="whitespace-normal text-slate-600"><?= e($l['details']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$logs): ?><tr><td colspan="4" class="py-10 text-center text-slate-400">No activity recorded.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php app_shell_end();
