<?php
/** Portal admin: appearance of the master login and system chooser. */
require __DIR__ . '/includes/bootstrap.php';
$user = require_portal();
if ($user['role'] !== 'admin') {
    flash('error', 'Only portal admins can change settings.');
    redirect('portal.php');
}
theme_handle_post('portal', 'settings.php');

portal_shell_start('Settings', $user, 'settings.php');
?>
<div class="mb-8">
  <h1 class="text-xl font-semibold tracking-tight text-slate-900">Settings</h1>
  <p class="mt-1 text-slate-500">Theme for the master login and the system chooser. Each system's admin sets that system's theme.</p>
</div>
<?php theme_form('portal'); ?>
<?php portal_shell_end();
