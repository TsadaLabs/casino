<script setup lang="ts">
import SettingsSectionLayout from '~/components/admin/SettingsSectionLayout.vue'
import UiButton from '~/components/ui/UiButton.vue'

definePageMeta({ layout: 'dashboard' })

const { report, error, busy, deploying, request } = useCasinoUpdates()
const { user } = useAdminAuth()
const password = ref('')
const scheduled = ref(false)
const date = ref('')
const loading = ref(true)
const phase = computed(() => report.value?.phase)
const channel = computed(() => report.value?.channel === 'preview' ? 'Preview' : 'Stable')
const canCheck = computed(() => ['idle', 'checked', 'current', 'ready', 'completed'].includes(phase.value ?? ''))
const release = computed(() => report.value?.release)
const formatted = (seconds: number) => new Date(seconds * 1000).toLocaleString()
const status: Record<string, string> = {
  checking: 'Checking GitHub Releases…',
  preparing: 'Verifying the release, downloading images and checking both databases…',
  completed: 'Update complete. All services passed their checks.',
  disabled: 'Dashboard updates are disabled on this installation.',
  offline: 'The host updater is offline.',
  recovery: 'Installation paused. The server requires manual recovery.',
}
let poll: ReturnType<typeof setInterval>

onMounted(async () => {
  poll = setInterval(() => {
    if (busy.value || phase.value === 'scheduled' || phase.value === 'ready') void request()
  }, 4000)
  await request()
  loading.value = false
})
onBeforeUnmount(() => clearInterval(poll))
watch(phase, () => { password.value = '' })

async function changeChannel(event: Event) {
  const select = event.target as HTMLSelectElement
  const next = select.value
  select.value = report.value?.channel ?? 'stable'
  if (next === select.value || !report.value?.can_change_channel || !canCheck.value || busy.value) return
  await request('set_channel', { channel: next })
}

async function confirmUpdate() {
  const cancel = phase.value === 'scheduled'
  const at = scheduled.value && !cancel ? Math.floor(new Date(date.value).getTime() / 1000) : null
  if (at !== null && (!Number.isFinite(at) || at <= Date.now() / 1000 || at > Date.now() / 1000 + 604800)) {
    error.value = 'Choose a local time within the next seven days.'
    return
  }
  const credentials = { password: password.value }
  password.value = ''
  cancel
    ? await request('cancel', credentials)
    : await request('install', { ...credentials, plan: report.value?.plan, at })
}
</script>

<template>
  <SettingsSectionLayout>
    <section class="space-y-5 rounded-xl border border-zinc-800 bg-zinc-900 p-5 sm:p-6">
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h2 class="text-lg font-semibold">Software updates</h2>
          <p class="mt-1 text-sm text-zinc-400">
            Installed version {{ report?.current || 'unknown' }} · {{ channel }} update channel
          </p>
          <p v-if="user && report && report.phase !== 'disabled'" class="mt-1 text-xs text-zinc-400">
            Admin #{{ user.id }} · {{ report.owner ? 'Update owner' : 'View only' }}
          </p>
        </div>
        <UiButton
          v-if="report?.owner && !['disabled', 'offline', 'scheduled', 'recovery'].includes(report.phase)"
          variant="ghost" class-name="border border-zinc-700" :disabled="busy || !canCheck" @click="request('check')"
        >
          Check for updates
        </UiButton>
      </div>
      <div v-if="report?.can_change_channel" class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-zinc-800 pt-5">
        <label for="update-channel" class="text-sm font-medium">Update channel</label>
        <select
          id="update-channel"
          class="rounded-lg border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-white focus:border-amber-500 disabled:opacity-60"
          :value="report.channel" :disabled="busy || !canCheck" @change="changeChannel"
        >
          <option value="stable">Stable</option>
          <option value="preview">Preview</option>
        </select>
        <p class="text-sm text-zinc-400">
          {{ channel === 'Preview' ? 'Includes release candidates and stable releases.' : 'Stable releases only.' }}
          Switching channels checks for updates. Installation requires confirmation.
        </p>
      </div>
      <p v-else-if="report?.owner && canCheck" class="text-sm text-zinc-400">
        Upgrade the host agent to enable channel selection.
      </p>
      <div aria-live="polite" class="space-y-2 text-sm text-zinc-300">
        <p v-if="report?.checked_at" class="text-xs text-zinc-400">Last check · {{ formatted(report.checked_at) }}</p>
        <p v-if="!report">{{ loading ? 'Loading…' : 'Unable to reach the API.' }}</p>
        <p v-else-if="status[report.phase]">{{ status[report.phase] }}</p>
        <p v-else-if="deploying">Updating the casino. The dashboard may go offline.</p>
        <p v-else-if="report.scheduled_at">Scheduled for {{ formatted(report.scheduled_at) }} (local time)</p>
        <p v-else-if="phase === 'current' || (!report.available && release && report.current)">No newer release found on {{ channel }}.</p>
        <p v-if="report?.error || error" role="alert" class="text-red-300">{{ error || report?.error }}</p>
      </div>

      <div v-if="report?.available && release" class="space-y-4 border-t border-zinc-800 pt-5">
        <div class="flex flex-wrap items-center gap-3">
          <h3 class="text-2xl font-semibold">{{ report.current }} → {{ release.version }}</h3>
          <span class="rounded-md bg-zinc-800 px-2 py-1 text-xs" :class="release.verified ? 'text-emerald-300' : 'text-amber-300'">
            {{ release.verified ? 'Signature verified' : 'Unverified release' }}
          </span>
        </div>
        <details v-if="release.notes" class="text-sm">
          <summary class="cursor-pointer text-amber-300">Release notes</summary>
          <p class="mt-3 whitespace-pre-wrap break-words text-zinc-300">{{ release.notes }}</p>
        </details>
        <p v-if="!release.verified" class="text-sm text-zinc-300">
          Installation requires a trusted public key and a signed manifest.
        </p>
        <p v-else-if="!report.compatible" class="text-sm text-zinc-300">
          Manual upgrade required. Check the Compose files and minimum version {{ release.minimum }}.
        </p>
        <p v-else-if="!report.owner" class="text-sm text-zinc-300">Only the configured owner can install updates.</p>
        <form
          v-else-if="(phase === 'ready' && report.plan) || phase === 'scheduled'"
          class="space-y-4" @submit.prevent="confirmUpdate"
        >
          <template v-if="phase === 'ready'">
            <p class="text-sm text-emerald-300">Preflight passed<span v-if="report.migrations != null"> · {{ report.migrations }} pending {{ report.migrations === 1 ? 'migration' : 'migrations' }}</span></p>
            <p class="max-w-2xl text-sm text-zinc-300">
              New bets and payments will pause while both databases are backed up. If migration fails, an engineer must review the databases before reopening.
            </p>
            <label class="flex items-center gap-2 text-sm">
              <input v-model="scheduled" type="checkbox" class="accent-amber-500">
              Schedule maintenance within seven days
            </label>
            <label v-if="scheduled" class="block text-sm">
              Local time
              <input v-model="date" type="datetime-local" required class="mt-2 block max-w-full rounded-md border border-zinc-700 bg-zinc-950 p-2 text-white">
            </label>
          </template>
          <label class="block text-sm">
            Confirm your password
            <input v-model="password" type="password" autocomplete="current-password" required class="mt-2 block w-full max-w-sm rounded-md border border-zinc-700 bg-zinc-950 p-2">
          </label>
          <UiButton type="submit" :disabled="busy || !password">
            {{ phase === 'scheduled' ? 'Cancel scheduled update' : scheduled ? 'Schedule update' : 'Install now' }}
          </UiButton>
        </form>
        <UiButton v-else-if="!deploying && phase !== 'recovery'" :disabled="busy" @click="request('prepare', { id: release.id })">
          Run preflight
        </UiButton>
      </div>
    </section>

    <section v-if="report?.history.length" class="rounded-xl border border-zinc-800 bg-zinc-900 p-5 sm:p-6">
      <h2 class="mb-3 text-lg font-semibold">Update history</h2>
      <div v-for="(row, index) in report.history" :key="index" class="border-t border-zinc-800 py-3 text-sm">
        <div class="flex flex-wrap justify-between gap-2">
          <span>{{ row.current }} → {{ row.target }} · {{ row.result }}</span>
          <span class="text-zinc-400">{{ formatted(row.finished_at) }} · Admin #{{ row.actor }}</span>
        </div>
        <p v-if="row.backup" class="mt-1 text-zinc-400">Database backup · {{ row.backup }}</p>
        <p v-if="row.message" class="mt-1 text-zinc-300">{{ row.message }}</p>
      </div>
    </section>
  </SettingsSectionLayout>
</template>
