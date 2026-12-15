/** @type {import('tailwindcss').Config} */
const plugin = require('tailwindcss/plugin');
const palette = require('tailwindcss/colors');

/*
 * Light / dark mode without touching every page:
 * the grey scale (`slate-*`, mapped to the neutral zinc palette) and the status
 * colours are CSS variables. Dark mode swaps the variable values, so classes
 * like bg-slate-50 or text-slate-900 flip automatically.
 * <html data-mode="light|dark|system"> is set from the admin theme settings.
 */
const SHADES = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];
const FAMILIES = { slate: 'zinc', emerald: 'emerald', rose: 'rose', sky: 'sky', amber: 'amber', violet: 'violet' };

// Which light shade each class shows in dark mode.
const DARK_NEUTRAL = { 50: 950, 100: 800, 200: 800, 300: 700, 400: 500, 500: 400, 600: 300, 700: 200, 800: 100, 900: 50, 950: 50 };
const DARK_STATUS = { 50: 950, 100: 900, 200: 800, 300: 700, 400: 400, 500: 500, 600: 500, 700: 300, 800: 200, 900: 100, 950: 50 };

const rgb = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16)).join(' ');

function vars(dark) {
  const out = {};
  for (const [name, source] of Object.entries(FAMILIES)) {
    const map = name === 'slate' ? DARK_NEUTRAL : DARK_STATUS;
    for (const s of SHADES) out[`--c-${name}-${s}`] = rgb(palette[source][dark ? map[s] : s]);
  }
  out['--c-surface'] = dark ? rgb(palette.zinc[900]) : '255 255 255';
  out['color-scheme'] = dark ? 'dark' : 'light';
  return out;
}

const colors = {
  surface: 'rgb(var(--c-surface) / <alpha-value>)',
  accent: {
    DEFAULT: 'rgb(var(--accent) / <alpha-value>)',
    dark: 'rgb(var(--accent-dark) / <alpha-value>)',
  },
};
for (const name of Object.keys(FAMILIES)) {
  colors[name] = Object.fromEntries(SHADES.map((s) => [s, `rgb(var(--c-${name}-${s}) / <alpha-value>)`]));
}

module.exports = {
  content: ['./*.php', './includes/**/*.php', './hotel/**/*.php', './pos/**/*.php'],
  theme: {
    extend: {
      fontFamily: {
        sans: ['Inter', '"Segoe UI"', 'system-ui', '-apple-system', 'Roboto', 'Helvetica', 'Arial', 'sans-serif'],
      },
      colors,
    },
  },
  plugins: [
    plugin(({ addBase }) => {
      addBase({
        ':root': vars(false),
        '[data-mode="dark"]': vars(true),
        '@media (prefers-color-scheme: dark)': { '[data-mode="system"]': vars(true) },
        // Receipts always print on white paper.
        '@media print': { ':root, [data-mode]': vars(false) },
      });
    }),
  ],
};
