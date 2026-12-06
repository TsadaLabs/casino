<script setup lang="ts">
type CpayCurrency = {
  id: number
  cpay_currency_id: string
  name: string | null
  title: string | null
  node_type: string | null
  currency_type: string | null
  decimals: number | null
  replenish_minimum_value: string | null
  support_swap: boolean
  support_multisend: boolean
  support_recurring_payment: boolean
  is_in_checkout: boolean
  last_synced_at: string | null
}

type CpayCurrenciesResponse = {
  data: CpayCurrency[]
  meta?: {
    summary?: {
      synced_count?: number
      deleted_count?: number
    }
  }
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const requestHeaders = computed(() => (authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined))

const currencies = ref<CpayCurrency[]>([])
const isLoading = ref(false)
const isRefreshing = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const formatDateTime = (value: string | null) => {
  if (!value) {
    return 'Never'
  }

  return new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(new Date(value))
}

const loadCurrencies = async () => {
  const response = await $fetch<CpayCurrenciesResponse>('/api/admin/providers/cpay/currencies', {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    headers: requestHeaders.value,
  })

  currencies.value = response.data ?? []
}

const refreshData = async () => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    await loadCurrencies()
  } catch (error) {
    errorMessage.value = 'Failed to load stored CPAY currencies.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const refreshCurrencies = async () => {
  isRefreshing.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const response = await $fetch<CpayCurrenciesResponse>('/api/admin/providers/cpay/currencies/refresh', {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
    })

    currencies.value = response.data ?? []

    const syncedCount = response.meta?.summary?.synced_count ?? 0
    const deletedCount = response.meta?.summary?.deleted_count ?? 0
    successMessage.value = `Refresh finished. Synced ${syncedCount} currencies and removed ${deletedCount}.`
  } catch (error) {
    errorMessage.value = 'Failed to refresh CPAY currencies.'
    console.error(error)
  } finally {
    isRefreshing.value = false
  }
}

onMounted(async () => {
  await refreshData()
})
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap justify-end gap-2">
      <button
        type="button"
        class="rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-60"
        :disabled="isLoading || isRefreshing"
        @click="refreshData"
      >
        Reload
      </button>

      <button
        type="button"
        class="rounded-md bg-amber-500 px-3 py-1.5 text-xs font-medium text-white hover:bg-amber-600 disabled:cursor-not-allowed disabled:opacity-60"
        :disabled="isLoading || isRefreshing"
        @click="refreshCurrencies"
      >
        {{ isRefreshing ? 'Refreshing...' : 'Refresh Currencies' }}
      </button>
    </div>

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

    <section class="overflow-hidden rounded-lg border border-zinc-800 bg-zinc-950/40">
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-900/80 text-xs uppercase tracking-wide text-zinc-400">
            <tr>
              <th class="px-4 py-3 font-medium">Currency</th>
              <th class="px-4 py-3 font-medium">Node</th>
              <th class="px-4 py-3 font-medium">Type</th>
              <th class="px-4 py-3 font-medium">Decimals</th>
              <th class="px-4 py-3 font-medium">Minimum</th>
              <th class="px-4 py-3 font-medium">Flags</th>
              <th class="px-4 py-3 font-medium">Last Synced</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-200">
            <tr v-if="isLoading">
              <td colspan="7" class="px-4 py-6 text-center text-sm text-zinc-400">
                Loading CPAY currencies...
              </td>
            </tr>
            <tr v-else-if="currencies.length === 0">
              <td colspan="7" class="px-4 py-6 text-center text-sm text-zinc-400">
                No stored CPAY currencies yet. Refresh to fetch them from CPAY.
              </td>
            </tr>
            <tr v-for="currency in currencies" :key="currency.id">
              <td class="px-4 py-3">
                <div class="font-medium text-white">{{ currency.name || 'N/A' }}</div>
                <div class="text-xs text-zinc-500">{{ currency.title || currency.cpay_currency_id }}</div>
              </td>
              <td class="px-4 py-3 text-zinc-300">{{ currency.node_type || 'N/A' }}</td>
              <td class="px-4 py-3 text-zinc-300">{{ currency.currency_type || 'N/A' }}</td>
              <td class="px-4 py-3 text-zinc-300">{{ currency.decimals ?? 'N/A' }}</td>
              <td class="px-4 py-3 text-zinc-300">{{ currency.replenish_minimum_value || 'N/A' }}</td>
              <td class="px-4 py-3">
                <div class="flex flex-wrap gap-2 text-xs">
                  <span v-if="currency.is_in_checkout" class="rounded-full bg-emerald-500/15 px-2 py-1 text-emerald-300">Checkout</span>
                  <span v-if="currency.support_swap" class="rounded-full bg-sky-500/15 px-2 py-1 text-sky-300">Swap</span>
                  <span v-if="currency.support_multisend" class="rounded-full bg-violet-500/15 px-2 py-1 text-violet-300">Multisend</span>
                  <span v-if="currency.support_recurring_payment" class="rounded-full bg-amber-500/15 px-2 py-1 text-amber-300">Recurring</span>
                </div>
              </td>
              <td class="px-4 py-3 text-zinc-400">{{ formatDateTime(currency.last_synced_at) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
