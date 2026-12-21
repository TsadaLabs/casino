<script setup lang="ts">
type GamingDbxConfig = {
  base_url: string
  timeout: number
  verify_ssl: boolean
  api_key_configured?: boolean
}

type Provider = {
  id: number
  credential_stored?: boolean
  name: string
  slug: string
  type: string
  is_active: boolean
  config: {
    gamingdbx?: GamingDbxConfig
  } | null
}

type SyncRun = {
  id: number
  status: 'queued' | 'running' | 'cancelling' | 'cancelled' | 'failed' | 'completed'
  mode: 'full' | 'incremental'
  processed_items: number
  total_items: number
  failed_items: number
  progress_percent: number
  has_committed_cursor: boolean
  started_at: string | null
  finished_at: string | null
  last_error: string | null
  meta?: Record<string, number | string | null> | null
}

type ProviderUpdatePayload = {
  name: string
  slug: string
  type: string
  is_active: boolean
  config: {
    gamingdbx: Record<string, string | number | boolean>
  }
}

const props = defineProps<{
  provider: Provider
  isSaving: boolean
}>()

const emit = defineEmits<{
  save: [payload: ProviderUpdatePayload]
}>()

const runtimeConfig = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const requestHeaders = computed(() => (authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined))

const activeTab = ref<'general' | 'catalog'>('general')
const tabs = ['general', 'catalog'] as const
const isActive = ref(false)
const baseUrl = ref('https://api.gamingdbx.com/v1/catalog')
const timeout = ref(15)
const apiKey = ref('')
const apiKeyConfigured = ref(false)
const isTesting = ref(false)
const testMessage = ref('')
const testError = ref('')

const runs = ref<SyncRun[]>([])
const currentRun = ref<SyncRun | null>(null)
const isLoadingRuns = ref(false)
const isStartingRun = ref(false)
const isCancellingRun = ref(false)
const runError = ref('')
let pollingInterval: ReturnType<typeof setInterval> | null = null

const isRunActive = computed(() => ['queued', 'running', 'cancelling'].includes(currentRun.value?.status ?? ''))

const applyProvider = (provider: Provider) => {
  isActive.value = provider.is_active
  baseUrl.value = provider.config?.gamingdbx?.base_url ?? 'https://api.gamingdbx.com/v1/catalog'
  timeout.value = provider.config?.gamingdbx?.timeout ?? 15
  apiKeyConfigured.value = provider.config?.gamingdbx?.api_key_configured ?? false
  apiKey.value = ''
  testMessage.value = ''
  testError.value = ''
}

watch(() => props.provider, applyProvider, { immediate: true })

const saveProvider = () => {
  const gamingdbx: Record<string, string | number | boolean> = {
    base_url: baseUrl.value.trim(),
    timeout: timeout.value,
    verify_ssl: true,
  }

  if (apiKey.value.trim() !== '') {
    gamingdbx.api_key = apiKey.value.trim()
  }

  emit('save', {
    name: props.provider.name,
    slug: props.provider.slug,
    type: 'catalog',
    is_active: isActive.value,
    config: { gamingdbx },
  })
}

const testConnection = async () => {
  isTesting.value = true
  testMessage.value = ''
  testError.value = ''

  try {
    const response = await $fetch<{ data: { schema_version: number | null, studios_count: number | null, games_count: number | null } }>('/api/admin/providers/gamingdbx/test', {
      method: 'POST',
      baseURL: import.meta.server ? runtimeConfig.apiInternalBaseUrl : runtimeConfig.public.apiBaseUrl,
      headers: requestHeaders.value,
    })

    testMessage.value = `Connected · schema v${response.data.schema_version ?? '?'} · ${response.data.studios_count ?? '?'} studios · ${response.data.games_count ?? '?'} games`
  } catch (error) {
    testError.value = 'Connection failed. Check the saved API URL and key.'
    console.error(error)
  } finally {
    isTesting.value = false
  }
}

const stopPolling = () => {
  if (pollingInterval) {
    clearInterval(pollingInterval)
    pollingInterval = null
  }
}

const loadRuns = async () => {
  isLoadingRuns.value = true
  runError.value = ''

  try {
    const response = await $fetch<{ data: SyncRun[] }>('/api/admin/providers/gamingdbx/sync-runs', {
      baseURL: import.meta.server ? runtimeConfig.apiInternalBaseUrl : runtimeConfig.public.apiBaseUrl,
      headers: requestHeaders.value,
      query: { per_page: 10 },
    })

    runs.value = response.data ?? []
    currentRun.value = runs.value[0] ?? null
    ensurePolling()
  } catch (error) {
    runError.value = 'Failed to load GamingDBX sync runs.'
    console.error(error)
  } finally {
    isLoadingRuns.value = false
  }
}

const loadRun = async (id: number) => {
  const response = await $fetch<{ data: SyncRun }>(`/api/admin/providers/gamingdbx/sync-runs/${id}`, {
    baseURL: import.meta.server ? runtimeConfig.apiInternalBaseUrl : runtimeConfig.public.apiBaseUrl,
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

const startRun = async (mode: 'full' | 'incremental') => {
  isStartingRun.value = true
  runError.value = ''

  try {
    const response = await $fetch<{ data: SyncRun }>('/api/admin/providers/gamingdbx/sync-runs', {
      method: 'POST',
      baseURL: import.meta.server ? runtimeConfig.apiInternalBaseUrl : runtimeConfig.public.apiBaseUrl,
      headers: requestHeaders.value,
      body: { mode },
    })

    currentRun.value = response.data
    runs.value = [response.data, ...runs.value.filter(run => run.id !== response.data.id)].slice(0, 10)
    ensurePolling()
  } catch (error: any) {
    runError.value = error?.data?.message ?? 'Failed to start GamingDBX sync.'
    console.error(error)
  } finally {
    isStartingRun.value = false
  }
}

const cancelRun = async () => {
  if (!currentRun.value) {
    return
  }

  isCancellingRun.value = true
  try {
    const response = await $fetch<{ data: SyncRun }>(`/api/admin/providers/gamingdbx/sync-runs/${currentRun.value.id}/cancel`, {
      method: 'POST',
      baseURL: import.meta.server ? runtimeConfig.apiInternalBaseUrl : runtimeConfig.public.apiBaseUrl,
      headers: requestHeaders.value,
    })
    currentRun.value = response.data
    ensurePolling()
  } catch (error) {
    runError.value = 'Failed to cancel GamingDBX sync.'
    console.error(error)
  } finally {
    isCancellingRun.value = false
  }
}

onMounted(loadRuns)
onBeforeUnmount(stopPolling)
</script>

<template>
  <div class="space-y-6">
    <nav class="flex gap-2 rounded-xl border border-zinc-800 bg-zinc-950/40 p-3">
      <button v-for="tab in tabs" :key="tab" type="button" :class="['rounded-md px-3 py-2 text-sm font-medium capitalize', activeTab === tab ? 'bg-amber-500 text-white' : 'text-zinc-300 hover:bg-zinc-800']" @click="activeTab = tab">
        {{ tab }}
      </button>
    </nav>

    <template v-if="activeTab === 'general'">
      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div class="space-y-2">
          <label class="text-sm font-medium text-zinc-300">Name</label>
          <input :value="provider.name" readonly class="w-full cursor-not-allowed rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-400">
        </div>
        <div class="space-y-2">
          <label class="text-sm font-medium text-zinc-300">Type</label>
          <input value="catalog" readonly class="w-full cursor-not-allowed rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-400">
        </div>
        <div class="flex items-center justify-between rounded-md border border-zinc-800 bg-zinc-950/40 px-4 py-3 md:col-span-2">
          <div><p class="text-sm font-medium text-zinc-200">Provider enabled</p><p class="text-xs text-zinc-500">Enables catalog synchronization</p></div>
          <input v-model="isActive" type="checkbox" class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500">
        </div>
      </div>

      <div class="space-y-4 rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
        <div class="flex items-center justify-between"><h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-300">GamingDBX API</h3><span :class="apiKeyConfigured ? 'text-emerald-400' : 'text-zinc-500'" class="text-xs">{{ provider.credential_stored ? 'API key saved' : apiKeyConfigured ? 'API key supplied by the operator' : 'API key missing' }}</span></div>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div class="space-y-2 md:col-span-2"><label for="gamingdbx-url" class="text-sm text-zinc-300">Base URL</label><input id="gamingdbx-url" v-model="baseUrl" type="url" class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"></div>
          <div class="space-y-2"><label for="gamingdbx-key" class="text-sm text-zinc-300">API key</label><input id="gamingdbx-key" v-model="apiKey" type="password" placeholder="Leave empty to keep current key" autocomplete="new-password" class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"></div>
          <div class="space-y-2"><label for="gamingdbx-timeout" class="text-sm text-zinc-300">Timeout (seconds)</label><input id="gamingdbx-timeout" v-model.number="timeout" type="number" min="1" max="120" class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"></div>
          <label class="flex items-center justify-between rounded-md border border-zinc-800 bg-zinc-900 px-4 py-3 md:col-span-2"><span class="text-sm text-zinc-200">Verify SSL certificates</span><input checked disabled type="checkbox" class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500"></label>
        </div>
        <p v-if="testMessage" class="text-xs text-emerald-300">{{ testMessage }}</p>
        <p v-if="testError" class="text-xs text-rose-300">{{ testError }}</p>
      </div>

      <div class="flex justify-end gap-2">
        <button type="button" class="rounded-md border border-zinc-700 px-4 py-2 text-sm text-zinc-300 hover:bg-zinc-800 disabled:opacity-60" :disabled="isTesting || isSaving || !apiKeyConfigured || !!apiKey.trim()" @click="testConnection">{{ isTesting ? 'Testing...' : 'Test connection' }}</button>
        <button type="button" class="rounded-md bg-amber-500 px-4 py-2 text-sm font-medium text-white hover:bg-amber-600 disabled:opacity-60" :disabled="isSaving" @click="saveProvider">{{ isSaving ? 'Saving...' : 'Save provider' }}</button>
      </div>
    </template>

    <template v-else>
      <div class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div><h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-300">Catalog sync</h3><p class="mt-1 text-sm text-zinc-200">{{ currentRun?.status ?? 'Not started' }}<span v-if="currentRun" class="text-zinc-400"> · {{ currentRun.progress_percent }}% · {{ currentRun.processed_items }}/{{ currentRun.total_items || '?' }}</span></p></div>
          <div class="flex flex-wrap gap-2">
            <button type="button" class="rounded-md border border-zinc-700 px-3 py-2 text-xs text-zinc-300 hover:bg-zinc-800 disabled:opacity-60" :disabled="isStartingRun || isRunActive || !provider.is_active" @click="startRun('full')">Full import</button>
            <button type="button" class="rounded-md border border-zinc-700 px-3 py-2 text-xs text-zinc-300 hover:bg-zinc-800 disabled:opacity-60" :disabled="isStartingRun || isRunActive || !provider.is_active" @click="startRun('incremental')">Incremental</button>
            <button type="button" class="rounded-md border border-rose-500/40 px-3 py-2 text-xs text-rose-300 hover:bg-rose-500/10 disabled:opacity-60" :disabled="!isRunActive || isCancellingRun" @click="cancelRun">Cancel</button>
            <button type="button" class="rounded-md border border-zinc-700 px-3 py-2 text-xs text-zinc-300 hover:bg-zinc-800 disabled:opacity-60" :disabled="isLoadingRuns" @click="loadRuns">Refresh</button>
          </div>
        </div>
        <p v-if="currentRun?.last_error" class="mt-3 text-xs text-rose-300">{{ currentRun.last_error }}</p>
        <p v-if="runError" class="mt-3 text-xs text-rose-300">{{ runError }}</p>
      </div>

      <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        <div v-for="item in [{ label: 'Studios', value: currentRun?.meta?.manifest_studios }, { label: 'Games', value: currentRun?.meta?.manifest_games }, { label: 'Created games', value: currentRun?.meta?.created_games }, { label: 'Matched games', value: currentRun?.meta?.matched_games }]" :key="item.label" class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-3"><p class="text-xs uppercase text-zinc-500">{{ item.label }}</p><p class="mt-1 text-xl font-semibold text-zinc-100">{{ item.value ?? 0 }}</p></div>
      </div>

      <div class="overflow-x-auto rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
        <table class="min-w-full divide-y divide-zinc-800 text-sm">
          <thead><tr class="text-left text-zinc-400"><th class="px-2 py-2">ID</th><th class="px-2 py-2">Mode</th><th class="px-2 py-2">Status</th><th class="px-2 py-2">Processed</th><th class="px-2 py-2">Started</th></tr></thead>
          <tbody class="divide-y divide-zinc-900"><tr v-for="run in runs" :key="run.id" class="cursor-pointer text-zinc-200 hover:bg-zinc-900/60" @click="currentRun = run"><td class="px-2 py-2">#{{ run.id }}</td><td class="px-2 py-2">{{ run.mode }}</td><td class="px-2 py-2">{{ run.status }}</td><td class="px-2 py-2">{{ run.processed_items }}/{{ run.total_items || '?' }}</td><td class="px-2 py-2">{{ run.started_at ? new Date(run.started_at).toLocaleString() : '-' }}</td></tr><tr v-if="runs.length === 0"><td colspan="5" class="px-2 py-4 text-center text-zinc-500">No sync runs yet.</td></tr></tbody>
        </table>
      </div>
    </template>
  </div>
</template>
