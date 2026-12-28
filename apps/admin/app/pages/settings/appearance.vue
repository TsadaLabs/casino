<script setup lang="ts">
import SettingsSectionLayout from '~/components/admin/SettingsSectionLayout.vue'

definePageMeta({ layout: 'dashboard' })

const roles = {
  background: 'Page background', surface: 'Panels', raised: 'Raised surfaces',
  border: 'Borders', text: 'Primary text', muted: 'Secondary text',
  accent: 'Primary button', on_accent: 'Button text', link: 'Links and highlights',
}
const themes = ['dark', 'light'] as const
type Theme = typeof themes[number]
type Palette = Record<keyof typeof roles, string>
type Appearance = Record<Theme, Palette> & { mode: Theme | 'auto', allow_switch: boolean }
const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const path = '/api/admin/settings/appearance'
const defaults = ref<Appearance>()
const form = ref<Appearance>()
const editing = ref<Theme>('dark')
const palette = computed(() => form.value?.[editing.value])
const busy = ref(true)
const error = ref('')
const saved = ref(false)
const valid = (value: string) => /^#[0-9a-f]{6}$/i.test(value)
const invalidTheme = computed(() => themes.find(theme =>
  form.value && !Object.values(form.value[theme]).every(valid),
))

function luminance(hex: string) {
  const [r, g, b] = [1, 3, 5].map(i => {
    const n = parseInt(hex.slice(i, i + 2), 16) / 255
    return n <= .04045 ? n / 12.92 : ((n + .055) / 1.055) ** 2.4
  })
  return .2126 * r + .7152 * g + .0722 * b
}

const warnings = computed(() => {
  const p = palette.value
  if (!p || !Object.values(p).every(valid)) return []
  const pairs = [
    ['text', 'background'], ['text', 'surface'], ['muted', 'surface'],
    ['link', 'background'], ['on_accent', 'accent'],
  ] as const
  return pairs.flatMap(([fg, bg]) => {
    const a = luminance(p[fg])
    const b = luminance(p[bg])
    const ratio = (Math.max(a, b) + .05) / (Math.min(a, b) + .05)
    return ratio < 4.5 ? [roles[fg] + ' on ' + roles[bg].toLowerCase() + ' (' + ratio.toFixed(2) + ':1)'] : []
  })
})

async function load() {
  busy.value = true
  error.value = ''
  try {
    const { data } = await $fetch<{ data: { defaults: Appearance, current: Appearance | null } }>(path, {
      baseURL: config.public.apiBaseUrl, headers: authHeader.value,
    })
    defaults.value = data.defaults
    form.value = data.current ?? structuredClone(data.defaults)
    editing.value = form.value.mode === 'light' ? 'light' : 'dark'
  } catch {
    error.value = 'Could not load player themes.'
  } finally {
    busy.value = false
  }
}

function resetPalette() {
  if (form.value && defaults.value) form.value[editing.value] = { ...defaults.value[editing.value] }
  saved.value = false
}

async function save() {
  if (!form.value || invalidTheme.value || busy.value) return
  busy.value = true
  error.value = ''
  saved.value = false
  try {
    const { data } = await $fetch<{ data: Appearance }>(path, {
      baseURL: config.public.apiBaseUrl, headers: authHeader.value, method: 'PUT', body: form.value,
    })
    form.value = data
    saved.value = true
  } catch (cause: any) {
    error.value = cause?.data?.message ?? 'Could not save player themes.'
  } finally {
    busy.value = false
  }
}

onMounted(load)
</script>

<template>
  <SettingsSectionLayout>
    <form class="rounded-xl border border-zinc-800 bg-zinc-900 text-sm text-zinc-200" @submit.prevent="save" @input="saved = false">
      <header class="border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Player themes</h2>
        <p class="mt-1 text-zinc-400">Auto follows the device setting. Players can choose a theme in their profile when switching is enabled.</p>
      </header>
      <fieldset v-if="form && palette" class="min-w-0 space-y-6 p-6" :disabled="busy">
        <div class="flex flex-wrap items-end gap-5">
          <label class="grid gap-2">Default theme
            <select v-model="form.mode" class="rounded-lg border border-zinc-700 bg-zinc-950 px-3 py-2">
              <option value="auto">Auto</option>
              <option value="dark">Dark</option>
              <option value="light">Light</option>
            </select>
          </label>
          <label class="flex min-h-10 items-center gap-2">
            <input v-model="form.allow_switch" type="checkbox" class="size-4 accent-amber-400">
            Let players switch themes
          </label>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-800 pt-5">
          <div role="group" aria-label="Edit palette" class="flex gap-1 rounded-lg bg-zinc-950 p-1">
            <button v-for="theme in themes" :key="theme" type="button" class="rounded-md px-5 py-2 font-semibold capitalize hover:text-white aria-pressed:bg-zinc-700"
              :aria-pressed="editing === theme" @click="editing = theme">{{ theme }}</button>
          </div>
          <button type="button" class="text-zinc-300 underline underline-offset-4 hover:text-white" @click="resetPalette">Reset {{ editing }} palette</button>
        </div>
        <div class="grid items-start gap-6 xl:grid-cols-2">
          <div class="grid gap-4 sm:grid-cols-2">
            <div v-for="(label, key) in roles" :key="key">
              <label :for="'hex-' + key" class="mb-1.5 block">{{ label }}</label>
              <div class="flex items-center gap-3 rounded-lg border border-zinc-700 bg-zinc-950 px-2.5 py-2 focus-within:border-amber-400">
                <input type="color" class="size-7 shrink-0 cursor-pointer bg-transparent" :aria-label="'Pick ' + label.toLowerCase()"
                  :value="valid(palette[key]) ? palette[key] : '#000000'" @input="palette[key] = ($event.target as HTMLInputElement).value">
                <input :id="'hex-' + key" v-model="palette[key]" maxlength="7" spellcheck="false" autocomplete="off"
                  class="min-w-0 flex-1 bg-transparent font-mono uppercase outline-none aria-invalid:text-rose-300" :aria-invalid="!valid(palette[key])">
              </div>
            </div>
          </div>
          <div class="space-y-3">
            <h3 class="font-semibold text-zinc-300">Live preview</h3>
            <div class="overflow-hidden rounded-xl border" :style="{ backgroundColor: palette.background, color: palette.text, borderColor: palette.border }">
              <div class="flex items-center justify-between gap-2 border-b p-4" :style="{ borderColor: palette.border }">
                <strong class="text-lg" :style="{ color: palette.link }">Casino</strong>
                <span class="rounded-lg px-4 py-2 font-semibold" :style="{ backgroundColor: palette.accent, color: palette.on_accent }">Register</span>
              </div>
              <div class="space-y-4 p-4">
                <div class="flex items-center gap-2 rounded-lg border px-3 py-2.5" :style="{ backgroundColor: palette.surface, borderColor: palette.border, color: palette.muted }">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                  Search games
                </div>
                <div class="flex justify-between font-semibold">Popular games <span :style="{ color: palette.link }">See all</span></div>
                <div class="grid grid-cols-3 gap-3">
                  <div v-for="(symbol, index) in ['♠', '♦', '♣']" :key="symbol" class="grid aspect-square place-items-center rounded-lg border text-4xl"
                    :style="{ borderColor: palette.border, backgroundColor: palette.raised, color: index === 1 ? palette.link : palette.text }">{{ symbol }}</div>
                </div>
              </div>
            </div>
            <div v-if="warnings.length" class="rounded-lg bg-amber-400/10 p-3 text-amber-200" role="status">
              <p>Low contrast. Aim for at least 4.5:1 for normal text.</p>
              <ul class="mt-1 list-inside list-disc"><li v-for="warning in warnings" :key="warning">{{ warning }}</li></ul>
            </div>
          </div>
        </div>
      </fieldset>
      <footer class="flex flex-wrap items-center gap-4 border-t border-zinc-800 p-6">
        <button type="submit" class="rounded-lg bg-amber-400 px-4 py-2 font-semibold text-zinc-950 disabled:opacity-50" :disabled="busy || !form || !!invalidTheme">
          {{ busy ? 'Please wait…' : 'Save themes' }}
        </button>
        <span v-if="invalidTheme" class="text-rose-300" role="alert">Use #RRGGBB for every color in the {{ invalidTheme }} palette.</span>
        <span v-else-if="saved" class="text-emerald-400" role="status">Player themes saved.</span>
        <span v-if="error" class="text-rose-300" role="alert">{{ error }}</span>
        <button v-if="error && !form" type="button" class="underline" @click="load">Retry</button>
      </footer>
    </form>
  </SettingsSectionLayout>
</template>
