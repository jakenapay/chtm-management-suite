<?php
/** Master sign-out: ends the portal session and every system session. */
require __DIR__ . '/includes/bootstrap.php';

$_SESSION = [];
session_regenerate_id(true);
flash('success', 'You have been signed out.');
redirect('index.php');
