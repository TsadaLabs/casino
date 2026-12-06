<script setup lang="ts">
import SettingsSectionLayout from '~/components/admin/SettingsSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type ExchangeRateItem = {
  base_currency: string
  quote_currency: string
  rate: string
  fetched_at: string
}

type ExchangeRatesPayload = {
  last_fetched_at: string | null
  rates: ExchangeRateItem[]
}

type ExchangeRatesResponse = {
  data: ExchangeRatesPayload
}

type ExchangeRatesSyncResponse = {
  data: {
    stats: {
      symbols_seen: number
      rows_inserted: number
      fetched_at: string
    }
    latest: ExchangeRatesPayload
  }
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const isLoading = ref(false)
const isSyncing = ref(false)
const errorMessage = ref('')
const successMessage = ref('')
const lastFetchedAt = ref<string | null>(null)
const rates = ref<ExchangeRateItem[]>([])

const apiFetch = <T>(path: string, options: any = {}) => {
  return $fetch<T>(path, {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    headers: {
      ...authHeader.value,
    },
    ...options,
  })
}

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

const loadExchangeRates = async () => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await apiFetch<ExchangeRatesResponse>('/api/admin/settings/exchange-rates')

    lastFetchedAt.value = response.data.last_fetched_at
    rates.value = response.data.rates ?? []
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? 'Failed to load exchange rates.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const syncExchangeRates = async () => {
  isSyncing.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const response = await apiFetch<ExchangeRatesSyncResponse>('/api/admin/settings/exchange-rates/sync', {
      method: 'POST',
    })

    lastFetchedAt.value = response.data.latest.last_fetched_at
    rates.value = response.data.latest.rates ?? []
    successMessage.value = `Rates updated. Inserted: ${response.data.stats.rows_inserted}, Seen: ${response.data.stats.symbols_seen}`
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? 'Failed to update exchange rates.'
    console.error(error)
  } finally {
    isSyncing.value = false
  }
}

onMounted(async () => {
  await loadExchangeRates()
})
</script>

<template>
  <SettingsSectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-800 p-6">
        <div class="space-y-1">
          <h2 class="text-lg font-semibold text-white">Exchange Rates</h2>
          <p class="text-sm text-zinc-400">Latest exchange rates fetched from Binance.</p>
          <p class="text-xs text-zinc-500">Last update: {{ formatDateTime(lastFetchedAt) }}</p>
        </div>

        <div class="flex items-center gap-2">
          <button
            type="button"
            class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="isLoading || isSyncing"
            @click="loadExchangeRates"
          >
            Refresh
          </button>

          <button
            type="button"
            class="rounded-md border border-amber-500/60 px-4 py-2 text-sm font-medium text-amber-300 hover:bg-amber-500/10 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="isLoading || isSyncing"
            @click="syncExchangeRates"
          >
            {{ isSyncing ? 'Updating...' : 'Update Rates Now' }}
          </button>
        </div>
      </header>

      <div class="space-y-4 p-6">
        <p
          v-if="errorMessage"
          class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300"
        >
          {{ errorMessage }}
        </p>

        <p
          v-if="successMessage"
          class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300"
        >
          {{ successMessage }}
        </p>

        <div v-if="isLoading" class="text-sm text-zinc-400">Loading exchange rates...</div>

        <div v-else-if="rates.length === 0" class="text-sm text-zinc-400">No exchange rates available.</div>

        <div v-else class="overflow-x-auto">
          <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
            <thead class="bg-zinc-950/40 text-zinc-300">
              <tr>
                <th class="px-4 py-3 font-medium">Base</th>
                <th class="px-4 py-3 font-medium">Quote</th>
                <th class="px-4 py-3 font-medium">Rate</th>
                <th class="px-4 py-3 font-medium">Fetched At</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-zinc-800 text-zinc-100">
              <tr v-for="item in rates" :key="`${item.base_currency}-${item.quote_currency}`">
                <td class="px-4 py-3 font-medium">{{ item.base_currency }}</td>
                <td class="px-4 py-3">{{ item.quote_currency }}</td>
                <td class="px-4 py-3">{{ item.rate }}</td>
                <td class="px-4 py-3">{{ formatDateTime(item.fetched_at) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </SettingsSectionLayout>
</template>
