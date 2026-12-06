<script setup lang="ts">
type ValidationSession = {
  id: number
  user_id: number
  game_id: number
  currency_id: number
  session_type: string
  status: string
  created_at: string | null
  user: {
    id: number
    name: string
    email: string
  } | null
  game: {
    id: number
    name: string
    slug: string
  } | null
  currency: {
    id: number
    code: string
    name: string
  } | null
}

type ValidationInfoResponse = {
  data: {
    eligible: boolean
    message: string
    session: ValidationSession | null
    run: ValidationRun | null
  }
}

type ValidationRun = {
  id: number
  status: string
  mode: string
  resource: string
  progress_percent: number
  processed_items: number
  total_items: number
  failed_items: number
  started_at: string | null
  finished_at: string | null
  heartbeat_at: string | null
  last_error: string | null
  created_at?: string | null
  updated_at?: string | null
  meta: {
    success?: boolean | null
    log?: string[]
    session?: ValidationSession | null
  } | null
}

type ValidationRunResponse = {
  data: ValidationRun
}

const POLL_INTERVAL_MS = 3000

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const requestHeaders = computed(() => (authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined))

const validationInfo = ref<ValidationInfoResponse['data'] | null>(null)
const validationRun = ref<ValidationRun | null>(null)
const isLoading = ref(false)
const isRunning = ref(false)
const errorMessage = ref('')
let pollTimer: ReturnType<typeof setTimeout> | null = null

const formatDateTime = (value: string | null) => {
  if (!value) {
    return '-'
  }

  const date = new Date(value)

  if (Number.isNaN(date.getTime())) {
    return value
  }

  return date.toLocaleString()
}

const formatFileTimestamp = (value: string | null | undefined) => {
  const date = value ? new Date(value) : new Date()

  if (Number.isNaN(date.getTime())) {
    return 'unknown-time'
  }

  const pad = (part: number) => String(part).padStart(2, '0')

  return [
    date.getFullYear(),
    pad(date.getMonth() + 1),
    pad(date.getDate()),
    '-',
    pad(date.getHours()),
    pad(date.getMinutes()),
    pad(date.getSeconds()),
  ].join('')
}

const isActiveRun = (run: ValidationRun | null) => {
  return run?.status === 'queued' || run?.status === 'running' || run?.status === 'cancelling'
}

const clearPollTimer = () => {
  if (pollTimer) {
    clearTimeout(pollTimer)
    pollTimer = null
  }
}

const schedulePoll = () => {
  clearPollTimer()

  if (!isActiveRun(validationRun.value)) {
    return
  }

  pollTimer = setTimeout(async () => {
    await loadValidationInfo()
  }, POLL_INTERVAL_MS)
}

const loadValidationInfo = async () => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<ValidationInfoResponse>('/api/admin/providers/slotegrator/validation', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
    })

    validationInfo.value = response.data
    validationRun.value = response.data.run
    schedulePoll()
  } catch (error: any) {
    errorMessage.value = error?.data?.message || 'Failed to load validation status.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const runValidation = async () => {
  isRunning.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<ValidationRunResponse>('/api/admin/providers/slotegrator/validation', {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
    })

    validationRun.value = response.data
    await loadValidationInfo()
  } catch (error: any) {
    errorMessage.value = error?.data?.message || 'Failed to run validation.'
    console.error(error)
  } finally {
    isRunning.value = false
  }
}

const downloadValidationResult = () => {
  if (!validationRun.value) {
    return
  }

  errorMessage.value = ''

  try {
    const payload = {
      exported_at: new Date().toISOString(),
      validation_info: validationInfo.value,
      validation_run: validationRun.value,
    }

    const blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json' })
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    const timestamp = formatFileTimestamp(
      validationRun.value.finished_at
      ?? validationRun.value.updated_at
      ?? validationRun.value.heartbeat_at
      ?? validationRun.value.started_at
      ?? validationRun.value.created_at,
    )

    link.href = url
    link.download = `slotegrator-validation-run-${validationRun.value.id}-${timestamp}.json`
    document.body.appendChild(link)
    link.click()
    document.body.removeChild(link)
    URL.revokeObjectURL(url)
  } catch (error) {
    errorMessage.value = 'Failed to save validation result.'
    console.error(error)
  }
}

onMounted(async () => {
  await loadValidationInfo()
})

onBeforeUnmount(() => {
  clearPollTimer()
})
</script>

<template>
  <div class="space-y-4">
    <section class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-300">Integrator self validation</h3>
          <p class="mt-1 text-xs text-zinc-500">
            Requires a successful real session opened within the last 15 minutes.
          </p>
        </div>

        <div class="flex gap-2">
          <button
            type="button"
            class="rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="isLoading || isRunning"
            @click="loadValidationInfo"
          >
            Refresh
          </button>

          <button
            type="button"
            class="rounded-md bg-amber-500 px-3 py-1.5 text-xs font-medium text-white hover:bg-amber-600 disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="isLoading || isRunning || !validationInfo?.eligible || isActiveRun(validationRun)"
            @click="runValidation"
          >
            {{ isRunning || isActiveRun(validationRun) ? 'Running...' : 'Run Validation' }}
          </button>
        </div>
      </div>

      <div v-if="errorMessage" class="mt-4 rounded-md border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs text-rose-300">
        {{ errorMessage }}
      </div>

      <div v-else-if="isLoading" class="mt-4 rounded-md border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs text-zinc-400">
        Loading validation status...
      </div>

      <div v-else-if="validationInfo" class="mt-4 space-y-4">
        <div class="rounded-md border px-3 py-2 text-xs" :class="validationInfo.eligible ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300' : 'border-amber-500/30 bg-amber-500/10 text-amber-200'">
          {{ validationInfo.message }}
        </div>

        <div class="rounded-md border border-zinc-800 bg-zinc-900/50 p-4">
          <h4 class="text-xs font-semibold uppercase tracking-wide text-zinc-400">Latest eligible session</h4>

          <div v-if="validationInfo.session" class="mt-3 grid grid-cols-1 gap-3 text-sm text-zinc-200 md:grid-cols-2">
            <div>
              <span class="text-zinc-500">Session ID:</span>
              <span class="ml-2">#{{ validationInfo.session.id }}</span>
            </div>
            <div>
              <span class="text-zinc-500">Opened:</span>
              <span class="ml-2">{{ formatDateTime(validationInfo.session.created_at) }}</span>
            </div>
            <div>
              <span class="text-zinc-500">Player:</span>
              <span class="ml-2">{{ validationInfo.session.user?.email ?? `#${validationInfo.session.user_id}` }}</span>
            </div>
            <div>
              <span class="text-zinc-500">Game:</span>
              <span class="ml-2">{{ validationInfo.session.game?.name ?? `#${validationInfo.session.game_id}` }}</span>
            </div>
            <div>
              <span class="text-zinc-500">Currency:</span>
              <span class="ml-2">{{ validationInfo.session.currency?.code ?? `#${validationInfo.session.currency_id}` }}</span>
            </div>
            <div>
              <span class="text-zinc-500">Status:</span>
              <span class="ml-2">{{ validationInfo.session.status }}</span>
            </div>
          </div>

          <div v-else class="mt-3 text-xs text-zinc-500">
            No eligible session found.
          </div>
        </div>
      </div>
    </section>

    <section class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
      <div class="flex items-center justify-between gap-3">
        <h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-300">Validation result</h3>

        <div class="flex items-center gap-2">
          <button
            type="button"
            class="rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="!validationRun"
            @click="downloadValidationResult"
          >
            Save File
          </button>

          <span
            v-if="validationRun"
            class="rounded-md border px-2 py-1 text-xs font-medium"
            :class="[
              validationRun.status === 'completed' && validationRun.meta?.success
                ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-300'
                : validationRun.status === 'failed'
                  ? 'border-rose-500/40 bg-rose-500/10 text-rose-300'
                  : 'border-amber-500/40 bg-amber-500/10 text-amber-200',
            ]"
          >
            {{
              validationRun.status === 'completed'
                ? (validationRun.meta?.success ? 'Passed' : 'Completed')
                : validationRun.status === 'failed'
                  ? 'Failed'
                  : 'In Progress'
            }}
          </span>
        </div>
      </div>

      <div v-if="!validationRun" class="mt-3 rounded-md border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs text-zinc-500">
        Validation has not been run yet.
      </div>

      <div v-else class="mt-3 space-y-3">
        <div class="rounded-md border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs text-zinc-400">
          Run #{{ validationRun.id }} · Status: {{ validationRun.status }} · Updated: {{ formatDateTime(validationRun.heartbeat_at ?? validationRun.updated_at ?? validationRun.finished_at ?? null) }}
        </div>

        <div v-if="validationRun.meta?.session" class="rounded-md border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs text-zinc-400">
          Session used: #{{ validationRun.meta.session.id }} · {{ validationRun.meta.session.user?.email ?? `user:${validationRun.meta.session.user_id}` }} · {{ validationRun.meta.session.game?.name ?? `game:${validationRun.meta.session.game_id}` }}
        </div>

        <div v-if="validationRun.last_error" class="rounded-md border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs text-rose-300">
          {{ validationRun.last_error }}
        </div>

        <div v-if="isActiveRun(validationRun)" class="rounded-md border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-200">
          Validation is still running. Results will appear automatically.
        </div>

        <div v-else-if="(validationRun.meta?.log?.length ?? 0) === 0" class="rounded-md border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs text-zinc-500">
          Validation completed without log entries.
        </div>

        <ol v-else class="space-y-2">
          <li
            v-for="(entry, index) in validationRun.meta?.log ?? []"
            :key="`${index}-${entry}`"
            class="rounded-md border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs text-zinc-200"
          >
            <span class="mr-2 text-zinc-500">#{{ index + 1 }}</span>
            {{ entry }}
          </li>
        </ol>
      </div>
    </section>
  </div>
</template>
