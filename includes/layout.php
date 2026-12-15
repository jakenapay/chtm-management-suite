<?php
/**
 * Page chrome shared by every system.
 *
 * Colours come from the system's theme (includes/theme.php): the accent is a
 * CSS variable and <html data-mode> picks light or dark, so one compiled
 * Tailwind file serves every system and every theme.
 */

const SYSTEM_LABELS = [
    'portal' => 'Portal',
    'hotel'  => 'Hotel Reservation',
    'pos'    => 'Point of Sale',
];

function page_head(string $title, string $system = 'portal', string $bodyClass = 'bg-slate-50'): void
{
    $theme = theme_get($system);
    ?><!DOCTYPE html>
<html lang="en" class="h-full" data-mode="<?= e($theme['mode']) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($title) ?> · <?= e(cfg('app_name')) ?></title>
  <link rel="icon" href="<?= e(url('assets/img/logo.svg')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>?v=<?= @filemtime(APP_ROOT . '/assets/css/app.css') ?>">
  <style><?= theme_css($theme) ?></style>
</head>
<body class="h-full font-sans text-sm text-slate-700 antialiased <?= e($bodyClass) ?>">
<?php
}

function page_foot(): void
{
    ?>
<script>
  // Confirm dialogs for destructive buttons: <button data-confirm="Sure?">
  document.addEventListener('click', function (ev) {
    var el = ev.target.closest('[data-confirm]');
    if (el && !confirm(el.getAttribute('data-confirm'))) { ev.preventDefault(); }
  });
  // Mobile sidebar toggle
  document.querySelectorAll('[data-toggle-sidebar]').forEach(function (b) {
    b.addEventListener('click', function () {
      document.getElementById('sidebar').classList.toggle('-translate-x-full');
      document.getElementById('sidebar-backdrop').classList.toggle('hidden');
    });
  });
  // Auto-hide flash messages
  setTimeout(function () { document.querySelectorAll('[data-flash]').forEach(function (f) { f.remove(); }); }, 6000);
</script>
</body>
</html>
<?php
}

function render_flashes(): void
{
    $styles = [
        'success' => ['text-emerald-600', 'check'],
        'error'   => ['text-rose-600', 'x'],
        'info'    => ['text-sky-600', 'bell'],
    ];
    foreach (take_flashes() as $f) {
        [$cls, $ico] = $styles[$f['type']] ?? $styles['info'];
        echo '<div data-flash class="mb-4 flex items-start gap-3 rounded-lg border border-slate-200 bg-surface px-4 py-3 text-slate-700">'
            . '<span class="' . $cls . '">' . icon($ico, 'h-5 w-5 shrink-0') . '</span><span>' . e($f['message']) . '</span></div>';
    }
}

/** Small square brand mark in the accent colour. */
function brand_mark(string $class = 'h-8 w-8'): string
{
    return '<span class="grid ' . $class . ' shrink-0 place-items-center rounded-md bg-accent text-white">'
        . '<svg viewBox="0 0 24 24" class="h-1/2 w-1/2" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 18V8l8-4 8 4v10"/><path d="M9 18v-5h6v5"/></svg></span>';
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim(preg_replace('/[^A-Za-z ]/', '', $name))) ?: [];
    $letters = '';
    foreach (array_slice(array_filter($parts), 0, 2) as $p) {
        $letters .= $p[0];
    }
    return strtoupper($letters ?: 'U');
}

/**
 * Sidebar application layout.
 *
 * @param array $opts theme, title, user (name, role), nav (list of [label, href, icon]),
 *                    active (href), logout (href)
 */
function app_shell_start(array $opts): void
{
    $system = $opts['theme'];
    page_head($opts['title'], $system);
    $user = $opts['user'];
    ?>
<div class="min-h-full">
  <div id="sidebar-backdrop" data-toggle-sidebar class="fixed inset-0 z-30 hidden bg-black/30 lg:hidden"></div>
  <aside id="sidebar" class="fixed inset-y-0 left-0 z-40 flex w-60 -translate-x-full flex-col border-r border-slate-200 bg-surface transition-transform lg:translate-x-0 print:hidden">
    <div class="flex h-14 items-center gap-2.5 px-4">
      <?= brand_mark('h-7 w-7') ?>
      <div class="min-w-0 leading-tight">
        <div class="truncate text-sm font-semibold text-slate-900">CHTM Suite</div>
        <div class="truncate text-xs text-slate-500"><?= e(SYSTEM_LABELS[$system] ?? '') ?></div>
      </div>
    </div>
    <nav class="flex-1 space-y-0.5 overflow-y-auto px-3 py-3">
      <?php foreach ($opts['nav'] as [$label, $href, $ico]):
          $active = $href === $opts['active']; ?>
        <a href="<?= e(url($href)) ?>" class="nav-link <?= $active ? 'nav-link-active' : '' ?>">
          <?= icon($ico, 'h-[18px] w-[18px] ' . ($active ? 'text-accent' : 'text-slate-400')) ?> <?= e($label) ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="border-t border-slate-200 p-3">
      <a href="<?= e(url('portal.php')) ?>" class="nav-link"><?= icon('grid', 'h-[18px] w-[18px] text-slate-400') ?> Switch system</a>
      <div class="mt-2 flex items-center gap-2.5 rounded-md px-2.5 py-2">
        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-slate-100 text-xs font-semibold text-slate-600"><?= e(initials($user['name'])) ?></span>
        <div class="min-w-0 flex-1 leading-tight">
          <div class="truncate text-sm font-medium text-slate-900"><?= e($user['name']) ?></div>
          <div class="truncate text-xs capitalize text-slate-500"><?= e($user['role']) ?></div>
        </div>
        <a href="<?= e(url($opts['logout'])) ?>" title="Sign out" class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"><?= icon('logout', 'h-[18px] w-[18px]') ?></a>
      </div>
    </div>
  </aside>

  <div class="lg:pl-60 print:pl-0">
    <header class="sticky top-0 z-20 flex h-14 items-center gap-3 border-b border-slate-200 bg-surface/90 px-4 backdrop-blur sm:px-6 lg:px-8 print:hidden">
      <button type="button" data-toggle-sidebar class="-ml-1.5 rounded-md p-1.5 text-slate-500 hover:bg-slate-100 lg:hidden" aria-label="Open menu"><?= icon('menu') ?></button>
      <h1 class="truncate text-[15px] font-semibold text-slate-900"><?= e($opts['title']) ?></h1>
    </header>
    <main class="mx-auto max-w-7xl p-4 sm:p-6 lg:p-8">
      <?php render_flashes(); ?>
<?php
}

function app_shell_end(): void
{
    ?>
    </main>
  </div>
</div>
<?php
    page_foot();
}

/**
 * Top-bar layout for the portal pages (system chooser, portal users, settings).
 */
function portal_shell_start(string $title, array $user, string $active): void
{
    page_head($title, 'portal');
    $links = [['Systems', 'portal.php']];
    if ($user['role'] === 'admin') {
        $links[] = ['Users', 'portal_users.php'];
        $links[] = ['Settings', 'settings.php'];
    }
    ?>
<div class="min-h-full">
  <header class="border-b border-slate-200 bg-surface">
    <div class="mx-auto flex h-14 max-w-5xl items-center gap-6 px-4 sm:px-6">
      <a href="<?= e(url('portal.php')) ?>" class="flex items-center gap-2.5">
        <?= brand_mark('h-7 w-7') ?><span class="hidden font-semibold text-slate-900 sm:inline">CHTM Suite</span>
      </a>
      <nav class="flex h-full items-center gap-1">
        <?php foreach ($links as [$label, $href]): ?>
          <a href="<?= e(url($href)) ?>" class="rounded-md px-2.5 py-1.5 font-medium <?= $href === $active ? 'bg-slate-100 text-slate-900' : 'text-slate-500 hover:text-slate-900' ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
      </nav>
      <div class="ml-auto flex items-center gap-3">
        <span class="hidden text-slate-500 sm:inline"><?= e($user['name']) ?></span>
        <a href="<?= e(url('logout.php')) ?>" class="btn btn-secondary btn-sm"><?= icon('logout', 'h-4 w-4') ?><span class="hidden sm:inline">Sign out</span></a>
      </div>
    </div>
  </header>
  <main class="mx-auto max-w-5xl px-4 py-10 sm:px-6">
    <?php render_flashes(); ?>
<?php
}

function portal_shell_end(): void
{
    ?>
  </main>
</div>
<?php
    page_foot();
}

/**
 * Centered login card used by the portal and both systems.
 */
function auth_page_start(string $title, string $system, string $subtitle, string $iconName = ''): void
{
    page_head($title, $system);
    ?>
<div class="flex min-h-full flex-col items-center justify-center px-4 py-12">
  <div class="w-full max-w-sm">
    <div class="mb-8">
      <?= brand_mark('h-9 w-9') ?>
      <h1 class="mt-6 text-xl font-semibold tracking-tight text-slate-900"><?= e($title) ?></h1>
      <p class="mt-1 text-slate-500"><?= e($subtitle) ?></p>
    </div>
    <div class="card p-6">
      <?php render_flashes(); ?>
<?php
}

function auth_page_end(string $footerHtml = ''): void
{
    ?>
    </div>
    <?php if ($footerHtml): ?><div class="mt-6 text-slate-500"><?= $footerHtml ?></div><?php endif; ?>
  </div>
</div>
<?php
    page_foot();
}

/** Small stat tile for dashboards. $tone is kept for callers; tiles stay neutral. */
function stat_card(string $label, string $value, string $iconName, string $tone = 'accent'): string
{
    return '<div class="card p-5">'
        . '<div class="flex items-center justify-between text-slate-500"><span>' . e($label) . '</span>' . icon($iconName, 'h-[18px] w-[18px] text-slate-400') . '</div>'
        . '<div class="mt-2 text-2xl font-semibold tracking-tight text-slate-900">' . e($value) . '</div></div>';
}

/** Small status label with a coloured dot. */
function status_badge(string $status): string
{
    $map = [
        'pending'     => 'bg-amber-500',
        'confirmed'   => 'bg-sky-500',
        'checked-in'  => 'bg-emerald-500',
        'checked-out' => 'bg-slate-400',
        'cancelled'   => 'bg-rose-500',
        'available'   => 'bg-emerald-500',
        'maintenance' => 'bg-amber-500',
        'completed'   => 'bg-emerald-500',
        'void'        => 'bg-rose-500',
        'admin'       => 'bg-violet-500',
        'staff'       => 'bg-sky-500',
        'customer'    => 'bg-slate-400',
        'user'        => 'bg-slate-400',
    ];
    $dot = $map[strtolower($status)] ?? 'bg-slate-400';
    return '<span class="badge"><span class="h-1.5 w-1.5 rounded-full ' . $dot . '"></span>' . e($status) . '</span>';
}
