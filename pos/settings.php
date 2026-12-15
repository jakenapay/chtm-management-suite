<?php
/** POS admin: appearance of the POS system. */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_shell.php';
$user = require_role('pos', ['admin']);
theme_handle_post('pos', 'pos/settings.php');

pos_shell_start('Settings', 'pos/settings.php', $user);
theme_form('pos');
app_shell_end();
