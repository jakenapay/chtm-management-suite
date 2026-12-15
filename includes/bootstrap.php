<?php
/**
 * Shared bootstrap for the portal, the hotel system and the POS system.
 * Every page includes this file first.
 */

declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

$GLOBALS['APP_CONFIG'] = require APP_ROOT . '/config.php';
date_default_timezone_set('Asia/Manila');

if (session_status() === PHP_SESSION_NONE) {
    session_name('CHTMSUITE');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/theme.php';

/* ------------------------------------------------------------------ config */

function cfg(string $key)
{
    return $GLOBALS['APP_CONFIG'][$key] ?? null;
}

/* ---------------------------------------------------------------- database */

/**
 * PDO connection for one of the systems: 'portal', 'hotel' or 'pos'.
 */
function db(string $system): PDO
{
    $pdo = db_try($system);
    if (!$pdo) {
        render_setup_error(cfg('db_names')[$system]);
        exit;
    }
    return $pdo;
}

/** Like db(), but returns null instead of showing the setup page. */
function db_try(string $system): ?PDO
{
    static $connections = [];
    if (array_key_exists($system, $connections)) {
        return $connections[$system];
    }

    $names = cfg('db_names');
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', cfg('db_host'), cfg('db_port'), $names[$system]);
    try {
        $pdo = new PDO($dsn, cfg('db_user'), cfg('db_pass'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '+08:00'");
    } catch (PDOException $e) {
        error_log('[suite] DB connection failed: ' . $e->getMessage());
        $pdo = null;
    }
    return $connections[$system] = $pdo;
}

function render_setup_error(string $dbName): void
{
    http_response_code(500);
    page_head('Setup required');
    ?>
    <div class="min-h-screen flex items-center justify-center p-6 bg-slate-100">
      <div class="card max-w-lg w-full p-8 text-center">
        <div class="mx-auto mb-4 grid h-12 w-12 place-items-center rounded-full bg-amber-100 text-amber-600"><?= icon('lock', 'h-6 w-6') ?></div>
        <h1 class="text-xl font-semibold text-slate-900">Database not ready</h1>
        <p class="mt-2 text-sm text-slate-600">Could not connect to <code class="rounded bg-slate-100 px-1"><?= e($dbName) ?></code>.
          Make sure MySQL is running in Laragon / XAMPP, then run the installer.</p>
        <a href="<?= e(url('install.php')) ?>" class="btn btn-primary mt-6">Open installer</a>
      </div>
    </div>
    <?php
    page_foot();
}

/* ----------------------------------------------------------------- helpers */

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Base URL of the app (works in any sub-folder, e.g. /russie/). */
function base_url(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $script = str_replace('\\', '/', (string) realpath($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $root = str_replace('\\', '/', APP_ROOT);
    $relative = substr($script, strlen($root)); // e.g. /hotel/admin.php
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $base = rtrim(substr($scriptName, 0, strlen($scriptName) - strlen($relative)), '/');
    return $base;
}

function url(string $path = ''): string
{
    return base_url() . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

function money($amount): string
{
    return cfg('currency') . number_format((float) $amount, 2);
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function post(string $key, $default = '')
{
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? trim($value) : $value;
}

function valid_date(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

/* -------------------------------------------------------------------- CSRF */

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** Call at the top of every POST handler. */
function verify_csrf(): void
{
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        flash('error', 'Your session expired. Please try again.');
        header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? url('index.php')));
        exit;
    }
}

/* ------------------------------------------------------------------- flash */

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $messages = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $messages;
}

/* -------------------------------------------------------------------- auth */

/**
 * Sessions are namespaced: $_SESSION['portal'], $_SESSION['hotel'], $_SESSION['pos'].
 * Each system needs the master (portal) login first, then its own login.
 */
function current_user(string $system): ?array
{
    return $_SESSION[$system] ?? null;
}

function login_user(string $system, array $user): void
{
    session_regenerate_id(true);
    $_SESSION[$system] = $user;
}

function logout_user(string $system): void
{
    unset($_SESSION[$system]);
}

function require_portal(): array
{
    $user = current_user('portal');
    if (!$user) {
        flash('error', 'Please sign in to the portal first.');
        redirect('index.php');
    }
    return $user;
}

/**
 * Guard for a page inside a system. Sends the user to that system's login
 * (or the portal login) when not allowed.
 */
function require_role(string $system, array $roles): array
{
    require_portal();
    $user = current_user($system);
    if (!$user) {
        redirect($system . '/index.php');
    }
    if (!in_array($user['role'], $roles, true)) {
        flash('error', 'You do not have access to that page.');
        redirect($system . '/' . home_for($system, $user['role']));
    }
    return $user;
}

/** Landing page for a role inside a system. */
function home_for(string $system, string $role): string
{
    $map = [
        'hotel' => ['Admin' => 'admin.php', 'Staff' => 'staff.php', 'Customer' => 'customer.php'],
        'pos'   => ['admin' => 'admin_dashboard.php', 'staff' => 'staff_dashboard.php'],
    ];
    return $map[$system][$role] ?? 'index.php';
}

/* ---------------------------------------------------------- POS log helper */

function pos_log(int $userId, string $action, string $details): void
{
    $stmt = db('pos')->prepare('INSERT INTO activity_logs (user_id, action, details) VALUES (?, ?, ?)');
    $stmt->execute([$userId, $action, $details]);
}

/* ----------------------------------------------------------- hotel helper */

/** Double-booking check from the original project, now parameterised. */
/** Reservations that occupy a room: active stays plus unexpired booking locks. */
const HOTEL_BLOCKING_SQL = "(status IN ('Confirmed', 'Checked-in') OR (status = 'Pending' AND hold_expires_at > NOW()))";

/** Drops booking locks whose time ran out (guest left before paying). */
function hotel_release_expired_holds(): void
{
    db('hotel')->exec("DELETE FROM reservations WHERE status = 'Pending' AND hold_expires_at <= NOW()");
}

function hotel_room_available(int $roomId, string $in, string $out, ?int $ignoreReservationId = null): bool
{
    $sql = "SELECT COUNT(*) FROM reservations
            WHERE room_id = ? AND " . HOTEL_BLOCKING_SQL . "
              AND NOT (check_out <= ? OR check_in >= ?)";
    $params = [$roomId, $in, $out];
    if ($ignoreReservationId !== null) {
        $sql .= ' AND id <> ?';
        $params[] = $ignoreReservationId;
    }
    $stmt = db('hotel')->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn() === 0;
}
