<script setup lang="ts">
import SettingsSectionLayout from '~/components/admin/SettingsSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type Currency = {
  id: number
  code: string
  name: string
  symbol: string | null
  precision: number
  is_default: boolean
  is_enabled: boolean
  sort_order: number
}

type CurrencyCollectionResponse = {
  data: Currency[]
}

type CurrencyResponse = {
  data: Currency
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const currencies = ref<Currency[]>([])
const isLoading = ref(false)
const isSaving = ref(false)
const errorMessage = ref('')
const successMessage = ref('')
const editingCurrencyId = ref<number | null>(null)

const currencyForm = reactive({
  code: '',
  name: '',
  symbol: '',
  precision: 8,
  is_default: false,
  is_enabled: true,
  sort_order: 0,
})

const resetCurrencyForm = () => {
  editingCurrencyId.value = null
  currencyForm.code = ''
  currencyForm.name = ''
  currencyForm.symbol = ''
  currencyForm.precision = 8
  currencyForm.is_default = false
  currencyForm.is_enabled = true
  currencyForm.sort_order = 0
}

const apiFetch = <T>(path: string, options: any = {}) => {
  return $fetch<T>(path, {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    headers: {
      ...authHeader.value,
    },
    ...options,
  })
}

const loadCurrencies = async () => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await apiFetch<CurrencyCollectionResponse>('/api/admin/currencies', {
      query: {
        per_page: 100,
      },
    })

    currencies.value = response.data ?? []
  } catch (error) {
    errorMessage.value = 'Failed to load currencies. Please make sure you are logged in as admin.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const saveCurrency = async () => {
  if (!currencyForm.code.trim() || !currencyForm.name.trim()) {
    errorMessage.value = 'Code and name are required.'
    return
  }

  isSaving.value = true
  errorMessage.value = ''
  successMessage.value = ''

  const payload = {
    code: currencyForm.code.trim().toUpperCase(),
    name: currencyForm.name.trim(),
    symbol: currencyForm.symbol.trim() || null,
    precision: Number(currencyForm.precision),
    is_default: currencyForm.is_default,
    is_enabled: currencyForm.is_enabled,
    sort_order: Number(currencyForm.sort_order),
  }

  try {
    if (editingCurrencyId.value) {
      await apiFetch<CurrencyResponse>(`/api/admin/currencies/${editingCurrencyId.value}`, {
        method: 'PUT',
        body: payload,
      })
      successMessage.value = 'Currency updated successfully.'
    } else {
      await apiFetch<CurrencyResponse>('/api/admin/currencies', {
        method: 'POST',
        body: payload,
      })
      successMessage.value = 'Currency created successfully.'
    }

    await loadCurrencies()
    resetCurrencyForm()
  } catch (error: any) {
    const apiMessage = error?.data?.message
    errorMessage.value = typeof apiMessage === 'string' && apiMessage.length > 0
      ? apiMessage
      : 'Failed to save currency.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

const editCurrency = (currency: Currency) => {
  editingCurrencyId.value = currency.id
  currencyForm.code = currency.code
  currencyForm.name = currency.name
  currencyForm.symbol = currency.symbol ?? ''
  currencyForm.precision = currency.precision
  currencyForm.is_default = currency.is_default
  currencyForm.is_enabled = currency.is_enabled
  currencyForm.sort_order = currency.sort_order
}

onMounted(async () => {
  await loadCurrencies()
})
</script>

<template>
  <SettingsSectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <div class="space-y-1">
          <h2 class="text-lg font-semibold text-white">Currencies</h2>
          <p class="text-sm text-zinc-400">Manage currencies from admin API resource</p>
        </div>

        <button
          type="button"
          class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
          :disabled="isLoading || isSaving"
          @click="loadCurrencies"
        >
          Refresh
        </button>
      </header>

      <div class="space-y-4 border-b border-zinc-800 p-6">
        <h3 class="text-base font-semibold text-white">
          {{ editingCurrencyId ? `Edit Currency #${editingCurrencyId}` : 'Create Currency' }}
        </h3>

        <form class="grid grid-cols-1 gap-4 md:grid-cols-2" @submit.prevent="saveCurrency">
          <label class="space-y-1 text-sm text-zinc-300">
            <span>Code</span>
            <input
              v-model="currencyForm.code"
              type="text"
              maxlength="10"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
              placeholder="USD"
              required
            >
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Name</span>
            <input
              v-model="currencyForm.name"
              type="text"
              maxlength="255"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
              placeholder="US Dollar"
              required
            >
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Symbol</span>
            <input
              v-model="currencyForm.symbol"
              type="text"
              maxlength="20"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
              placeholder="$"
            >
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Precision</span>
            <input
              v-model.number="currencyForm.precision"
              type="number"
              min="0"
              max="18"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            >
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Sort Order</span>
            <input
              v-model.number="currencyForm.sort_order"
              type="number"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            >
          </label>

          <div class="flex items-center gap-6 self-end pb-2">
            <label class="inline-flex items-center gap-2 text-sm text-zinc-300">
              <input v-model="currencyForm.is_enabled" type="checkbox" class="h-4 w-4 rounded border-zinc-600 bg-zinc-950 text-amber-500 focus:ring-amber-500">
              <span>Enabled</span>
            </label>
            <label class="inline-flex items-center gap-2 text-sm text-zinc-300">
              <input v-model="currencyForm.is_default" type="checkbox" class="h-4 w-4 rounded border-zinc-600 bg-zinc-950 text-amber-500 focus:ring-amber-500">
              <span>Default</span>
            </label>
          </div>

          <div class="md:col-span-2 flex items-center gap-2">
            <button
              type="submit"
              class="rounded-md border border-amber-500/60 px-4 py-2 text-sm font-medium text-amber-300 hover:bg-amber-500/10 disabled:cursor-not-allowed disabled:opacity-50"
              :disabled="isSaving"
            >
              {{ isSaving ? 'Saving...' : (editingCurrencyId ? 'Update Currency' : 'Create Currency') }}
            </button>

            <button
              v-if="editingCurrencyId"
              type="button"
              class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
              :disabled="isSaving"
              @click="resetCurrencyForm"
            >
              Cancel
            </button>
          </div>
        </form>
      </div>

      <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
        Loading currencies...
      </div>

      <div v-else class="space-y-4 p-6">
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

        <div v-if="currencies.length === 0" class="text-sm text-zinc-400">
          No currencies found.
        </div>

        <div v-if="currencies.length > 0" class="overflow-x-auto">
          <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
            <thead class="bg-zinc-950/40 text-zinc-300">
              <tr>
                <th class="px-4 py-3 font-medium">ID</th>
                <th class="px-4 py-3 font-medium">Code</th>
                <th class="px-4 py-3 font-medium">Name</th>
                <th class="px-4 py-3 font-medium">Symbol</th>
                <th class="px-4 py-3 font-medium">Precision</th>
                <th class="px-4 py-3 font-medium">Default</th>
                <th class="px-4 py-3 font-medium">Enabled</th>
                <th class="px-4 py-3 font-medium">Sort Order</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-zinc-800 text-zinc-100">
              <tr
                v-for="currency in currencies"
                :key="currency.id"
                class="cursor-pointer hover:bg-zinc-800/40"
                :class="editingCurrencyId === currency.id ? 'bg-zinc-800/50' : ''"
                @click="editCurrency(currency)"
              >
                <td class="px-4 py-3">{{ currency.id }}</td>
                <td class="px-4 py-3 font-medium">{{ currency.code }}</td>
                <td class="px-4 py-3">{{ currency.name }}</td>
                <td class="px-4 py-3">{{ currency.symbol || '-' }}</td>
                <td class="px-4 py-3">{{ currency.precision }}</td>
                <td class="px-4 py-3">
                  <span
                    class="rounded px-2 py-1 text-xs"
                    :class="currency.is_default ? 'bg-emerald-500/20 text-emerald-300' : 'bg-zinc-700/40 text-zinc-300'"
                  >
                    {{ currency.is_default ? 'Yes' : 'No' }}
                  </span>
                </td>
                <td class="px-4 py-3">
                  <span
                    class="rounded px-2 py-1 text-xs"
                    :class="currency.is_enabled ? 'bg-emerald-500/20 text-emerald-300' : 'bg-zinc-700/40 text-zinc-300'"
                  >
                    {{ currency.is_enabled ? 'Yes' : 'No' }}
                  </span>
                </td>
                <td class="px-4 py-3">{{ currency.sort_order }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </SettingsSectionLayout>
</template>
