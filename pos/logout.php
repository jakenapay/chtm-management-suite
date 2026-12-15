<?php
/** Leaves the POS system only; the master portal login stays active. */
require __DIR__ . '/../includes/bootstrap.php';

if ($u = current_user('pos')) {
    pos_log($u['id'], 'Logout', 'Signed out of the POS');
}
logout_user('pos');
flash('success', 'Signed out of the Point of Sale system.');
redirect('portal.php');
