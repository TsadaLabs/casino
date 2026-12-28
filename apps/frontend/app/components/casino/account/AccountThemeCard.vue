<script setup lang="ts">
import { IconDeviceDesktop, IconMoon, IconSun } from '@tabler/icons-vue'
import { useAppearance } from '~/composables/useAppearance'

const { canSwitch, preference } = useAppearance()
const options = [
  { value: 'auto', title: 'Auto', icon: IconDeviceDesktop },
  { value: 'light', title: 'Light', icon: IconSun },
  { value: 'dark', title: 'Dark', icon: IconMoon },
] as const
</script>

<template>
  <section v-if="canSwitch" class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-800 bg-slate-950/60 p-4">
    <div>
      <h2 id="theme-heading" class="text-lg font-semibold text-white">Theme</h2>
      <p class="mt-1 text-sm text-slate-400">Auto follows your device. Your choice is saved in this browser.</p>
    </div>
    <div role="radiogroup" aria-labelledby="theme-heading" class="grid w-full grid-cols-3 gap-1 rounded-xl bg-slate-900 p-1 sm:w-auto">
      <label v-for="option in options" :key="option.value" class="cursor-pointer">
        <input v-model="preference" type="radio" name="theme" :value="option.value" class="peer sr-only">
        <span class="flex min-h-11 items-center justify-center gap-1 rounded-lg px-1 text-sm font-semibold text-slate-300 hover:bg-slate-800 peer-checked:bg-emerald-500 peer-checked:text-slate-950 peer-focus-visible:outline peer-focus-visible:outline-offset-2 peer-focus-visible:outline-emerald-400 sm:gap-2 sm:px-4">
          <component :is="option.icon" :size="17" aria-hidden="true" />
          {{ option.title }}
        </span>
      </label>
    </div>
  </section>
</template>
