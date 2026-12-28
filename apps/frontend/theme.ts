import colors from 'tailwindcss/colors'

// Keep opacity modifiers (including rings, gradients and translucent surfaces)
// and the original Tailwind colors when no custom palette has been saved.
function color(role: string, fallback: string) {
  const rgb = [1, 3, 5].map(i => parseInt(fallback.slice(i, i + 2), 16)).join(' ')
  return 'rgb(var(--casino-' + role + ', ' + rgb + ') / <alpha-value>)'
}
const { slate, emerald } = colors
const text = color('text', slate[100])
const border = color('border', slate[700])
const muted = color('muted', slate[400])

export const playerTheme = {
  colors: {
    slate: {
      950: color('background', slate[950]),
      900: color('surface', slate[900]),
      800: color('raised', slate[800]),
      700: border,
      600: color('muted', slate[600]),
      500: color('muted', slate[500]),
      400: muted,
      300: color('text', slate[300]),
      200: color('text', slate[200]),
      100: text,
    },
    emerald: {
      950: color('surface', emerald[950]),
      500: color('accent', emerald[500]),
      400: color('accent', emerald[400]),
      300: color('hover', emerald[300]),
      200: color('link', emerald[200]),
    },
    rose: { 950: color('error-surface', colors.rose[950]) },
    red: { 950: color('error-surface', colors.red[950]) },
  },
  backgroundColor: {
    'action-hover': color('hover', emerald[400]),
  },
  borderColor: { slate: { 800: color('border', slate[800]) } },
  divideColor: { slate: { 800: color('border', slate[800]) } },
  placeholderColor: { slate: { 600: muted, 700: muted } },
  textColor: {
    white: color('text', '#ffffff'),
    slate: { 950: color('on_accent', slate[950]) },
    emerald: {
      500: color('link', emerald[500]),
      400: color('link', emerald[400]),
      300: color('link', emerald[300]),
    },
    rose: {
      200: color('error', colors.rose[200]),
      300: color('error', colors.rose[300]),
      400: color('error', colors.rose[400]),
    },
    red: { 200: color('error', colors.red[200]), 300: color('error', colors.red[300]) },
    amber: {
      100: color('warning', colors.amber[100]),
      200: color('warning', colors.amber[200]),
      300: color('warning', colors.amber[300]),
      400: color('warning', colors.amber[400]),
    },
  },
}
