<script setup lang="ts">
definePageMeta({
  layout: 'dashboard',
})

type AdminBet = {
  id: number
  provider_id: number
  player_id: number
  currency_id: number | null
  game_id: number | null
  session_id: number | null
  status: string
  is_closed: boolean
  close_reason: string | null
  bet_minor: number
  payout_minor: number
  last_transaction_at: string | null
  created_at: string | null
}

type BetCollectionResponse = {
  data: AdminBet[]
  meta?: {
    next_cursor?: string | null
    prev_cursor?: string | null
  }
  links?: {
    next?: string | null
    prev?: string | null
  }
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const bets = ref<AdminBet[]>([])
const isLoading = ref(false)
const errorMessage = ref('')

const providerId = ref('')
const playerId = ref('')
const status = ref('')
const currencyId = ref('')
const gameId = ref('')
const isClosed = ref('')
const from = ref('')
const to = ref('')

const perPage = ref(20)
const perPageOptions = [10, 20, 50, 100]
const nextCursor = ref<string | null>(null)
const prevCursor = ref<string | null>(null)

const statusOptions = ['open', 'pending_resolution', 'closed', 'inconsistent']

const headers = computed(() => authHeader.value.Authorization
  ? { Authorization: authHeader.value.Authorization }
  : undefined)

const extractCursorFromLink = (link: string | null | undefined): string | null => {
  if (!link) {
    return null
  }

  try {
    const url = new URL(link)
    return url.searchParams.get('cursor')
  } catch {
    return null
  }
}

const loadBets = async (cursor: string | null = null) => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<BetCollectionResponse>('/api/admin/bets', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      query: {
        per_page: perPage.value,
        cursor: cursor ?? undefined,
        provider_id: providerId.value !== '' ? Number(providerId.value) : undefined,
        player_id: playerId.value !== '' ? Number(playerId.value) : undefined,
        status: status.value || undefined,
        currency_id: currencyId.value !== '' ? Number(currencyId.value) : undefined,
        game_id: gameId.value !== '' ? Number(gameId.value) : undefined,
        is_closed: isClosed.value === '' ? undefined : isClosed.value === 'true',
        from: from.value || undefined,
        to: to.value || undefined,
      },
    })

    bets.value = response.data ?? []
    nextCursor.value = response.meta?.next_cursor ?? extractCursorFromLink(response.links?.next)
    prevCursor.value = response.meta?.prev_cursor ?? extractCursorFromLink(response.links?.prev)
  } catch (error) {
    errorMessage.value = 'Failed to load bets. Please make sure you are logged in as admin.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const applyFilters = async () => {
  await loadBets(null)
}

const resetFilters = async () => {
  providerId.value = ''
  playerId.value = ''
  status.value = ''
  currencyId.value = ''
  gameId.value = ''
  isClosed.value = ''
  from.value = ''
  to.value = ''
  await loadBets(null)
}

const goToNextPage = async () => {
  if (!nextCursor.value) {
    return
  }

  await loadBets(nextCursor.value)
}

const goToPrevPage = async () => {
  if (!prevCursor.value) {
    return
  }

  await loadBets(prevCursor.value)
}

const formatDate = (value: string | null) => value ? new Date(value).toLocaleString() : '-'

watch(perPage, async () => {
  await loadBets(null)
})

onMounted(async () => {
  await loadBets()
})
</script>

<template>
  <section class="space-y-6">
    <div>
      <h1 class="text-2xl font-bold tracking-tight text-white">Bets</h1>
      <p class="mt-1 text-sm text-zinc-400">Aggregated betting rounds across providers.</p>
    </div>

    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex flex-wrap items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Bets</h2>

        <div class="flex flex-wrap items-center gap-2">
          <input
            v-model="providerId"
            type="number"
            min="1"
            placeholder="provider id"
            class="w-32 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >

          <input
            v-model="playerId"
            type="number"
            min="1"
            placeholder="player id"
            class="w-28 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >

          <select
            v-model="status"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >
            <option value="">status: all</option>
            <option v-for="option in statusOptions" :key="option" :value="option">
              {{ option }}
            </option>
          </select>

          <input
            v-model="currencyId"
            type="number"
            min="1"
            placeholder="currency id"
            class="w-32 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >

          <input
            v-model="gameId"
            type="number"
            min="1"
            placeholder="game id"
            class="w-32 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >

          <select
            v-model="isClosed"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >
            <option value="">closed: all</option>
            <option value="true">closed</option>
            <option value="false">open</option>
          </select>

          <input
            v-model="from"
            type="date"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >

          <input
            v-model="to"
            type="date"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >

          <button
            type="button"
            class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
            :disabled="isLoading"
            @click="applyFilters"
          >
            Apply
          </button>

          <button
            type="button"
            class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
            :disabled="isLoading"
            @click="resetFilters"
          >
            Reset
          </button>
        </div>
      </header>

      <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
        Loading bets...
      </div>

      <div v-else-if="errorMessage" class="p-6">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>
      </div>

      <div v-else-if="bets.length === 0" class="p-6 text-sm text-zinc-400">
        No bets found.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">ID</th>
              <th class="px-4 py-3 font-medium">Last Tx</th>
              <th class="px-4 py-3 font-medium">Provider ID</th>
              <th class="px-4 py-3 font-medium">Player</th>
              <th class="px-4 py-3 font-medium">Game ID</th>
              <th class="px-4 py-3 font-medium">Currency ID</th>
              <th class="px-4 py-3 font-medium">Session ID</th>
              <th class="px-4 py-3 font-medium">Status</th>
              <th class="px-4 py-3 font-medium">Bet Minor</th>
              <th class="px-4 py-3 font-medium">Payout Minor</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="bet in bets" :key="bet.id" class="hover:bg-zinc-800/40">
              <td class="px-4 py-3 font-mono text-xs text-zinc-300">{{ bet.id }}</td>
              <td class="px-4 py-3">{{ formatDate(bet.last_transaction_at) }}</td>
              <td class="px-4 py-3">{{ bet.provider_id }}</td>
              <td class="px-4 py-3">{{ bet.player_id }}</td>
              <td class="px-4 py-3">{{ bet.game_id ?? '-' }}</td>
              <td class="px-4 py-3">{{ bet.currency_id ?? '-' }}</td>
              <td class="px-4 py-3">{{ bet.session_id ?? '-' }}</td>
              <td class="px-4 py-3">
                <span
                  class="inline-flex rounded-full border px-2 py-0.5 text-xs"
                  :class="bet.is_closed ? 'border-zinc-600 text-zinc-300' : 'border-emerald-500/40 text-emerald-300'"
                >
                  {{ bet.status }}
                </span>
              </td>
              <td class="px-4 py-3">{{ bet.bet_minor }}</td>
              <td class="px-4 py-3">{{ bet.payout_minor }}</td>
            </tr>
          </tbody>
        </table>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-800 p-4">
          <label class="flex items-center gap-2 text-sm text-zinc-300">
            Per page
            <select
              v-model.number="perPage"
              class="rounded-md border border-zinc-700 bg-zinc-950 px-2 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
              :disabled="isLoading"
            >
              <option v-for="option in perPageOptions" :key="option" :value="option">
                {{ option }}
              </option>
            </select>
          </label>

          <div class="flex items-center gap-2">
            <button
              type="button"
              class="rounded-md border border-zinc-700 px-3 py-2 text-sm text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-50"
              :disabled="isLoading || !prevCursor"
              @click="goToPrevPage"
            >
              Previous
            </button>

            <button
              type="button"
              class="rounded-md border border-zinc-700 px-3 py-2 text-sm text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-50"
              :disabled="isLoading || !nextCursor"
              @click="goToNextPage"
            >
              Next
            </button>
          </div>
        </div>
      </div>
    </section>
  </section>
</template>
