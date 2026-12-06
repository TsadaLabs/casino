<script setup lang="ts">
type SlotegratorGame = {
  id: number
  uuid: string
  name: string
  provider: string | null
  type: string | null
  technology: string | null
  is_active: boolean
}

type SlotegratorSyncRun = {
  id: number
  status: 'queued' | 'running' | 'cancelling' | 'cancelled' | 'failed' | 'completed'
  mode: string
  current_page: number
  processed_items: number
  total_items: number
  failed_items: number
  progress_percent: number
  started_at: string | null
  finished_at: string | null
  cancelled_at: string | null
  heartbeat_at: string | null
  last_error: string | null
}

type SlotegratorGamesResponse = {
  data: SlotegratorGame[]
  links?: {
    prev?: string | null
    next?: string | null
  }
  meta?: {
    sync?: SlotegratorSyncRun | null
    next_cursor?: string | null
    prev_cursor?: string | null
    per_page?: number
  }
}

type SyncRunResponse = {
  data: SlotegratorSyncRun
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const requestHeaders = computed(() => (authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined))

const games = ref<SlotegratorGame[]>([])
const isLoadingGames = ref(false)
const gamesLoaded = ref(false)
const gamesErrorMessage = ref('')
const search = ref('')
const perPage = ref(50)
const nextCursor = ref<string | null>(null)
const prevCursor = ref<string | null>(null)
const syncRun = ref<SlotegratorSyncRun | null>(null)
const isStartingSync = ref(false)
const isCancellingSync = ref(false)
let syncPollingInterval: ReturnType<typeof setInterval> | null = null

const isSyncActive = computed(() => {
  return syncRun.value?.status === 'queued'
    || syncRun.value?.status === 'running'
    || syncRun.value?.status === 'cancelling'
})

const syncStatusLabel = computed(() => {
  if (!syncRun.value) {
    return 'Not started'
  }

  switch (syncRun.value.status) {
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
      return syncRun.value.status
  }
})

const stopSyncPolling = () => {
  if (syncPollingInterval) {
    clearInterval(syncPollingInterval)
    syncPollingInterval = null
  }
}

const loadLatestSyncRun = async () => {
  try {
    const response = await $fetch<{ data: SlotegratorSyncRun[] }>('/api/admin/providers/slotegrator/sync-runs', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
      query: {
        per_page: 1,
      },
    })

    syncRun.value = response.data?.[0] ?? null
  } catch (error) {
    console.error(error)
  }
}

const loadSyncRun = async (runId: number) => {
  const response = await $fetch<SyncRunResponse>(`/api/admin/providers/slotegrator/sync-runs/${runId}`, {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    headers: requestHeaders.value,
  })

  syncRun.value = response.data
}

const loadGames = async () => {
  isLoadingGames.value = true
  gamesErrorMessage.value = ''

  try {
    const searchValue = search.value.trim()
    const response = await $fetch<SlotegratorGamesResponse>('/api/admin/providers/slotegrator/games', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
      query: {
        per_page: perPage.value,
        cursor: currentCursor.value ?? undefined,
        search: searchValue !== '' ? searchValue : undefined,
      },
    })

    games.value = response.data ?? []
    syncRun.value = response.meta?.sync ?? syncRun.value
    nextCursor.value = response.meta?.next_cursor ?? null
    prevCursor.value = response.meta?.prev_cursor ?? null
    const responsePerPage = Number(response.meta?.per_page)
    if (Number.isFinite(responsePerPage) && responsePerPage > 0) {
      perPage.value = responsePerPage
    }
    gamesLoaded.value = true
  } catch (error) {
    gamesErrorMessage.value = 'Failed to load slotegrator games.'
    console.error(error)
  } finally {
    isLoadingGames.value = false
  }
}

const currentCursor = ref<string | null>(null)

const applySearch = async () => {
  currentCursor.value = null
  await loadGames()
}

const clearSearch = async () => {
  search.value = ''
  currentCursor.value = null
  await loadGames()
}

const changePerPage = async () => {
  currentCursor.value = null
  await loadGames()
}

const loadNextPage = async () => {
  if (!nextCursor.value) {
    return
  }

  currentCursor.value = nextCursor.value
  await loadGames()
}

const loadPrevPage = async () => {
  if (!prevCursor.value) {
    return
  }

  currentCursor.value = prevCursor.value
  await loadGames()
}

const ensureSyncPolling = () => {
  if (!syncRun.value || !isSyncActive.value || syncPollingInterval) {
    return
  }

  syncPollingInterval = setInterval(async () => {
    if (!syncRun.value) {
      stopSyncPolling()
      return
    }

    try {
      await loadSyncRun(syncRun.value.id)

      if (!isSyncActive.value) {
        stopSyncPolling()
        await loadGames()
      }
    } catch (error) {
      console.error(error)
      stopSyncPolling()
    }
  }, 3000)
}

const startSync = async () => {
  isStartingSync.value = true

  try {
    const response = await $fetch<SyncRunResponse>('/api/admin/providers/slotegrator/sync-runs', {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
      body: {
        mode: 'auto',
      },
    })

    syncRun.value = response.data
    ensureSyncPolling()
  } catch (error) {
    console.error(error)
    await loadLatestSyncRun()
    ensureSyncPolling()
  } finally {
    isStartingSync.value = false
  }
}

const cancelSync = async () => {
  if (!syncRun.value) {
    return
  }

  isCancellingSync.value = true

  try {
    const response = await $fetch<SyncRunResponse>(`/api/admin/providers/slotegrator/sync-runs/${syncRun.value.id}/cancel`, {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
    })

    syncRun.value = response.data
    ensureSyncPolling()
  } catch (error) {
    console.error(error)
  } finally {
    isCancellingSync.value = false
  }
}

onMounted(async () => {
  if (gamesLoaded.value || isLoadingGames.value) {
    return
  }

  await loadLatestSyncRun()
  ensureSyncPolling()
  await loadGames()
})

onBeforeUnmount(() => {
  stopSyncPolling()
})
</script>

<template>
  <div class="space-y-4">
    <div class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-300">Sync status</h3>
          <p class="mt-1 text-sm text-zinc-200">
            {{ syncStatusLabel }}
            <span v-if="syncRun" class="text-zinc-400">
              · {{ syncRun.progress_percent }}% · {{ syncRun.processed_items }}/{{ syncRun.total_items || '?' }}
            </span>
          </p>
        </div>

        <div class="flex items-center gap-2">
          <button
            type="button"
            class="rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="isStartingSync || isSyncActive"
            @click="startSync"
          >
            {{ isStartingSync ? 'Starting...' : 'Sync now' }}
          </button>

          <button
            type="button"
            class="rounded-md border border-rose-500/40 px-3 py-1.5 text-xs font-medium text-rose-300 hover:bg-rose-500/10 disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="!isSyncActive || isCancellingSync"
            @click="cancelSync"
          >
            {{ isCancellingSync ? 'Cancelling...' : 'Cancel' }}
          </button>

          <button
            type="button"
            class="rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="isLoadingGames"
            @click="loadGames"
          >
            Refresh
          </button>
        </div>
      </div>

      <p v-if="syncRun?.last_error" class="mt-3 text-xs text-rose-300">
        {{ syncRun.last_error }}
      </p>
    </div>

    <div class="grid grid-cols-1 gap-3 rounded-lg border border-zinc-800 bg-zinc-950/40 p-4 md:grid-cols-4">
      <div class="space-y-1 md:col-span-3">
        <label class="text-xs font-medium text-zinc-400" for="search">Search</label>
        <input
          id="search"
          v-model="search"
          type="text"
          placeholder="Search by UUID, name, or provider"
          class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
          @keyup.enter="applySearch"
        >
      </div>

      <div class="md:col-span-4 flex flex-wrap items-center gap-2">
        <button
          type="button"
          class="rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="isLoadingGames"
          @click="applySearch"
        >
          Search
        </button>

        <button
          type="button"
          class="rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="isLoadingGames"
          @click="clearSearch"
        >
          Clear
        </button>
      </div>
    </div>

    <div
      v-if="gamesErrorMessage"
      class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300"
    >
      {{ gamesErrorMessage }}
    </div>

    <div
      v-else-if="isLoadingGames"
      class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4 text-sm text-zinc-400"
    >
      Loading games...
    </div>

    <div
      v-else-if="games.length === 0"
      class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4 text-sm text-zinc-400"
    >
      No games found.
    </div>

    <div v-else class="overflow-x-auto rounded-lg border border-zinc-800 bg-zinc-950/40">
      <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
        <thead class="bg-zinc-900/60 text-zinc-300">
          <tr>
            <th class="px-4 py-3 font-medium">ID</th>
            <th class="px-4 py-3 font-medium">UUID</th>
            <th class="px-4 py-3 font-medium">Name</th>
            <th class="px-4 py-3 font-medium">Provider</th>
            <th class="px-4 py-3 font-medium">Type</th>
            <th class="px-4 py-3 font-medium">Technology</th>
            <th class="px-4 py-3 font-medium">Active</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-zinc-800 text-zinc-100">
          <tr v-for="game in games" :key="game.id" class="hover:bg-zinc-800/40">
            <td class="px-4 py-3">{{ game.id }}</td>
            <td class="px-4 py-3 text-zinc-400">{{ game.uuid }}</td>
            <td class="px-4 py-3 font-medium">{{ game.name }}</td>
            <td class="px-4 py-3">{{ game.provider ?? '-' }}</td>
            <td class="px-4 py-3">{{ game.type ?? '-' }}</td>
            <td class="px-4 py-3">{{ game.technology ?? '-' }}</td>
            <td class="px-4 py-3">
              <span :class="game.is_active ? 'text-emerald-400' : 'text-zinc-500'">
                {{ game.is_active ? 'Enabled' : 'Disabled' }}
              </span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="flex items-center justify-between rounded-lg border border-zinc-800 bg-zinc-950/40 px-4 py-3">
      <p class="text-xs text-zinc-400">
        Showing {{ games.length }} item{{ games.length === 1 ? '' : 's' }}
      </p>

      <div class="flex items-center gap-2">
        <label class="text-xs text-zinc-400" for="per-page">Per page</label>
        <select
          id="per-page"
          v-model.number="perPage"
          class="rounded-md border border-zinc-700 bg-zinc-800 px-2 py-1.5 text-xs text-white"
          @change="changePerPage"
        >
          <option :value="25">25</option>
          <option :value="50">50</option>
          <option :value="100">100</option>
        </select>

        <button
          type="button"
          class="rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="isLoadingGames || !prevCursor"
          @click="loadPrevPage"
        >
          Previous
        </button>

        <button
          type="button"
          class="rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="isLoadingGames || !nextCursor"
          @click="loadNextPage"
        >
          Next
        </button>
      </div>
    </div>
  </div>
</template>
