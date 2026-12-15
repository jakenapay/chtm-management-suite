<?php
/** POS sidebar navigation per role. */
function pos_shell_start(string $title, string $active, array $user): void
{
    $nav = [
        'admin' => [
            ['Dashboard', 'pos/admin_dashboard.php', 'home'],
            ['POS Terminal', 'pos/staff_dashboard.php', 'cart'],
            ['Products', 'pos/admin_products.php', 'box'],
            ['Manage Staff', 'pos/admin_staff.php', 'users'],
            ['Activity Logs', 'pos/admin_logs.php', 'list'],
            ['Reports', 'pos/manage_transactions.php', 'receipt'],
            ['Settings', 'pos/settings.php', 'cog'],
        ],
        'staff' => [
            ['POS Terminal', 'pos/staff_dashboard.php', 'cart'],
            ['My Sales', 'pos/manage_transactions.php', 'receipt'],
        ],
    ];
    app_shell_start([
        'theme'  => 'pos',
        'title'  => $title,
        'user'   => $user,
        'nav'    => $nav[$user['role']] ?? [],
        'active' => $active,
        'logout' => 'pos/logout.php',
    ]);
}
