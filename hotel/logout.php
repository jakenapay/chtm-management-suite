<?php
/** Leaves the hotel system only; the master portal login stays active. */
require __DIR__ . '/../includes/bootstrap.php';

logout_user('hotel');
flash('success', 'Signed out of the Hotel Reservation system.');
redirect('portal.php');
