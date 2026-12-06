<script setup lang="ts">
definePageMeta({
  layout: 'dashboard',
})

type WithdrawalRequest = {
  id: number
  user_id: number
  wallet_id: number
  currency_id: number
  provider_id: number
  provider_currency_route_id: number
  transaction_id: number
  payment_id: number
  status: string
  amount_major: number
  idempotency_key: string
  requires_manual_approval: boolean
  requested_to: string | null
  requested_comment: string | null
  approved_by: number | null
  approved_at: string | null
  rejected_by: number | null
  rejected_at: string | null
  rejection_reason: string | null
  processed_at: string | null
  user: {
    id: number
    email: string
  } | null
  currency: {
    id: number
    code: string
    name: string
    symbol: string | null
    precision: number
  } | null
  provider: {
    id: number
    name: string
    slug: string
  } | null
  payment: {
    id: number
    status: string
    provider_payment_id: string | null
    provider_transaction_id: string | null
  } | null
  transaction: {
    id: number
    status: string
    type: string
    amount: number
  } | null
  created_at: string | null
}

type WithdrawalRequestsResponse = {
  data: WithdrawalRequest[]
  meta?: {
    next_cursor?: string | null
    prev_cursor?: string | null
    filters?: {
      status_options?: string[]
    }
  }
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const requests = ref<WithdrawalRequest[]>([])
const isLoading = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const status = ref('pending_approval')
const userId = ref('')
const providerId = ref('')
const requiresManualApproval = ref<'all' | 'true' | 'false'>('all')
const from = ref('')
const to = ref('')

const perPage = ref(20)
const perPageOptions = [10, 20, 50, 100]
const nextCursor = ref<string | null>(null)
const prevCursor = ref<string | null>(null)
const statusOptions = ref<string[]>([])

const actionLoadingById = ref<Record<number, boolean>>({})
const rejectReasonById = ref<Record<number, string>>({})

const headers = computed(() => authHeader.value.Authorization
  ? { Authorization: authHeader.value.Authorization }
  : undefined)

const formatDate = (value: string | null) => value ? new Date(value).toLocaleString() : '-'
const formatAmount = (request: WithdrawalRequest) => {
  const precision = request.currency?.precision ?? 0

  return request.amount_major.toLocaleString(undefined, {
    minimumFractionDigits: precision,
    maximumFractionDigits: precision,
  })
}

const loadRequests = async (cursor: string | null = null) => {
  isLoading.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const response = await $fetch<WithdrawalRequestsResponse>('/api/admin/withdrawal-requests', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      query: {
        per_page: perPage.value,
        cursor: cursor ?? undefined,
        status: status.value || undefined,
        user_id: userId.value !== '' ? Number(userId.value) : undefined,
        provider_id: providerId.value !== '' ? Number(providerId.value) : undefined,
        requires_manual_approval: requiresManualApproval.value === 'all'
          ? undefined
          : requiresManualApproval.value === 'true',
        from: from.value || undefined,
        to: to.value || undefined,
      },
    })

    requests.value = response.data ?? []
    nextCursor.value = response.meta?.next_cursor ?? null
    prevCursor.value = response.meta?.prev_cursor ?? null
    statusOptions.value = response.meta?.filters?.status_options ?? []
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? 'Failed to load withdrawal requests.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const applyFilters = async () => {
  await loadRequests(null)
}

const resetFilters = async () => {
  status.value = 'pending_approval'
  userId.value = ''
  providerId.value = ''
  requiresManualApproval.value = 'all'
  from.value = ''
  to.value = ''
  await loadRequests(null)
}

const goToNextPage = async () => {
  if (!nextCursor.value) {
    return
  }

  await loadRequests(nextCursor.value)
}

const goToPrevPage = async () => {
  if (!prevCursor.value) {
    return
  }

  await loadRequests(prevCursor.value)
}

const setActionLoading = (id: number, value: boolean) => {
  actionLoadingById.value = {
    ...actionLoadingById.value,
    [id]: value,
  }
}

const approve = async (id: number) => {
  setActionLoading(id, true)
  errorMessage.value = ''
  successMessage.value = ''

  try {
    await $fetch(`/api/admin/withdrawal-requests/${id}/approve`, {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    successMessage.value = `Withdrawal request #${id} approved.`
    await loadRequests(null)
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? `Failed to approve request #${id}.`
    console.error(error)
  } finally {
    setActionLoading(id, false)
  }
}

const reject = async (id: number) => {
  const reason = (rejectReasonById.value[id] ?? '').trim()

  if (reason === '') {
    errorMessage.value = `Please provide rejection reason for request #${id}.`
    return
  }

  setActionLoading(id, true)
  errorMessage.value = ''
  successMessage.value = ''

  try {
    await $fetch(`/api/admin/withdrawal-requests/${id}/reject`, {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      body: {
        reason,
      },
    })

    successMessage.value = `Withdrawal request #${id} rejected.`
    rejectReasonById.value = {
      ...rejectReasonById.value,
      [id]: '',
    }
    await loadRequests(null)
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? `Failed to reject request #${id}.`
    console.error(error)
  } finally {
    setActionLoading(id, false)
  }
}

watch(perPage, async () => {
  await loadRequests(null)
})

onMounted(async () => {
  await loadRequests(null)
})
</script>

<template>
  <section class="space-y-6">
    <div>
      <h1 class="text-2xl font-bold tracking-tight text-white">Withdrawal Requests</h1>
      <p class="mt-1 text-sm text-zinc-400">Admin queue for manual approvals and rejections.</p>
    </div>

    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex flex-wrap items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Queue</h2>

        <div class="flex flex-wrap items-center gap-2">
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
            v-model="providerId"
            type="number"
            min="1"
            placeholder="provider id"
            class="w-32 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >

          <select
            v-model="requiresManualApproval"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >
            <option value="all">manual: all</option>
            <option value="true">manual: yes</option>
            <option value="false">manual: no</option>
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

      <div class="flex items-center justify-between border-b border-zinc-800 px-6 py-3 text-sm text-zinc-400">
        <div>
          Per page
          <select
            v-model.number="perPage"
            class="ml-2 rounded-md border border-zinc-700 bg-zinc-950 px-2 py-1 text-sm text-zinc-100"
            :disabled="isLoading"
          >
            <option v-for="option in perPageOptions" :key="option" :value="option">{{ option }}</option>
          </select>
        </div>

        <div class="flex gap-2">
          <button
            type="button"
            class="rounded-md border border-zinc-700 px-3 py-1.5 text-sm text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="!prevCursor || isLoading"
            @click="goToPrevPage"
          >
            Previous
          </button>
          <button
            type="button"
            class="rounded-md border border-zinc-700 px-3 py-1.5 text-sm text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="!nextCursor || isLoading"
            @click="goToNextPage"
          >
            Next
          </button>
        </div>
      </div>

      <div v-if="errorMessage" class="p-6 pb-0">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>
      </div>

      <div v-if="successMessage" class="p-6 pb-0">
        <p class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
          {{ successMessage }}
        </p>
      </div>

      <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
        Loading withdrawal requests...
      </div>

      <div v-else-if="requests.length === 0" class="p-6 text-sm text-zinc-400">
        No withdrawal requests found.
      </div>

      <div v-else class="overflow-x-auto p-6">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">ID</th>
              <th class="px-4 py-3 font-medium">User</th>
              <th class="px-4 py-3 font-medium">Amount</th>
              <th class="px-4 py-3 font-medium">Currency</th>
              <th class="px-4 py-3 font-medium">Provider</th>
              <th class="px-4 py-3 font-medium">Status</th>
              <th class="px-4 py-3 font-medium">Manual</th>
              <th class="px-4 py-3 font-medium">Created</th>
              <th class="px-4 py-3 font-medium">Destination</th>
              <th class="px-4 py-3 font-medium">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-200">
            <tr v-for="request in requests" :key="request.id" class="align-top hover:bg-zinc-950/40">
              <td class="px-4 py-3 font-mono text-xs text-zinc-300">#{{ request.id }}</td>
              <td class="px-4 py-3">
                <p>{{ request.user?.email ?? '-' }}</p>
                <p class="text-xs text-zinc-400">{{ request.user?.email ?? `id:${request.user_id}` }}</p>
              </td>
              <td class="px-4 py-3 font-mono">{{ formatAmount(request) }}</td>
              <td class="px-4 py-3">{{ request.currency?.code ?? request.currency_id }}</td>
              <td class="px-4 py-3">{{ request.provider?.slug ?? request.provider_id }}</td>
              <td class="px-4 py-3">{{ request.status }}</td>
              <td class="px-4 py-3">{{ request.requires_manual_approval ? 'yes' : 'no' }}</td>
              <td class="px-4 py-3 text-xs text-zinc-400">{{ formatDate(request.created_at) }}</td>
              <td class="px-4 py-3 text-xs break-all text-zinc-300">{{ request.requested_to ?? '-' }}</td>
              <td class="px-4 py-3">
                <div class="space-y-2">
                  <button
                    v-if="request.status === 'pending_approval'"
                    type="button"
                    class="w-full rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-500 disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="Boolean(actionLoadingById[request.id])"
                    @click="approve(request.id)"
                  >
                    {{ actionLoadingById[request.id] ? 'Approving...' : 'Approve' }}
                  </button>

                  <textarea
                    v-if="request.status === 'pending_approval' || request.status === 'approved_manual'"
                    v-model="rejectReasonById[request.id]"
                    rows="2"
                    placeholder="Rejection reason"
                    class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-2 py-1.5 text-xs text-zinc-100 placeholder:text-zinc-500"
                  />

                  <button
                    v-if="request.status === 'pending_approval' || request.status === 'approved_manual'"
                    type="button"
                    class="w-full rounded-md bg-rose-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-rose-500 disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="Boolean(actionLoadingById[request.id])"
                    @click="reject(request.id)"
                  >
                    {{ actionLoadingById[request.id] ? 'Rejecting...' : 'Reject' }}
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </section>
</template>
