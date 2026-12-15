<script setup lang="ts">
import UiButton from '~/components/ui/UiButton.vue'
import UiBadge from '~/components/ui/UiBadge.vue'
import { useDemoMode } from '~/composables/useDemoMode'

defineProps<{
  userName?: string
  userEmail?: string
}>()

defineEmits<{
  logout: []
}>()

const { isDemoModeEnabled } = useDemoMode()
const { report, request, error } = useCasinoUpdates()
let timer: ReturnType<typeof setInterval>

onMounted(() => {
  if (isDemoModeEnabled.value) return
  void request()
  timer = setInterval(() => { void request() }, 300000)
})

onBeforeUnmount(() => {
  clearInterval(timer)
  report.value = null
  error.value = ''
})
</script>

<template>
  <header class="border-b border-zinc-800 bg-zinc-900">
    <div class="flex h-16 items-center justify-between px-4 sm:px-6 lg:px-8">
      <div class="flex items-center gap-3">
        <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-gradient-to-br from-amber-500 to-orange-600">
          <span class="text-base font-bold text-white">T</span>
        </div>
        <div>
          <p class="text-xs uppercase tracking-wide text-zinc-400">TSADA</p>
          <div class="flex items-center gap-2">
            <h1 class="text-base font-semibold text-white">Admin Panel</h1>
            <UiBadge v-if="isDemoModeEnabled" tone="success">Demo Mode</UiBadge>
          </div>
        </div>
      </div>

      <div class="flex items-center gap-3">
        <NuxtLink
          v-if="report?.available && report.release"
          to="/settings/updates"
          class="rounded-md border border-amber-500/30 bg-amber-500/10 px-2 py-1 text-xs font-medium text-amber-300 hover:bg-amber-500/20"
        >
          <span class="hidden sm:inline">{{ report.scheduled_at ? 'Scheduled' : 'Update' }}</span>
          {{ report.release.version }}
        </NuxtLink>
        <div class="hidden text-right sm:block">
          <p class="text-sm font-medium leading-none text-white">{{ userName || 'Admin' }}</p>
          <p v-if="userEmail && userEmail !== userName" class="mt-1 text-xs text-zinc-400">{{ userEmail }}</p>
        </div>

        <UiButton variant="ghost" class-name="border border-zinc-700" @click="$emit('logout')">
          Logout
        </UiButton>
      </div>
    </div>
  </header>
</template>
