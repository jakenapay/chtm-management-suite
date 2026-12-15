<?php
/**
 * One-click installer: creates the three databases from database/schema.sql.
 * Open http://localhost/<folder>/install.php once after copying the project.
 */
require __DIR__ . '/includes/bootstrap.php';

function server_pdo(): PDO
{
    $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', cfg('db_host'), cfg('db_port'));
    return new PDO($dsn, cfg('db_user'), cfg('db_pass'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

/** Split schema.sql into statements (the file contains no ';' inside values). */
function schema_statements(string $sql): array
{
    $lines = array_filter(preg_split('/\R/', $sql), function ($l) {
        return strpos(ltrim($l), '--') !== 0;
    });
    return array_filter(array_map('trim', explode(';', implode("\n", $lines))));
}

$serverError = null;
$installed = false;
try {
    $pdo = server_pdo();
    $installed = (bool) $pdo->query("SHOW DATABASES LIKE " . $pdo->quote(cfg('db_names')['portal']))->fetchColumn();
} catch (PDOException $e) {
    $serverError = 'Cannot reach MySQL at ' . cfg('db_host') . ':' . cfg('db_port') . '. Start MySQL in Laragon / XAMPP and check config.php.';
}

$done = false;
if (is_post() && !$serverError) {
    verify_csrf();
    try {
        foreach (schema_statements((string) file_get_contents(APP_ROOT . '/database/schema.sql')) as $stmt) {
            $pdo->exec($stmt);
        }
        // Fresh databases: drop any old system logins.
        unset($_SESSION['portal'], $_SESSION['hotel'], $_SESSION['pos']);
        $done = true;
        $installed = true;
    } catch (PDOException $e) {
        error_log('[suite] install failed: ' . $e->getMessage());
        $serverError = 'Installation failed: ' . $e->getMessage();
    }
}

page_head('Installer');
?>
<div class="min-h-full px-4 py-12">
  <div class="mx-auto max-w-2xl">
    <div class="mb-8 flex items-center gap-3">
      <?= brand_mark('h-9 w-9') ?>
      <div>
        <h1 class="text-lg font-semibold text-slate-900">CHTM Suite installer</h1>
        <p class="text-sm text-slate-500">Creates the portal, hotel and POS databases with sample data.</p>
      </div>
    </div>

    <?php render_flashes(); ?>

    <?php if ($serverError): ?>
      <div class="mb-6 rounded-lg border border-rose-200 bg-rose-50 p-4 text-rose-800"><?= e($serverError) ?></div>
    <?php endif; ?>

    <?php if ($done): ?>
      <div class="mb-6 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-emerald-800">Databases created. You can sign in now.</div>
    <?php endif; ?>

    <div class="card p-6">
      <h2 class="card-title">Databases</h2>
      <ul class="mt-3 space-y-1 text-sm text-slate-600">
        <?php foreach (cfg('db_names') as $sys => $name): ?>
          <li><span class="inline-block w-16 font-medium capitalize text-slate-800"><?= e($sys) ?></span> <code class="rounded bg-slate-100 px-1.5 py-0.5"><?= e($name) ?></code></li>
        <?php endforeach; ?>
      </ul>

      <?php if (!$serverError): ?>
        <form method="post" class="mt-6 flex flex-wrap items-center gap-3">
          <?= csrf_field() ?>
          <button class="btn <?= $installed ? 'btn-danger' : 'btn-primary' ?>"
            <?= $installed ? 'data-confirm="This deletes all data in the three suite databases and restores the sample data. Continue?"' : '' ?>>
            <?= $installed ? 'Reset databases' : 'Install databases' ?>
          </button>
          <?php if ($installed): ?>
            <a href="<?= e(url('index.php')) ?>" class="btn btn-secondary">Go to login <?= icon('arrow-right', 'h-4 w-4') ?></a>
          <?php endif; ?>
        </form>
      <?php endif; ?>
    </div>

    <div class="card mt-6 overflow-hidden">
      <div class="card-header"><h2 class="card-title">Default accounts</h2></div>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Where</th><th>Role</th><th>Login</th><th>Password</th></tr></thead>
          <tbody>
            <tr><td>Master portal</td><td>Admin</td><td>admin</td><td>admin123</td></tr>
            <tr><td>Hotel</td><td>Admin</td><td>admin@test.com</td><td>admin123</td></tr>
            <tr><td>Hotel</td><td>Staff</td><td>staff@test.com</td><td>staff123</td></tr>
            <tr><td>Hotel</td><td>Customer</td><td>customer@test.com</td><td>customer123</td></tr>
            <tr><td>POS</td><td>Admin</td><td>admin</td><td>admin123</td></tr>
            <tr><td>POS</td><td>Staff (cashier)</td><td>staff</td><td>staff123</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<?php page_foot();
