<script setup lang="ts">
type Currency = {
  id: number
  code: string
  name: string
  is_default?: boolean
  is_enabled?: boolean
}

type Game = {
  id: number
  name: string
  currency_ids?: number[]
  currencies?: Currency[]
}

type CurrencyCollectionResponse = {
  data: Currency[]
}

type GameResponse = {
  data: Game
}

const route = useRoute()
const gameId = computed(() => Number(route.params.id))

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const requestHeaders = computed(() => (authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined))

const game = ref<Game | null>(null)
const allCurrencies = ref<Currency[]>([])
const selectedCurrencyIds = ref<number[]>([])
const isLoading = ref(false)
const isSaving = ref(false)
const successMessage = ref('')
const errorMessage = ref('')

const currentCurrencyIds = computed(() => {
  if (!game.value) {
    return []
  }

  if (Array.isArray(game.value.currency_ids) && game.value.currency_ids.length > 0) {
    return game.value.currency_ids
  }

  return (game.value.currencies ?? []).map(currency => currency.id)
})

const isDirty = computed(() => {
  const next = [...new Set(selectedCurrencyIds.value)].sort((a, b) => a - b)
  const current = [...new Set(currentCurrencyIds.value)].sort((a, b) => a - b)

  return next.length !== current.length || next.some((id, index) => id !== current[index])
})

const loadGame = async () => {
  const response = await $fetch<GameResponse>(`/api/admin/games/${gameId.value}`, {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    headers: requestHeaders.value,
  })

  game.value = (response as GameResponse).data ?? (response as unknown as Game)
}

const loadAllCurrencies = async () => {
  const response = await $fetch<CurrencyCollectionResponse>('/api/admin/currencies', {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    headers: requestHeaders.value,
    query: {
      per_page: 100,
    },
  })

  allCurrencies.value = response.data ?? []
}

const applySelectionFromGame = () => {
  selectedCurrencyIds.value = [...new Set(currentCurrencyIds.value)]
}

const loadGameCurrencies = async () => {
  if (!Number.isFinite(gameId.value) || gameId.value <= 0) {
    errorMessage.value = 'Invalid game id.'
    return
  }

  isLoading.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    await Promise.all([
      loadGame(),
      loadAllCurrencies(),
    ])

    if (!game.value) {
      errorMessage.value = 'Game not found.'
      return
    }

    applySelectionFromGame()
  } catch (error) {
    errorMessage.value = 'Failed to load game currencies.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const toggleCurrency = (currencyId: number, checked: boolean) => {
  const next = new Set(selectedCurrencyIds.value)

  if (checked) {
    next.add(currencyId)
  } else {
    next.delete(currencyId)
  }

  selectedCurrencyIds.value = [...next]
}

const saveCurrencies = async () => {
  if (!game.value || isSaving.value || !isDirty.value) {
    return
  }

  isSaving.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const response = await $fetch<GameResponse>(`/api/admin/games/${gameId.value}`, {
      method: 'PUT',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
      body: {
        currency_ids: [...new Set(selectedCurrencyIds.value)],
      },
    })

    game.value = (response as GameResponse).data ?? (response as unknown as Game)
    applySelectionFromGame()
    successMessage.value = 'Game currencies updated successfully.'
  } catch (error: any) {
    const apiMessage = error?.data?.message
    errorMessage.value = typeof apiMessage === 'string' && apiMessage.length > 0
      ? apiMessage
      : 'Failed to update game currencies.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

watch(
  () => [gameId.value, authHeader.value.Authorization],
  async () => {
    if (!authHeader.value.Authorization) {
      return
    }

    await loadGameCurrencies()
  },
  { immediate: true },
)
</script>

<template>
  <section class="rounded-xl border border-zinc-800 bg-zinc-900">
    <header class="flex items-center justify-between gap-4 border-b border-zinc-800 p-6">
      <h3 class="text-base font-semibold text-white">Currencies</h3>

      <div class="flex items-center gap-2">
        <button
          type="button"
          class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
          :disabled="isLoading || isSaving"
          @click="loadGameCurrencies"
        >
          Refresh
        </button>

        <button
          type="button"
          class="rounded-md border border-amber-500/60 px-4 py-2 text-sm font-medium text-amber-300 hover:bg-amber-500/10 disabled:cursor-not-allowed disabled:opacity-50"
          :disabled="isLoading || isSaving || !isDirty"
          @click="saveCurrencies"
        >
          {{ isSaving ? 'Saving...' : 'Save' }}
        </button>
      </div>
    </header>

    <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
      Loading currencies...
    </div>

    <div v-else class="space-y-4 p-6">
      <p
        v-if="successMessage"
        class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300"
      >
        {{ successMessage }}
      </p>

      <p
        v-if="errorMessage"
        class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300"
      >
        {{ errorMessage }}
      </p>

      <div v-if="!game" class="text-sm text-zinc-400">
        Game not found.
      </div>

      <div v-else-if="allCurrencies.length === 0" class="text-sm text-zinc-400">
        No currencies available.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">Assigned</th>
              <th class="px-4 py-3 font-medium">ID</th>
              <th class="px-4 py-3 font-medium">Code</th>
              <th class="px-4 py-3 font-medium">Name</th>
              <th class="px-4 py-3 font-medium">Status</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="currency in allCurrencies" :key="currency.id" class="hover:bg-zinc-800/40">
              <td class="px-4 py-3">
                <input
                  type="checkbox"
                  class="h-4 w-4 rounded border-zinc-600 bg-zinc-900 text-amber-500 focus:ring-amber-500"
                  :checked="selectedCurrencyIds.includes(currency.id)"
                  :disabled="isSaving"
                  @change="event => toggleCurrency(currency.id, (event.target as HTMLInputElement).checked)"
                >
              </td>
              <td class="px-4 py-3">{{ currency.id }}</td>
              <td class="px-4 py-3 font-medium">{{ currency.code }}</td>
              <td class="px-4 py-3">{{ currency.name }}</td>
              <td class="px-4 py-3">
                <span
                  class="rounded px-2 py-1 text-xs"
                  :class="currency.is_enabled ? 'bg-emerald-500/20 text-emerald-300' : 'bg-zinc-700/40 text-zinc-300'"
                >
                  {{ currency.is_enabled ? 'Enabled' : 'Disabled' }}
                </span>
                <span
                  v-if="currency.is_default"
                  class="ml-2 rounded bg-amber-500/20 px-2 py-1 text-xs text-amber-300"
                >
                  Default
                </span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <p class="text-xs text-zinc-500">
        Selected: {{ selectedCurrencyIds.length }}
      </p>
    </div>
  </section>
</template>
