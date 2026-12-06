<script setup lang="ts">
type Currency = {
  id: number
  code: string
  name: string
}

type ProviderCurrencyRoute = {
  id: number
  currency_id: number
  provider_currency_code: string
  cpay_currency_id: string | null
  network_code: string
  network_label: string | null
  direction: 'deposit' | 'withdraw' | 'both'
  is_active: boolean
  meta: Record<string, unknown> | null
  currency?: Currency | null
  cpay_currency?: CpayCurrency | null
}

type CpayCurrency = {
  cpay_currency_id: string
  name: string | null
  title: string | null
  node_type: string | null
  currency_type: string | null
}

type RoutesResponse = {
  data: ProviderCurrencyRoute[]
}

type CurrenciesResponse = {
  data: Currency[]
}

type CpayCurrenciesResponse = {
  data: CpayCurrency[]
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const requestHeaders = computed(() => (authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined))

const routes = ref<ProviderCurrencyRoute[]>([])
const currencies = ref<Currency[]>([])
const cpayCurrencies = ref<CpayCurrency[]>([])
const isLoading = ref(false)
const isSaving = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const editingRouteId = ref<number | null>(null)
const currencyId = ref<number | null>(null)
const providerCurrencyCode = ref('')
const cpayCurrencyId = ref<string | null>(null)
const networkCode = ref('')
const networkLabel = ref('')
const direction = ref<'deposit' | 'withdraw' | 'both'>('both')
const isActive = ref(true)

const resetForm = () => {
  editingRouteId.value = null
  currencyId.value = currencies.value[0]?.id ?? null
  providerCurrencyCode.value = ''
  cpayCurrencyId.value = null
  networkCode.value = ''
  networkLabel.value = ''
  direction.value = 'both'
  isActive.value = true
}

const applyRoute = (route: ProviderCurrencyRoute) => {
  editingRouteId.value = route.id
  currencyId.value = route.currency_id
  providerCurrencyCode.value = route.provider_currency_code
  cpayCurrencyId.value = route.cpay_currency_id
  networkCode.value = route.network_code
  networkLabel.value = route.network_label ?? ''
  direction.value = route.direction
  isActive.value = route.is_active
}

const loadCurrencies = async () => {
  const response = await $fetch<CurrenciesResponse>('/api/admin/currencies', {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    headers: requestHeaders.value,
    query: {
      per_page: 100,
    },
  })

  currencies.value = response.data ?? []

  if (!currencyId.value && currencies.value.length > 0) {
    currencyId.value = currencies.value[0].id
  }
}

const loadCpayCurrencies = async () => {
  const response = await $fetch<CpayCurrenciesResponse>('/api/admin/providers/cpay/currencies', {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    headers: requestHeaders.value,
  })

  cpayCurrencies.value = response.data ?? []

  if (cpayCurrencyId.value && !cpayCurrencies.value.some(currency => currency.cpay_currency_id === cpayCurrencyId.value)) {
    cpayCurrencyId.value = null
  }
}

const loadRoutes = async () => {
  const response = await $fetch<RoutesResponse>('/api/admin/currency-routes', {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    headers: requestHeaders.value,
    query: {
      per_page: 200,
      provider_slug: 'cpay',
    },
  })

  routes.value = response.data ?? []
}

const refreshData = async () => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    await Promise.all([loadCurrencies(), loadRoutes(), loadCpayCurrencies()])
  } catch (error) {
    errorMessage.value = 'Failed to load CPAY route mappings.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const saveRoute = async () => {
  if (!currencyId.value) {
    errorMessage.value = 'Please select a currency.'
    return
  }

  isSaving.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const payload = {
      currency_id: currencyId.value,
      provider_currency_code: providerCurrencyCode.value.trim(),
      cpay_currency_id: cpayCurrencyId.value,
      network_code: networkCode.value.trim(),
      network_label: networkLabel.value.trim() === '' ? null : networkLabel.value.trim(),
      direction: direction.value,
      is_active: isActive.value,
      meta: {
        source: 'admin',
      },
    }

    if (editingRouteId.value) {
      await $fetch(`/api/admin/currency-routes/${editingRouteId.value}`, {
        method: 'PUT',
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        headers: requestHeaders.value,
        body: payload,
      })

      successMessage.value = 'Route updated successfully.'
    } else {
      await $fetch('/api/admin/currency-routes', {
        method: 'POST',
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        headers: requestHeaders.value,
        body: {
          ...payload,
          provider_slug: 'cpay',
        },
      })

      successMessage.value = 'Route created successfully.'
    }

    await loadRoutes()
    resetForm()
  } catch (error) {
    errorMessage.value = 'Failed to save CPAY route.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

const deleteRoute = async (routeId: number) => {
  if (!window.confirm('Delete this CPAY route mapping?')) {
    return
  }

  isSaving.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    await $fetch(`/api/admin/currency-routes/${routeId}`, {
      method: 'DELETE',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
    })

    successMessage.value = 'Route deleted successfully.'

    if (editingRouteId.value === routeId) {
      resetForm()
    }

    await loadRoutes()
  } catch (error) {
    errorMessage.value = 'Failed to delete CPAY route.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

onMounted(async () => {
  await refreshData()
  resetForm()
})

const cpayCurrencyLabel = (currency: CpayCurrency) => {
  const parts = [currency.name, currency.title, currency.node_type]
    .filter(value => value && value.trim() !== '')

  return parts.join(' / ') || currency.cpay_currency_id
}
</script>

<template>
  <div class="space-y-4">
    <div class="flex justify-end">
      <button
        type="button"
        class="rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-60"
        :disabled="isLoading || isSaving"
        @click="refreshData"
      >
        Refresh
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

    <section class="space-y-4 rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
      <div class="flex items-center justify-between gap-4">
        <h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-300">
          {{ editingRouteId ? 'Edit route' : 'Create route' }}
        </h3>

        <button
          v-if="editingRouteId"
          type="button"
          class="rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-300 hover:bg-zinc-800"
          @click="resetForm"
        >
          Cancel edit
        </button>
      </div>

      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div class="space-y-2">
          <label class="text-sm font-medium text-zinc-300" for="cpay-route-currency">Currency</label>
          <select
            id="cpay-route-currency"
            v-model="currencyId"
            class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
          >
            <option v-for="currency in currencies" :key="currency.id" :value="currency.id">
              {{ currency.code }} - {{ currency.name }}
            </option>
          </select>
        </div>

        <div class="space-y-2">
          <label class="text-sm font-medium text-zinc-300" for="cpay-route-provider-code">Provider currency code</label>
          <input
            id="cpay-route-provider-code"
            v-model="providerCurrencyCode"
            type="text"
            class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
          >
        </div>

        <div class="space-y-2 md:col-span-2">
          <label class="text-sm font-medium text-zinc-300" for="cpay-route-cpay-currency">CPAY currency</label>
          <select
            id="cpay-route-cpay-currency"
            v-model="cpayCurrencyId"
            class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
          >
            <option :value="null">Select CPAY currency</option>
            <option v-for="currency in cpayCurrencies" :key="currency.cpay_currency_id" :value="currency.cpay_currency_id">
              {{ cpayCurrencyLabel(currency) }}
            </option>
          </select>
          <p class="text-xs text-zinc-500">
            Used as the CPAY `currencyToken` for withdrawals and as the preferred currency match for deposit address creation.
          </p>
        </div>

        <div class="space-y-2">
          <label class="text-sm font-medium text-zinc-300" for="cpay-route-network-code">Network code</label>
          <input
            id="cpay-route-network-code"
            v-model="networkCode"
            type="text"
            class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
          >
        </div>

        <div class="space-y-2">
          <label class="text-sm font-medium text-zinc-300" for="cpay-route-network-label">Network label</label>
          <input
            id="cpay-route-network-label"
            v-model="networkLabel"
            type="text"
            class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
          >
        </div>

        <div class="space-y-2">
          <label class="text-sm font-medium text-zinc-300" for="cpay-route-direction">Direction</label>
          <select
            id="cpay-route-direction"
            v-model="direction"
            class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
          >
            <option value="both">both</option>
            <option value="deposit">deposit</option>
            <option value="withdraw">withdraw</option>
          </select>
        </div>

        <div class="flex items-center justify-between rounded-md border border-zinc-800 bg-zinc-900 px-4 py-3">
          <div>
            <p class="text-sm font-medium text-zinc-200">Route enabled</p>
            <p class="text-xs text-zinc-500">Controls whether this mapping can be used later.</p>
          </div>
          <input
            v-model="isActive"
            type="checkbox"
            class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500"
          >
        </div>
      </div>

      <div class="flex justify-end">
        <button
          type="button"
          class="rounded-md bg-amber-500 px-4 py-2 text-sm font-medium text-white hover:bg-amber-600 disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="isSaving || isLoading"
          @click="saveRoute"
        >
          {{ isSaving ? 'Saving...' : editingRouteId ? 'Update route' : 'Create route' }}
        </button>
      </div>
    </section>

    <section class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
      <h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-300">Current routes</h3>

      <div v-if="isLoading" class="mt-3 rounded-md border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs text-zinc-400">
        Loading routes...
      </div>

      <div v-else-if="routes.length === 0" class="mt-3 rounded-md border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs text-zinc-400">
        No CPAY route mappings found.
      </div>

      <div v-else class="mt-3 overflow-x-auto rounded-md border border-zinc-800">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-900/60 text-zinc-300">
            <tr>
              <th class="px-3 py-2 font-medium">Currency</th>
              <th class="px-3 py-2 font-medium">Provider code</th>
              <th class="px-3 py-2 font-medium">CPAY currency</th>
              <th class="px-3 py-2 font-medium">Network</th>
              <th class="px-3 py-2 font-medium">Label</th>
              <th class="px-3 py-2 font-medium">Direction</th>
              <th class="px-3 py-2 font-medium">Active</th>
              <th class="px-3 py-2 font-medium">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="route in routes" :key="route.id" class="bg-zinc-950/20">
              <td class="px-3 py-2">{{ route.currency?.code ?? route.currency_id }}</td>
              <td class="px-3 py-2">{{ route.provider_currency_code }}</td>
              <td class="px-3 py-2">
                <div class="text-zinc-100">{{ route.cpay_currency?.name ?? route.cpay_currency_id ?? '-' }}</div>
                <div class="text-xs text-zinc-500">{{ route.cpay_currency?.node_type ?? route.cpay_currency?.title ?? '' }}</div>
              </td>
              <td class="px-3 py-2">{{ route.network_code }}</td>
              <td class="px-3 py-2">{{ route.network_label ?? '-' }}</td>
              <td class="px-3 py-2">{{ route.direction }}</td>
              <td class="px-3 py-2">{{ route.is_active ? 'Yes' : 'No' }}</td>
              <td class="px-3 py-2">
                <div class="flex gap-2">
                  <button
                    type="button"
                    class="rounded-md border border-zinc-700 px-2 py-1 text-xs text-zinc-300 hover:bg-zinc-800"
                    @click="applyRoute(route)"
                  >
                    Edit
                  </button>
                  <button
                    type="button"
                    class="rounded-md border border-rose-500/40 px-2 py-1 text-xs text-rose-300 hover:bg-rose-500/10"
                    @click="deleteRoute(route.id)"
                  >
                    Delete
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
