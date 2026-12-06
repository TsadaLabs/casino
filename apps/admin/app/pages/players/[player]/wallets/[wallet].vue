<script setup lang="ts">
definePageMeta({
  layout: 'dashboard',
})

type LedgerCurrency = {
  id: number
  code: string
  name: string
  symbol: string | null
  precision: number
} | null

type LedgerEntry = {
  id: number
  wallet_id: number
  transaction_id: number | null
  user_bonus_id: number | null
  direction: 'credit' | 'debit'
  entry_type: string | null
  reference_type: string | null
  reference_id: number | null
  amount_minor: number
  balance_before_minor: number
  balance_after_minor: number
  currency_id: number | null
  meta: Record<string, unknown> | null
  currency: LedgerCurrency
  created_at: string | null
  updated_at: string | null
}

type LedgerCollectionResponse = {
  data: LedgerEntry[]
  meta?: {
    next_cursor?: string | null
    prev_cursor?: string | null
  }
  links?: {
    next?: string | null
    prev?: string | null
  }
}

const route = useRoute()
const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const playerId = computed(() => String(route.params.player ?? ''))
const walletId = computed(() => String(route.params.wallet ?? ''))

const entries = ref<LedgerEntry[]>([])
const isLoading = ref(false)
const errorMessage = ref('')

const direction = ref('')
const from = ref('')
const to = ref('')

const perPage = ref(20)
const perPageOptions = [10, 20, 50, 100]
const nextCursor = ref<string | null>(null)
const prevCursor = ref<string | null>(null)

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

const loadEntries = async (cursor: string | null = null) => {
  if (!playerId.value || !walletId.value) {
    errorMessage.value = 'Player id or wallet id is missing.'
    return
  }

  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<LedgerCollectionResponse>(`/api/admin/players/${playerId.value}/wallets/${walletId.value}/ledger-entries`, {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      query: {
        per_page: perPage.value,
        cursor: cursor ?? undefined,
        direction: direction.value || undefined,
        from: from.value || undefined,
        to: to.value || undefined,
      },
    })

    entries.value = response.data ?? []
    nextCursor.value = response.meta?.next_cursor ?? extractCursorFromLink(response.links?.next)
    prevCursor.value = response.meta?.prev_cursor ?? extractCursorFromLink(response.links?.prev)
  } catch (error: any) {
    if (error?.statusCode === 404) {
      errorMessage.value = 'Wallet not found for this player.'
    } else {
      errorMessage.value = 'Failed to load wallet ledger entries.'
    }

    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const applyFilters = async () => {
  await loadEntries(null)
}

const resetFilters = async () => {
  direction.value = ''
  from.value = ''
  to.value = ''
  await loadEntries(null)
}

const goToNextPage = async () => {
  if (!nextCursor.value) {
    return
  }

  await loadEntries(nextCursor.value)
}

const goToPrevPage = async () => {
  if (!prevCursor.value) {
    return
  }

  await loadEntries(prevCursor.value)
}

const formatDate = (value: string | null) => value ? new Date(value).toLocaleString() : '-'

watch(perPage, async () => {
  await loadEntries(null)
})

onMounted(async () => {
  await loadEntries()
})
</script>

<template>
  <section class="space-y-6">
    <div class="flex items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold tracking-tight text-white">Wallet Ledger Entries</h1>
        <p class="mt-1 text-sm text-zinc-400">Player #{{ playerId }}, Wallet #{{ walletId }}</p>
      </div>

      <NuxtLink
        :to="`/players/${playerId}/wallets`"
        class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
      >
        Back to wallets
      </NuxtLink>
    </div>

    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex flex-wrap items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Ledger entries</h2>

        <div class="flex flex-wrap items-center gap-2">
          <select
            v-model="direction"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >
            <option value="">direction: all</option>
            <option value="credit">credit</option>
            <option value="debit">debit</option>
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
        Loading ledger entries...
      </div>

      <div v-else-if="errorMessage" class="p-6">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>
      </div>

      <div v-else-if="entries.length === 0" class="p-6 text-sm text-zinc-400">
        No ledger entries found.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">ID</th>
              <th class="px-4 py-3 font-medium">Created At</th>
              <th class="px-4 py-3 font-medium">Direction</th>
              <th class="px-4 py-3 font-medium">Amount Minor</th>
              <th class="px-4 py-3 font-medium">Before</th>
              <th class="px-4 py-3 font-medium">After</th>
              <th class="px-4 py-3 font-medium">Transaction ID</th>
              <th class="px-4 py-3 font-medium">Currency</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="entry in entries" :key="entry.id" class="hover:bg-zinc-800/40">
              <td class="px-4 py-3 font-mono text-xs text-zinc-300">{{ entry.id }}</td>
              <td class="px-4 py-3">{{ formatDate(entry.created_at) }}</td>
              <td class="px-4 py-3">
                <span
                  class="inline-flex rounded-full border px-2 py-0.5 text-xs"
                  :class="entry.direction === 'credit' ? 'border-emerald-500/40 text-emerald-300' : 'border-amber-500/40 text-amber-300'"
                >
                  {{ entry.direction }}
                </span>
              </td>
              <td class="px-4 py-3">{{ entry.amount_minor }}</td>
              <td class="px-4 py-3">{{ entry.balance_before_minor }}</td>
              <td class="px-4 py-3">{{ entry.balance_after_minor }}</td>
              <td class="px-4 py-3">{{ entry.transaction_id ?? '-' }}</td>
              <td class="px-4 py-3">{{ entry.currency?.code ?? entry.currency_id ?? '-' }}</td>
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
