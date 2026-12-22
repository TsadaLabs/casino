<script setup lang="ts">
import { ofetch } from 'ofetch'
import { config } from '~/config'
import { usePlayerAuth } from '~/composables/usePlayerAuth'
import { ref, onMounted, watch } from 'vue'

type PlayerPayment = {
  id: number
  type: 'deposit' | 'withdrawal'
  status: string
  payment_status: string
  request_status: string | null
  amount_major: number
  created_at: string | null
  processed_at: string | null
  provider_payment_id: string | null
  provider_transaction_id: string | null
  tx_hash: string | null
  requested_to: string | null
  requested_from: string | null
  requested_comment: string | null
  requires_manual_approval: boolean
  currency: {
    id: number
    code: string
    symbol: string | null
    precision: number
  } | null
  payment_method: {
    display_name: string
    display_icon: string | null
  } | null
}

type PlayerPaymentsResponse = {
  data: PlayerPayment[]
  meta?: {
    next_cursor?: string | null
  }
}

const { authHeader } = usePlayerAuth()

const payments = ref<PlayerPayment[]>([])
const isLoading = ref(false)
const isLoadingMore = ref(false)
const loadError = ref<string | null>(null)
const nextCursor = ref<string | null>(null)
const typeFilter = ref<'all' | 'deposit' | 'withdrawal'>('all')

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

const formatAmount = (payment: PlayerPayment) => {
  const precision = payment.currency?.precision ?? 0

  return payment.amount_major.toLocaleString(undefined, {
    minimumFractionDigits: precision,
    maximumFractionDigits: precision,
  })
}

const paymentReference = (payment: PlayerPayment) => {
  return payment.provider_transaction_id
    ?? payment.provider_payment_id
    ?? payment.tx_hash
    ?? '-'
}

const counterparty = (payment: PlayerPayment) => {
  if (payment.type === 'withdrawal') {
    return payment.requested_to ?? '-'
  }

  return payment.requested_from ?? payment.tx_hash ?? '-'
}

const fetchPayments = async (cursor: string | null = null) => {
  if (cursor) {
    isLoadingMore.value = true
  } else {
    isLoading.value = true
    loadError.value = null
  }

  try {
    const response = await ofetch<PlayerPaymentsResponse>('/api/player/payments', {
      method: 'GET',
      baseURL: config.apiBaseUrl,
      query: {
        per_page: 20,
        cursor: cursor ?? undefined,
        type: typeFilter.value === 'all' ? undefined : typeFilter.value,
      },
      headers: authHeader.value.Authorization
        ? { Authorization: authHeader.value.Authorization }
        : undefined,
    })

    const pageData = response.data ?? []

    payments.value = cursor
      ? [...payments.value, ...pageData]
      : pageData

    nextCursor.value = response.meta?.next_cursor ?? null
  } catch {
    if (cursor) {
      loadError.value = 'Failed to load more payments. Please try again.'
    } else {
      payments.value = []
      loadError.value = 'Failed to load payments. Please try again.'
    }
  } finally {
    if (cursor) {
      isLoadingMore.value = false
    } else {
      isLoading.value = false
    }
  }
}

const loadMore = async () => {
  if (!nextCursor.value || isLoadingMore.value) {
    return
  }

  await fetchPayments(nextCursor.value)
}

watch(typeFilter, async () => {
  await fetchPayments()
})

onMounted(() => {
  fetchPayments()
})
</script>

<template>
  <div>
    <div class="flex flex-wrap gap-2">
      <button
        type="button"
        class="rounded-lg border px-4 py-2 text-sm font-medium transition"
        :class="typeFilter === 'all'
          ? 'border-emerald-400/60 bg-emerald-500/10 text-emerald-300'
          : 'border-slate-700 text-slate-300 hover:border-slate-500 hover:bg-slate-800'"
        @click="typeFilter = 'all'"
      >
        All
      </button>
      <button
        type="button"
        class="rounded-lg border px-4 py-2 text-sm font-medium transition"
        :class="typeFilter === 'deposit'
          ? 'border-emerald-400/60 bg-emerald-500/10 text-emerald-300'
          : 'border-slate-700 text-slate-300 hover:border-slate-500 hover:bg-slate-800'"
        @click="typeFilter = 'deposit'"
      >
        Deposits
      </button>
      <button
        type="button"
        class="rounded-lg border px-4 py-2 text-sm font-medium transition"
        :class="typeFilter === 'withdrawal'
          ? 'border-emerald-400/60 bg-emerald-500/10 text-emerald-300'
          : 'border-slate-700 text-slate-300 hover:border-slate-500 hover:bg-slate-800'"
        @click="typeFilter = 'withdrawal'"
      >
        Withdrawals
      </button>
    </div>

    <div class="mt-6">
        <div
          v-if="isLoading"
          class="rounded-xl border border-slate-800 bg-slate-950/60 p-6 text-sm text-slate-400"
        >
          Loading payments...
        </div>

        <div
          v-else-if="loadError"
          class="rounded-xl border border-rose-800/60 bg-rose-950/30 p-6 text-sm text-rose-300"
        >
          {{ loadError }}
        </div>

        <div
          v-else-if="payments.length === 0"
          class="rounded-xl border border-slate-800 bg-slate-950/60 p-6 text-sm text-slate-400"
        >
          No payments yet.
        </div>

        <div v-else class="overflow-hidden rounded-xl border border-slate-800 bg-slate-950/60">
          <table class="min-w-full divide-y divide-slate-800 text-sm">
            <thead class="bg-slate-900/70 text-left text-xs uppercase tracking-wide text-slate-400">
              <tr>
                <th class="px-4 py-3">ID</th>
                <th class="px-4 py-3">Type</th>
                <th class="px-4 py-3">Amount</th>
                <th class="px-4 py-3">Currency</th>
                <th class="px-4 py-3">Created</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Method</th>
                <th class="px-4 py-3">Destination / Source</th>
                <th class="px-4 py-3">Reference</th>
              </tr>
            </thead>

            <tbody class="divide-y divide-slate-800 text-slate-200">
              <tr v-for="payment in payments" :key="payment.id" class="hover:bg-slate-900/40">
                <td class="px-4 py-3">#{{ payment.id }}</td>
                <td class="px-4 py-3 capitalize">{{ payment.type }}</td>
                <td class="px-4 py-3">{{ formatAmount(payment) }}</td>
                <td class="px-4 py-3 text-slate-300">{{ payment.currency?.code ?? '-' }}</td>
                <td class="px-4 py-3 text-slate-400">{{ formatDateTime(payment.created_at) }}</td>
                <td class="px-4 py-3">
                  {{ payment.status }}
                  <span v-if="payment.requires_manual_approval" class="text-xs text-slate-500"> (manual)</span>
                </td>
                <td class="px-4 py-3 text-slate-300">{{ payment.payment_method?.display_name ?? '-' }}</td>
                <td class="px-4 py-3 text-xs break-all text-slate-300">{{ counterparty(payment) }}</td>
                <td class="px-4 py-3 text-xs break-all text-slate-400">{{ paymentReference(payment) }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-if="nextCursor" class="mt-4 flex justify-center">
          <button
            type="button"
            class="rounded-lg border border-slate-700 px-4 py-2 text-sm font-medium text-slate-200 transition hover:border-slate-500 hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="isLoadingMore"
            @click="loadMore"
          >
            {{ isLoadingMore ? 'Loading...' : 'Load more' }}
          </button>
        </div>
    </div>
  </div>
</template>
