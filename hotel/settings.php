<?php
/** Hotel admin: appearance of the hotel system. */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/_shell.php';
$user = require_role('hotel', ['Admin']);
theme_handle_post('hotel', 'hotel/settings.php');

hotel_shell_start('Settings', 'hotel/settings.php', $user);
theme_form('hotel');
app_shell_end();
