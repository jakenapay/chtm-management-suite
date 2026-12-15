<?php
/** Hotel sidebar navigation per role. */
function hotel_shell_start(string $title, string $active, array $user): void
{
    $nav = [
        'Admin' => [
            ['Dashboard', 'hotel/admin.php', 'chart'],
            ['Rooms', 'hotel/rooms.php', 'key'],
            ['Reservations', 'hotel/staff.php', 'calendar'],
            ['New booking', 'hotel/book.php', 'plus'],
            ['Users', 'hotel/users.php', 'users'],
            ['Settings', 'hotel/settings.php', 'cog'],
        ],
        'Staff' => [
            ['Reservations', 'hotel/staff.php', 'calendar'],
            ['New booking', 'hotel/book.php', 'plus'],
        ],
        'Customer' => [
            ['My bookings', 'hotel/customer.php', 'calendar'],
            ['Book a room', 'hotel/book.php', 'plus'],
        ],
    ];
    app_shell_start([
        'theme'  => 'hotel',
        'title'  => $title,
        'user'   => $user,
        'nav'    => $nav[$user['role']] ?? [],
        'active' => $active,
        'logout' => 'hotel/logout.php',
    ]);
}
