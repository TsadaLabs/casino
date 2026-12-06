<script setup lang="ts">
definePageMeta({
  layout: 'dashboard',
})

type SlotegratorConfig = {
  base_url: string
  merchant_id: string
  timeout: number
  verify_ssl: boolean
}

type DummyConfig = {
  mode: string
}

type CpayConfig = {
  base_url: string | null
}

type GoogleTagConfig = {
  tag_id: string | null
}

type OAuthConfig = {
  provider: string
}

type ProviderConfig = {
  slotegrator?: SlotegratorConfig
  dummy?: DummyConfig
  cpay?: CpayConfig
  google_tag?: GoogleTagConfig
  oauth?: OAuthConfig
  gamingdbx?: {
    api_key_configured?: boolean
  }
}

type Provider = {
  id: number
  name: string
  display_name: string | null
  slug: string
  type: string
  is_active: boolean
  config: ProviderConfig | null
}

type ProviderCollectionResponse = {
  data: Provider[]
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const requestHeaders = computed(() => (authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined))

const providers = ref<Provider[]>([])
const isLoading = ref(false)
const errorMessage = ref('')

const loadProviders = async () => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<ProviderCollectionResponse>('/api/admin/providers', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
      query: {
        per_page: 100,
      },
    })

    providers.value = response.data ?? []
  } catch (error) {
    errorMessage.value = 'Failed to load providers. Please make sure you are logged in as admin.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

onMounted(async () => {
  await loadProviders()
})
</script>

<template>
  <section class="space-y-6">
    <div>
      <h1 class="text-2xl font-bold tracking-tight text-white">Providers</h1>
      <p class="mt-1 text-sm text-zinc-400">Manage provider status and provider-specific config</p>
    </div>

    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Providers</h2>

        <button
          type="button"
          class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
          :disabled="isLoading"
          @click="loadProviders"
        >
          Refresh
        </button>
      </header>

      <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
        Loading providers...
      </div>

      <div v-else-if="errorMessage" class="p-6">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>
      </div>

      <div v-else-if="providers.length === 0" class="p-6 text-sm text-zinc-400">
        No providers found.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">ID</th>
              <th class="px-4 py-3 font-medium">Name</th>
              <th class="px-4 py-3 font-medium">Display name</th>
              <th class="px-4 py-3 font-medium">Slug</th>
              <th class="px-4 py-3 font-medium">Type</th>
              <th class="px-4 py-3 font-medium">Active</th>
              <th class="px-4 py-3 font-medium">Config</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="provider in providers" :key="provider.id" class="hover:bg-zinc-800/40">
              <td class="px-4 py-3">{{ provider.id }}</td>
              <td class="px-4 py-3 font-medium">
                <NuxtLink
                  :to="`/providers/${provider.id}`"
                  class="text-amber-400 underline decoration-amber-500/60 underline-offset-2 transition-colors hover:text-amber-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500/60"
                >
                  {{ provider.name }}
                </NuxtLink>
              </td>
              <td class="px-4 py-3 text-zinc-300">{{ provider.display_name || '-' }}</td>
              <td class="px-4 py-3">{{ provider.slug }}</td>
              <td class="px-4 py-3">{{ provider.type }}</td>
              <td class="px-4 py-3">
                <span
                  :class="provider.is_active ? 'text-emerald-400' : 'text-zinc-500'"
                >
                  {{ provider.is_active ? 'Enabled' : 'Disabled' }}
                </span>
              </td>
              <td class="px-4 py-3 text-zinc-400">
                {{
                  provider.config?.slotegrator ? 'Slotegrator'
                    : provider.config?.dummy ? 'Dummy'
                      : provider.config?.cpay ? 'CPAY'
                        : provider.config?.google_tag ? 'Google Tag'
                          : provider.config?.oauth?.provider === 'google' ? 'Google OAuth'
                            : provider.config?.oauth?.provider === 'facebook' ? 'Facebook OAuth'
                              : provider.config?.gamingdbx ? 'GamingDBX'
                              : '-'
                }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </section>
</template>
