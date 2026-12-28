import { computed, ref, shallowRef } from 'vue'

type Mode = 'dark' | 'light' | 'auto'
const roles = ['background', 'surface', 'raised', 'border', 'text', 'muted', 'accent', 'on_accent', 'link'] as const
type Palette = Record<typeof roles[number], string>
export type Appearance = {
  mode: Mode
  allow_switch: boolean
  dark?: Palette
  light: Palette
}

const settings = shallowRef<Appearance>()
const canSwitch = computed(() => settings.value?.allow_switch === true)
const choice = ref<Mode>()
let storageKey: string | undefined
let system: MediaQueryList | undefined

const preference = computed<Mode>({
  get: () => (canSwitch.value && choice.value) || settings.value?.mode || 'auto',
  set(value) {
    if (!canSwitch.value || !storageKey) return
    choice.value = value
    try { localStorage.setItem(storageKey, value) } catch { /* Keep this tab's choice. */ }
    apply()
  },
})

export function selectThemeProfile(id?: number) {
  storageKey = id == null ? undefined : 'casino.theme.' + id
  choice.value = undefined
  if (storageKey) {
    try {
      const stored = localStorage.getItem(storageKey)
      if (stored === 'light' || stored === 'dark' || stored === 'auto') choice.value = stored
    } catch { /* Storage is optional in private windows. */ }
  }
  apply()
}

function channels(hex: string) {
  return [1, 3, 5].map(i => parseInt(hex.slice(i, i + 2), 16)).join(' ')
}

function apply() {
  const config = settings.value
  const mode = preference.value === 'auto' ? (system?.matches ? 'dark' : 'light') : preference.value
  const palette = config?.[mode]
  const root = document.documentElement
  root.dataset.theme = mode
  root.style.colorScheme = mode
  for (const role of roles) {
    const color = palette?.[role]
    const key = '--casino-' + role
    if (color && /^#[a-f0-9]{6}$/i.test(color)) root.style.setProperty(key, channels(color))
    else root.style.removeProperty(key)
  }
  // Hover the solid action toward the opposite end of the luminance scale.
  if (palette && /^#[a-f0-9]{6}$/i.test(palette.accent)) {
    const target = mode === 'dark' ? 255 : 0
    const hover = channels(palette.accent).split(' ').map(c => Math.round(+c * .9 + target * .1))
    root.style.setProperty('--casino-hover', hover.join(' '))
  } else root.style.removeProperty('--casino-hover')
}

export function configureAppearance(config?: Appearance) {
  if (!system) {
    system = window.matchMedia('(prefers-color-scheme: dark)')
    system.addEventListener('change', apply)
  }
  settings.value = config
  apply()
}

export function useAppearance() {
  return { canSwitch, preference }
}
