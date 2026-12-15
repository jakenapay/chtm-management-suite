<?php
/**
 * Database settings. Defaults match a fresh XAMPP or Laragon install
 * (user "root", empty password). Change here if yours differ.
 */
return [
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_user' => 'root',
    'db_pass' => '',

    // One database per system (prefixed so they never clash with the old hotel_db / pos_db).
    'db_names' => [
        'portal' => 'suite_portal_db',
        'hotel'  => 'suite_hotel_db',
        'pos'    => 'suite_pos_db',
    ],

    'app_name' => 'CHTM Management Suite',
    'currency' => '₱',
    'vat_rate' => 0.12, // VAT-inclusive pricing, used by the POS receipt breakdown
];
