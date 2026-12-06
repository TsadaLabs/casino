<script setup lang="ts">
type CatalogLinkRun = {
  id: number
  status: 'queued' | 'running' | 'cancelling' | 'cancelled' | 'failed' | 'completed'
  mode: string
  resource: string
  current_page: number
  per_page: number
  processed_items: number
  total_items: number
  failed_items: number
  progress_percent: number
  started_at: string | null
  finished_at: string | null
  cancelled_at: string | null
  heartbeat_at: string | null
  last_error: string | null
  meta?: {
    created_games?: number
    linked_games?: number
    created_publishers?: number
    created_categories?: number
    skipped_items?: number
  } | null
}

type RunsResponse = {
  data: CatalogLinkRun[]
  meta?: {
    next_cursor?: string | null
    prev_cursor?: string | null
  }
}

type RunResponse = {
  data: CatalogLinkRun
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const requestHeaders = computed(() => (authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined))

const runs = ref<CatalogLinkRun[]>([])
const currentRun = ref<CatalogLinkRun | null>(null)
const isLoadingRuns = ref(false)
const isStartingRun = ref(false)
const isCancellingRun = ref(false)
const errorMessage = ref('')
let pollingInterval: ReturnType<typeof setInterval> | null = null

const isRunActive = computed(() => {
  return currentRun.value?.status === 'queued'
    || currentRun.value?.status === 'running'
    || currentRun.value?.status === 'cancelling'
})

const statusLabel = computed(() => {
  if (!currentRun.value) {
    return 'Not started'
  }

  switch (currentRun.value.status) {
    case 'queued':
      return 'Queued'
    case 'running':
      return 'Running'
    case 'cancelling':
      return 'Cancelling'
    case 'cancelled':
      return 'Cancelled'
    case 'failed':
      return 'Failed'
    case 'completed':
      return 'Completed'
    default:
      return currentRun.value.status
  }
})

const stopPolling = () => {
  if (pollingInterval) {
    clearInterval(pollingInterval)
    pollingInterval = null
  }
}

const loadRuns = async () => {
  isLoadingRuns.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<RunsResponse>('/api/admin/providers/slotegrator/catalog-link-runs', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
      query: {
        per_page: 10,
      },
    })

    runs.value = response.data ?? []
    currentRun.value = runs.value[0] ?? null
  } catch (error) {
    errorMessage.value = 'Failed to load catalog link runs.'
    console.error(error)
  } finally {
    isLoadingRuns.value = false
  }
}

const loadRun = async (runId: number) => {
  const response = await $fetch<RunResponse>(`/api/admin/providers/slotegrator/catalog-link-runs/${runId}`, {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    headers: requestHeaders.value,
  })

  currentRun.value = response.data

  const index = runs.value.findIndex(run => run.id === response.data.id)
  if (index >= 0) {
    runs.value[index] = response.data
  }
}

const ensurePolling = () => {
  if (!currentRun.value || !isRunActive.value || pollingInterval) {
    return
  }

  pollingInterval = setInterval(async () => {
    if (!currentRun.value) {
      stopPolling()
      return
    }

    try {
      await loadRun(currentRun.value.id)

      if (!isRunActive.value) {
        stopPolling()
        await loadRuns()
      }
    } catch (error) {
      stopPolling()
      console.error(error)
    }
  }, 3000)
}

const startRun = async () => {
  isStartingRun.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<RunResponse>('/api/admin/providers/slotegrator/catalog-link-runs', {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
      body: {
        mode: 'manual',
      },
    })

    currentRun.value = response.data
    runs.value = [response.data, ...runs.value.filter(run => run.id !== response.data.id)].slice(0, 10)
    ensurePolling()
  } catch (error) {
    errorMessage.value = 'Failed to start catalog link run.'
    console.error(error)
    await loadRuns()
    ensurePolling()
  } finally {
    isStartingRun.value = false
  }
}

const cancelRun = async () => {
  if (!currentRun.value) {
    return
  }

  isCancellingRun.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<RunResponse>(`/api/admin/providers/slotegrator/catalog-link-runs/${currentRun.value.id}/cancel`, {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
    })

    currentRun.value = response.data
    ensurePolling()
  } catch (error) {
    errorMessage.value = 'Failed to cancel catalog link run.'
    console.error(error)
  } finally {
    isCancellingRun.value = false
  }
}

const selectRun = async (run: CatalogLinkRun) => {
  currentRun.value = run

  if (isRunActive.value) {
    ensurePolling()
    return
  }

  try {
    await loadRun(run.id)
  } catch (error) {
    console.error(error)
  }
}

onMounted(async () => {
  await loadRuns()
  ensurePolling()
})

onBeforeUnmount(() => {
  stopPolling()
})
</script>

<template>
  <div class="space-y-4">
    <div class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-300">Catalog Link Status</h3>
          <p class="mt-1 text-sm text-zinc-200">
            {{ statusLabel }}
            <span v-if="currentRun" class="text-zinc-400">
              · {{ currentRun.progress_percent }}% · {{ currentRun.processed_items }}/{{ currentRun.total_items || '?' }}
            </span>
          </p>
        </div>

        <div class="flex items-center gap-2">
          <button
            type="button"
            class="rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="isStartingRun || isRunActive"
            @click="startRun"
          >
            {{ isStartingRun ? 'Starting...' : 'Run catalog link' }}
          </button>

          <button
            type="button"
            class="rounded-md border border-rose-500/40 px-3 py-1.5 text-xs font-medium text-rose-300 hover:bg-rose-500/10 disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="!isRunActive || isCancellingRun"
            @click="cancelRun"
          >
            {{ isCancellingRun ? 'Cancelling...' : 'Cancel' }}
          </button>

          <button
            type="button"
            class="rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="isLoadingRuns"
            @click="loadRuns"
          >
            Refresh
          </button>
        </div>
      </div>

      <p v-if="currentRun?.last_error" class="mt-3 text-xs text-rose-300">
        {{ currentRun.last_error }}
      </p>

      <p v-if="errorMessage" class="mt-3 text-xs text-rose-300">
        {{ errorMessage }}
      </p>
    </div>

    <div class="grid grid-cols-1 gap-3 md:grid-cols-5">
      <div class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-3">
        <p class="text-xs uppercase tracking-wide text-zinc-500">Created Games</p>
        <p class="mt-1 text-xl font-semibold text-zinc-100">{{ currentRun?.meta?.created_games ?? 0 }}</p>
      </div>
      <div class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-3">
        <p class="text-xs uppercase tracking-wide text-zinc-500">Linked Games</p>
        <p class="mt-1 text-xl font-semibold text-zinc-100">{{ currentRun?.meta?.linked_games ?? 0 }}</p>
      </div>
      <div class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-3">
        <p class="text-xs uppercase tracking-wide text-zinc-500">Created Publishers</p>
        <p class="mt-1 text-xl font-semibold text-zinc-100">{{ currentRun?.meta?.created_publishers ?? 0 }}</p>
      </div>
      <div class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-3">
        <p class="text-xs uppercase tracking-wide text-zinc-500">Created Categories</p>
        <p class="mt-1 text-xl font-semibold text-zinc-100">{{ currentRun?.meta?.created_categories ?? 0 }}</p>
      </div>
      <div class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-3">
        <p class="text-xs uppercase tracking-wide text-zinc-500">Skipped</p>
        <p class="mt-1 text-xl font-semibold text-zinc-100">{{ currentRun?.meta?.skipped_items ?? 0 }}</p>
      </div>
    </div>

    <div class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
      <div class="flex items-center justify-between">
        <h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-300">Recent Runs</h3>
      </div>

      <div class="mt-3 overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-sm">
          <thead>
            <tr class="text-left text-zinc-400">
              <th class="px-2 py-2 font-medium">ID</th>
              <th class="px-2 py-2 font-medium">Status</th>
              <th class="px-2 py-2 font-medium">Progress</th>
              <th class="px-2 py-2 font-medium">Processed</th>
              <th class="px-2 py-2 font-medium">Failed</th>
              <th class="px-2 py-2 font-medium">Started</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-900">
            <tr
              v-for="run in runs"
              :key="run.id"
              class="cursor-pointer text-zinc-200 hover:bg-zinc-900/60"
              @click="selectRun(run)"
            >
              <td class="px-2 py-2">#{{ run.id }}</td>
              <td class="px-2 py-2">{{ run.status }}</td>
              <td class="px-2 py-2">{{ run.progress_percent }}%</td>
              <td class="px-2 py-2">{{ run.processed_items }}/{{ run.total_items || '?' }}</td>
              <td class="px-2 py-2">{{ run.failed_items }}</td>
              <td class="px-2 py-2">{{ run.started_at ? new Date(run.started_at).toLocaleString() : '-' }}</td>
            </tr>
            <tr v-if="runs.length === 0">
              <td colspan="6" class="px-2 py-4 text-center text-zinc-500">No catalog link runs yet.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
