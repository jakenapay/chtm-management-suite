<?php
/**
 * Per-system appearance (accent colour + light/dark mode), editable by each
 * system's admin. Stored in the portal database `settings` table.
 */

/** label, then "r g b" for: light accent, light hover, dark accent, dark hover. */
const ACCENTS = [
    'graphite' => ['Graphite', '39 39 42',   '24 24 27',   '161 161 170', '212 212 216'],
    'indigo'   => ['Indigo',   '79 70 229',  '67 56 202',  '99 102 241',  '79 70 229'],
    'blue'     => ['Blue',     '37 99 235',  '29 78 216',  '59 130 246',  '37 99 235'],
    'teal'     => ['Teal',     '13 148 136', '15 118 110', '20 184 166',  '13 148 136'],
    'emerald'  => ['Emerald',  '5 150 105',  '4 120 87',   '16 185 129',  '5 150 105'],
    'orange'   => ['Orange',   '234 88 12',  '194 65 12',  '249 115 22',  '234 88 12'],
    'rose'     => ['Rose',     '225 29 72',  '190 18 60',  '244 63 94',   '225 29 72'],
    'violet'   => ['Violet',   '124 58 237', '109 40 217', '139 92 246',  '124 58 237'],
];

const MODES = ['light' => 'Light', 'dark' => 'Dark', 'system' => 'Match device'];

const THEME_DEFAULTS = [
    'portal' => ['accent' => 'graphite', 'mode' => 'light'],
    'hotel'  => ['accent' => 'teal',     'mode' => 'light'],
    'pos'    => ['accent' => 'orange',   'mode' => 'light'],
];

/** Current theme of a system. Never fails: falls back to the defaults. */
function theme_get(string $system): array
{
    static $cache = [];
    $system = isset(THEME_DEFAULTS[$system]) ? $system : 'portal';
    if (isset($cache[$system])) {
        return $cache[$system];
    }
    $theme = THEME_DEFAULTS[$system];
    $pdo = db_try('portal');
    if ($pdo) {
        try {
            $stmt = $pdo->prepare('SELECT setting_key, setting_value FROM settings WHERE setting_key IN (?, ?)');
            $stmt->execute(["theme.$system.accent", "theme.$system.mode"]);
            foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $key => $value) {
                $field = substr($key, strrpos($key, '.') + 1);
                $theme[$field] = $value;
            }
        } catch (PDOException $e) {
            // Table not created yet (older install): keep defaults.
        }
    }
    if (!isset(ACCENTS[$theme['accent']])) {
        $theme['accent'] = THEME_DEFAULTS[$system]['accent'];
    }
    if (!isset(MODES[$theme['mode']])) {
        $theme['mode'] = 'light';
    }
    return $cache[$system] = $theme;
}

function theme_save(string $system, string $accent, string $mode): void
{
    $pdo = db('portal');
    // AI-CONTEXT(theme): created on demand so installs made before this feature keep working without a reset.
    $pdo->exec('CREATE TABLE IF NOT EXISTS settings (
        setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
        setting_value VARCHAR(255) NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $stmt = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    $stmt->execute(["theme.$system.accent", $accent]);
    $stmt->execute(["theme.$system.mode", $mode]);
}

/** CSS variables for the accent colour, in light and dark mode. */
function theme_css(array $theme): string
{
    [, $light, $lightHover, $dark, $darkHover] = ACCENTS[$theme['accent']];
    $darkVars = "--accent:$dark;--accent-dark:$darkHover";
    return ":root{--accent:$light;--accent-dark:$lightHover}"
        . "[data-mode=dark]{{$darkVars}}"
        . "@media (prefers-color-scheme:dark){[data-mode=system]{{$darkVars}}}"
        . "@media print{:root,[data-mode]{--accent:$light;--accent-dark:$lightHover}}";
}

/**
 * Handles the settings form post (call before any output).
 * $redirectTo is the page to come back to.
 */
function theme_handle_post(string $system, string $redirectTo): void
{
    if (!is_post()) {
        return;
    }
    verify_csrf();
    $accent = (string) post('accent');
    $mode = (string) post('mode');
    if (post('reset') === '1') {
        $accent = THEME_DEFAULTS[$system]['accent'];
        $mode = THEME_DEFAULTS[$system]['mode'];
    }
    if (!isset(ACCENTS[$accent]) || !isset(MODES[$mode])) {
        flash('error', 'Please choose a valid colour and appearance.');
    } else {
        theme_save($system, $accent, $mode);
        flash('success', 'Theme saved.');
    }
    redirect($redirectTo);
}

/** The theme settings form (accent swatches, appearance, live preview). */
function theme_form(string $system): void
{
    $theme = theme_get($system);
    $swatch = function (string $rgb): string {
        return 'rgb(' . str_replace(' ', ',', $rgb) . ')';
    };
    ?>
<form method="post" class="card max-w-3xl" id="theme-form">
  <?= csrf_field() ?>
  <div class="card-header">
    <div>
      <h2 class="card-title">Appearance</h2>
      <p class="mt-0.5 text-sm text-slate-500">Applies to everyone using this system, including its login page.</p>
    </div>
  </div>

  <div class="space-y-8 p-5">
    <fieldset>
      <legend class="label">Accent colour</legend>
      <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
        <?php foreach (ACCENTS as $key => [$label, $light, $lightHover, $dark, $darkHover]): ?>
          <label class="choice">
            <input type="radio" name="accent" value="<?= e($key) ?>" class="sr-only" <?= $theme['accent'] === $key ? 'checked' : '' ?>
              data-light="<?= e($light) ?>" data-light-hover="<?= e($lightHover) ?>" data-dark="<?= e($dark) ?>" data-dark-hover="<?= e($darkHover) ?>">
            <span class="h-4 w-4 shrink-0 rounded-full ring-1 ring-slate-300" style="background: <?= e($swatch($light)) ?>"></span>
            <span><?= e($label) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </fieldset>

    <fieldset>
      <legend class="label">Mode</legend>
      <div class="grid gap-2 sm:grid-cols-3">
        <?php foreach (MODES as $key => $label): ?>
          <label class="choice">
            <input type="radio" name="mode" value="<?= e($key) ?>" class="sr-only" <?= $theme['mode'] === $key ? 'checked' : '' ?>>
            <?= icon($key === 'light' ? 'sun' : ($key === 'dark' ? 'moon' : 'monitor'), 'h-4 w-4 text-slate-500') ?>
            <span><?= e($label) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </fieldset>

    <div>
      <div class="label">Preview</div>
      <div class="flex flex-wrap items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4">
        <span class="btn btn-primary">Primary</span>
        <span class="btn btn-secondary">Secondary</span>
        <?= status_badge('Confirmed') ?> <?= status_badge('Completed') ?>
        <span class="text-sm font-medium text-accent">Link text</span>
      </div>
    </div>
  </div>

  <div class="flex items-center justify-between gap-3 border-t border-slate-200 px-5 py-4">
    <button name="reset" value="1" class="btn btn-ghost" formnovalidate data-confirm="Restore the default theme?">Restore default</button>
    <button class="btn btn-primary">Save changes</button>
  </div>
</form>
<script>
  // Live preview before saving.
  (function () {
    var form = document.getElementById('theme-form');
    var root = document.documentElement;
    var style = document.createElement('style');
    document.head.appendChild(style);
    function apply() {
      var a = form.querySelector('input[name=accent]:checked');
      var m = form.querySelector('input[name=mode]:checked');
      if (m) root.setAttribute('data-mode', m.value);
      if (!a) return;
      var d = '--accent:' + a.dataset.dark + ';--accent-dark:' + a.dataset.darkHover;
      style.textContent = ':root{--accent:' + a.dataset.light + ';--accent-dark:' + a.dataset.lightHover + '}'
        + '[data-mode=dark]{' + d + '}@media (prefers-color-scheme:dark){[data-mode=system]{' + d + '}}';
    }
    form.addEventListener('change', apply);
  })();
</script>
<?php
}
