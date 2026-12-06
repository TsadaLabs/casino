<script setup lang="ts">
definePageMeta({
  layout: 'dashboard',
})

type AdminTransaction = {
  id: number
  user_id: number | null
  wallet_id: number | null
  currency_id: number | null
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
    meta: Record<string, unknown> | null
  } | null
  created_at: string | null
  updated_at: string | null
}

type TransactionResponse = {
  data: AdminTransaction
}

const route = useRoute()
const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const transaction = ref<AdminTransaction | null>(null)
const isLoading = ref(false)
const errorMessage = ref('')

const transactionId = computed(() => String(route.params.id ?? ''))

const headers = computed(() => authHeader.value.Authorization
  ? { Authorization: authHeader.value.Authorization }
  : undefined)

const loadTransaction = async () => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<TransactionResponse>(`/api/admin/transactions/${transactionId.value}`, {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    transaction.value = response.data
  } catch (error: any) {
    errorMessage.value = error?.data?.message || 'Failed to load selected transaction.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const formatDate = (value: string | null) => value ? new Date(value).toLocaleString() : '-'
const formatJson = (value: unknown) => value ? JSON.stringify(value, null, 2) : '{}'

onMounted(async () => {
  await loadTransaction()
})
</script>

<template>
  <section class="space-y-6 rounded-xl border border-zinc-800 bg-zinc-900 p-6">
    <header class="flex flex-wrap items-center justify-between gap-3">
      <h2 class="text-lg font-semibold text-white">Transaction #{{ transactionId }}</h2>

      <NuxtLink
        to="/transactions"
        class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
      >
        Back to transactions
      </NuxtLink>
    </header>

    <div v-if="isLoading" class="text-sm text-zinc-400">
      Loading selected transaction...
    </div>

    <div v-else-if="errorMessage" class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
      {{ errorMessage }}
    </div>

    <template v-else-if="transaction">
      <section class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div class="rounded-md border border-zinc-800 bg-zinc-950/60 p-4">
          <h3 class="text-sm font-semibold text-zinc-200">Transaction</h3>
          <dl class="mt-3 space-y-2 text-sm">
            <div class="flex justify-between gap-3">
              <dt class="text-zinc-400">ID</dt>
              <dd class="font-mono text-zinc-100">{{ transaction.id }}</dd>
            </div>
            <div class="flex justify-between gap-3">
              <dt class="text-zinc-400">Type</dt>
              <dd class="text-zinc-100">{{ transaction.type }}</dd>
            </div>
            <div class="flex justify-between gap-3">
              <dt class="text-zinc-400">Status</dt>
              <dd class="text-zinc-100">{{ transaction.status }}</dd>
            </div>
            <div class="flex justify-between gap-3">
              <dt class="text-zinc-400">Amount</dt>
              <dd class="text-zinc-100">{{ transaction.amount }}</dd>
            </div>
            <div class="flex justify-between gap-3">
              <dt class="text-zinc-400">Idempotency Key</dt>
              <dd class="max-w-[60%] truncate text-zinc-100">{{ transaction.idempotency_key ?? '-' }}</dd>
            </div>
            <div class="flex justify-between gap-3">
              <dt class="text-zinc-400">Created At</dt>
              <dd class="text-zinc-100">{{ formatDate(transaction.created_at) }}</dd>
            </div>
          </dl>
        </div>

        <div class="rounded-md border border-zinc-800 bg-zinc-950/60 p-4">
          <h3 class="text-sm font-semibold text-zinc-200">Relations</h3>
          <dl class="mt-3 space-y-2 text-sm">
            <div class="flex justify-between gap-3">
              <dt class="text-zinc-400">User</dt>
              <dd class="text-right text-zinc-100">{{ transaction.user ? `${transaction.user.id} / ${transaction.user.email}` : '-' }}</dd>
            </div>
            <div class="flex justify-between gap-3">
              <dt class="text-zinc-400">Wallet</dt>
              <dd class="text-zinc-100">{{ transaction.wallet?.id ?? '-' }}</dd>
            </div>
            <div class="flex justify-between gap-3">
              <dt class="text-zinc-400">Currency</dt>
              <dd class="text-zinc-100">{{ transaction.currency?.code ?? '-' }}</dd>
            </div>
            <div class="flex justify-between gap-3">
              <dt class="text-zinc-400">Ledger Entry</dt>
              <dd class="text-zinc-100">{{ transaction.ledger_entry?.id ?? '-' }}</dd>
            </div>
          </dl>
        </div>
      </section>

      <section class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div class="rounded-md border border-zinc-800 bg-zinc-950/60 p-4">
          <h3 class="text-sm font-semibold text-zinc-200">Ledger Snapshot</h3>
          <dl class="mt-3 space-y-2 text-sm">
            <div class="flex justify-between gap-3">
              <dt class="text-zinc-400">Direction</dt>
              <dd class="text-zinc-100">{{ transaction.ledger_entry?.direction ?? '-' }}</dd>
            </div>
            <div class="flex justify-between gap-3">
              <dt class="text-zinc-400">Amount Minor</dt>
              <dd class="text-zinc-100">{{ transaction.ledger_entry?.amount_minor ?? '-' }}</dd>
            </div>
            <div class="flex justify-between gap-3">
              <dt class="text-zinc-400">Balance Before</dt>
              <dd class="text-zinc-100">{{ transaction.ledger_entry?.balance_before_minor ?? '-' }}</dd>
            </div>
            <div class="flex justify-between gap-3">
              <dt class="text-zinc-400">Balance After</dt>
              <dd class="text-zinc-100">{{ transaction.ledger_entry?.balance_after_minor ?? '-' }}</dd>
            </div>
          </dl>
        </div>

        <div class="rounded-md border border-zinc-800 bg-zinc-950/60 p-4">
          <h3 class="text-sm font-semibold text-zinc-200">Meta JSON</h3>
          <pre class="mt-3 max-h-72 overflow-auto rounded bg-zinc-900 p-3 text-xs text-zinc-200">{{ formatJson(transaction.meta) }}</pre>
        </div>
      </section>
    </template>
  </section>
</template>
