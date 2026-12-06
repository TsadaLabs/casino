<script setup lang="ts">
definePageMeta({
  layout: 'dashboard',
})

type AdminTransaction = {
  id: number
  user_id: number | null
  wallet_id: number | null
  currency_id: number | null
  transaction_scope: string
  type: string
  status: string
  amount: number
  idempotency_key: string | null
  meta: Record<string, unknown> | null
  user: {
    id: number
    email: string
  } | null
  wallet: {
    id: number
    user_id: number
    currency_id: number
    type: string
    balance_minor: number
  } | null
  currency: {
    id: number
    code: string
    name: string
    symbol: string | null
  } | null
  ledger_entry: {
    id: number
    direction: string
    amount_minor: number
    balance_before_minor: number
    balance_after_minor: number
  } | null
  created_at: string | null
  updated_at: string | null
}

type TransactionCollectionResponse = {
  data: AdminTransaction[]
  meta?: {
    next_cursor?: string | null
    prev_cursor?: string | null
    filters?: {
      transaction_scope_options?: string[]
      type_options?: string[]
      status_options?: string[]
    }
  }
  links?: {
    next?: string | null
    prev?: string | null
  }
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const transactions = ref<AdminTransaction[]>([])
const isLoading = ref(false)
const errorMessage = ref('')

const search = ref('')
const transactionScope = ref('')
const type = ref('')
const status = ref('')
const userId = ref('')
const walletId = ref('')
const currencyId = ref('')
const from = ref('')
const to = ref('')

const perPage = ref(20)
const perPageOptions = [10, 20, 50, 100]
const nextCursor = ref<string | null>(null)
const prevCursor = ref<string | null>(null)

const transactionScopeOptions = ref<string[]>([])
const typeOptions = ref<string[]>([])
const statusOptions = ref<string[]>([])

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

const loadTransactions = async (cursor: string | null = null) => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<TransactionCollectionResponse>('/api/admin/transactions', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      query: {
        per_page: perPage.value,
        cursor: cursor ?? undefined,
        search: search.value.trim() || undefined,
        transaction_scope: transactionScope.value || undefined,
        type: type.value || undefined,
        status: status.value || undefined,
        user_id: userId.value !== '' ? Number(userId.value) : undefined,
        wallet_id: walletId.value !== '' ? Number(walletId.value) : undefined,
        currency_id: currencyId.value !== '' ? Number(currencyId.value) : undefined,
        from: from.value || undefined,
        to: to.value || undefined,
      },
    })

    transactions.value = response.data ?? []
    nextCursor.value = response.meta?.next_cursor ?? extractCursorFromLink(response.links?.next)
    prevCursor.value = response.meta?.prev_cursor ?? extractCursorFromLink(response.links?.prev)
    transactionScopeOptions.value = response.meta?.filters?.transaction_scope_options ?? []
    typeOptions.value = response.meta?.filters?.type_options ?? []
    statusOptions.value = response.meta?.filters?.status_options ?? []
  } catch (error) {
    errorMessage.value = 'Failed to load transactions. Please make sure you are logged in as admin.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const applyFilters = async () => {
  await loadTransactions(null)
}

const resetFilters = async () => {
  search.value = ''
  transactionScope.value = ''
  type.value = ''
  status.value = ''
  userId.value = ''
  walletId.value = ''
  currencyId.value = ''
  from.value = ''
  to.value = ''
  await loadTransactions(null)
}

const goToNextPage = async () => {
  if (!nextCursor.value) {
    return
  }

  await loadTransactions(nextCursor.value)
}

const goToPrevPage = async () => {
  if (!prevCursor.value) {
    return
  }

  await loadTransactions(prevCursor.value)
}

const formatDate = (value: string | null) => value ? new Date(value).toLocaleString() : '-'

watch(perPage, async () => {
  await loadTransactions(null)
})

onMounted(async () => {
  await loadTransactions()
})
</script>

<template>
  <section class="space-y-6">
    <div>
      <h1 class="text-2xl font-bold tracking-tight text-white">Transactions</h1>
      <p class="mt-1 text-sm text-zinc-400">Transaction journal for deposits and withdrawals.</p>
    </div>

    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex flex-wrap items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Transactions</h2>

        <div class="flex flex-wrap items-center gap-2">
          <input
            v-model="search"
            type="search"
            placeholder="Search by id / idempotency"
            class="w-56 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >

          <select
            v-model="transactionScope"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >
            <option value="">scope: all</option>
            <option v-for="option in transactionScopeOptions" :key="option" :value="option">
              {{ option }}
            </option>
          </select>

          <select
            v-model="type"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >
            <option value="">type: all</option>
            <option v-for="option in typeOptions" :key="option" :value="option">
              {{ option }}
            </option>
          </select>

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
            v-model="userId"
            type="number"
            min="1"
            placeholder="user id"
            class="w-28 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >

          <input
            v-model="walletId"
            type="number"
            min="1"
            placeholder="wallet id"
            class="w-28 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >

          <input
            v-model="currencyId"
            type="number"
            min="1"
            placeholder="currency id"
            class="w-32 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >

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
        Loading transactions...
      </div>

      <div v-else-if="errorMessage" class="p-6">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>
      </div>

      <div v-else-if="transactions.length === 0" class="p-6 text-sm text-zinc-400">
        No transactions found.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">ID</th>
              <th class="px-4 py-3 font-medium">Created At</th>
              <th class="px-4 py-3 font-medium">Scope</th>
              <th class="px-4 py-3 font-medium">Type</th>
              <th class="px-4 py-3 font-medium">Status</th>
              <th class="px-4 py-3 font-medium">Amount</th>
              <th class="px-4 py-3 font-medium">Currency</th>
              <th class="px-4 py-3 font-medium">Player</th>
              <th class="px-4 py-3 font-medium">Wallet</th>
              <th class="px-4 py-3 font-medium">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="tx in transactions" :key="tx.id" class="hover:bg-zinc-800/40">
              <td class="px-4 py-3 font-mono text-xs text-zinc-300">{{ tx.id }}</td>
              <td class="px-4 py-3">{{ formatDate(tx.created_at) }}</td>
              <td class="px-4 py-3">{{ tx.transaction_scope }}</td>
              <td class="px-4 py-3">{{ tx.type }}</td>
              <td class="px-4 py-3">{{ tx.status }}</td>
              <td class="px-4 py-3">{{ tx.amount }}</td>
              <td class="px-4 py-3">{{ tx.currency?.code ?? '-' }}</td>
              <td class="px-4 py-3">{{ tx.user ? `${tx.user.id} / ${tx.user.email}` : '-' }}</td>
              <td class="px-4 py-3">{{ tx.wallet?.id ?? '-' }}</td>
              <td class="px-4 py-3">
                <NuxtLink
                  :to="`/transactions/${tx.id}`"
                  class="inline-flex rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-200 hover:bg-zinc-800"
                >
                  View
                </NuxtLink>
              </td>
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
