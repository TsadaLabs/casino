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

const isActive = ref(false)
const baseUrl = ref('https://api.gamingdbx.com/v1/catalog')
const timeout = ref(15)
const apiKey = ref('')
const apiKeyConfigured = ref(false)
const isTesting = ref(false)
const testMessage = ref('')
const testError = ref('')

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
</script>

<template>
  <div class="space-y-6">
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

    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-800 pt-5">
      <p class="text-sm text-zinc-400">Import games, covers, categories and studios after saving your settings.</p>
      <NuxtLink to="/games/catalog" class="text-sm font-medium text-amber-400 hover:text-amber-300">Open catalog sync →</NuxtLink>
    </div>
  </div>
</template>
