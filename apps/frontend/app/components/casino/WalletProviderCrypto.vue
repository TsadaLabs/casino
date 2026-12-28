<script setup lang="ts">
import { ofetch } from 'ofetch'
import { config } from '~/config'
import { usePlayerAuth } from '~/composables/usePlayerAuth'
import { useCountryBlocking } from '~/composables/useCountryBlocking'
import { ref, computed, watch } from 'vue'
import QRCode from 'qrcode'

type ProviderRoute = {
  id: number
  network_code: string
  network_label: string | null
}

type WalletAddress = {
  id: number
  address: string
  tag: string | null
  memo: string | null
  status: string
  provider_currency_route: {
    id: number
    provider_currency_code: string
    network_code: string
    network_label: string | null
  } | null
}

type WalletAddressResponse = {
  data: WalletAddress
}

const props = defineProps<{
  walletId: number | null
  currencyId: number | null
  currencyCode: string
  precision: number
  balanceMinor: number
  routes: ProviderRoute[]
  selectedRouteId: number | null
  direction: 'deposit' | 'withdrawal'
}>()

const { authHeader } = usePlayerAuth()
const { blockFromError } = useCountryBlocking()

const emit = defineEmits<{
  'update:selectedRouteId': [value: number | null]
  submitted: []
}>()

const depositAddress = ref<WalletAddress | null>(null)
const qrCodeDataUrl = ref('')
const isLoadingAddress = ref(false)
const isSubmittingWithdrawal = ref(false)
const errorMessage = ref('')
const successMessage = ref('')
const withdrawalAddress = ref('')
const withdrawalAmount = ref<number | null>(null)

watch(
  () => props.routes,
  (routes) => {
    if (!props.selectedRouteId && routes.length === 1) {
      emit('update:selectedRouteId', routes[0].id)
    }
  },
  { immediate: true },
)

const loadAddress = async () => {
  if (props.direction !== 'deposit') {
    depositAddress.value = null
    qrCodeDataUrl.value = ''
    errorMessage.value = ''
    return
  }

  if (!props.walletId || !props.selectedRouteId) {
    depositAddress.value = null
    qrCodeDataUrl.value = ''
    errorMessage.value = ''
    return
  }

  isLoadingAddress.value = true
  errorMessage.value = ''

  try {
    const response = await ofetch<WalletAddressResponse>(`/api/player/wallets/${props.walletId}/deposit-address`, {
      method: 'POST',
      baseURL: config.apiBaseUrl,
      headers: authHeader.value,
      body: {
        provider_currency_route_id: props.selectedRouteId,
      },
    })

    depositAddress.value = response.data
    qrCodeDataUrl.value = await QRCode.toDataURL(response.data.address, {
      margin: 1,
      width: 220,
      color: {
        dark: '#f8fafc',
        light: '#0f172a',
      },
    })
  } catch (error: any) {
    depositAddress.value = null
    qrCodeDataUrl.value = ''
    errorMessage.value = error?.data?.message ?? 'Failed to get a deposit address.'
    console.error(error)
  } finally {
    isLoadingAddress.value = false
  }
}

const amountStep = computed(() => props.precision > 0 ? 1 / (10 ** props.precision) : 1)
const availableAmount = computed(() => props.balanceMinor / (10 ** props.precision))
const formattedAvailableAmount = computed(() => availableAmount.value.toLocaleString(undefined, {
  minimumFractionDigits: 0,
  maximumFractionDigits: props.precision,
}))
const selectedNetworkLabel = computed(() => {
  const route = props.routes.find(item => item.id === props.selectedRouteId) ?? props.routes[0]

  return route ? route.network_label ?? route.network_code : ''
})

const useMaximumAmount = () => {
  withdrawalAmount.value = availableAmount.value
}

const normalizeMajorAmount = (value: number, precision: number) => {
  if (!Number.isFinite(value) || value <= 0) {
    return null
  }

  const rounded = value.toFixed(precision)

  if (precision === 0) {
    return rounded
  }

  return rounded.replace(/\.0+$/, '').replace(/(\.\d*?)0+$/, '$1')
}

const submitWithdrawal = async () => {
  if (!props.walletId) {
    errorMessage.value = 'Please select a wallet.'
    return
  }

  if (!props.selectedRouteId) {
    errorMessage.value = 'Please select route.'
    return
  }

  if (!withdrawalAmount.value || withdrawalAmount.value <= 0) {
    errorMessage.value = 'Please enter a valid amount.'
    return
  }

  if (withdrawalAddress.value.trim() === '') {
    errorMessage.value = 'Please enter destination wallet address.'
    return
  }

  const amountMajor = normalizeMajorAmount(withdrawalAmount.value, props.precision)

  if (!amountMajor) {
    errorMessage.value = 'Please enter a valid amount.'
    return
  }

  isSubmittingWithdrawal.value = true
  errorMessage.value = ''
  successMessage.value = ''

  const idempotencyKey = typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
    ? crypto.randomUUID()
    : `${Date.now()}-${Math.random().toString(36).slice(2, 10)}`

  try {
    const response = await ofetch<{ data?: { withdrawal_status?: string; approval_required?: boolean } }>('/api/player/withdrawal-requests', {
      method: 'POST',
      baseURL: config.apiBaseUrl,
      headers: authHeader.value,
      body: {
        amount: amountMajor,
        wallet_id: props.walletId,
        idempotency_key: idempotencyKey,
        meta: {
          provider_currency_route_id: props.selectedRouteId,
          to: withdrawalAddress.value.trim(),
        },
      },
    })

    const status = response?.data?.withdrawal_status ?? 'processing'
    const approvalRequired = Boolean(response?.data?.approval_required)

    successMessage.value = approvalRequired
      ? `Withdrawal request submitted. Current status: ${status} (awaiting admin approval).`
      : `Withdrawal request submitted. Current status: ${status}.`

    withdrawalAmount.value = null
    withdrawalAddress.value = ''

    emit('submitted')
  } catch (error: any) {
    if (blockFromError(error)) {
      return
    }

    errorMessage.value = error?.data?.message ?? 'Failed to create a withdrawal request.'
    console.error(error)
  } finally {
    isSubmittingWithdrawal.value = false
  }
}

watch(
  () => [props.walletId, props.selectedRouteId, props.direction] as const,
  async () => {
    await loadAddress()
  },
  { immediate: true },
)
</script>

<template>
  <div class="space-y-3 rounded-lg border border-slate-700 bg-slate-950/70 p-3">
    <div v-if="routes.length > 1">
      <label class="mb-1 block text-sm text-slate-300">Network</label>
      <select
        :value="selectedRouteId ?? ''"
        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 outline-none transition focus:border-emerald-400"
        @change="emit('update:selectedRouteId', Number(($event.target as HTMLSelectElement).value) || null)"
      >
        <option value="" disabled>Select network</option>
        <option v-for="route in routes" :key="route.id" :value="route.id">
          {{ route.network_label ?? route.network_code }}
        </option>
      </select>
    </div>

    <div
      v-else-if="selectedNetworkLabel"
      class="flex items-center justify-between gap-3 rounded-lg border border-slate-800 bg-slate-900/70 px-3 py-2"
    >
      <span class="text-xs text-slate-400">Network</span>
      <span class="text-sm font-medium text-slate-200">{{ selectedNetworkLabel }}</span>
    </div>

    <div v-if="direction === 'withdrawal'" class="space-y-3 rounded-lg border border-slate-700 bg-slate-900/70 p-3">
      <div>
        <div class="mb-1 flex items-center justify-between gap-3">
          <label class="block text-sm text-slate-300">Amount</label>
          <span class="text-xs text-slate-400">
            Available: {{ formattedAvailableAmount }} {{ currencyCode }}
            <button
              type="button"
              class="ml-1 font-semibold text-emerald-300 transition hover:text-emerald-200 disabled:cursor-not-allowed disabled:text-slate-500"
              :disabled="balanceMinor <= 0"
              @click="useMaximumAmount"
            >
              Max
            </button>
          </span>
        </div>
        <input
          v-model.number="withdrawalAmount"
          type="number"
          :min="amountStep"
          :step="amountStep"
          class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 outline-none transition focus:border-emerald-400"
          placeholder="Enter amount"
        >
      </div>

      <div>
        <label class="mb-1 block text-sm text-slate-300">Destination wallet address</label>
        <input
          v-model.trim="withdrawalAddress"
          type="text"
          class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 outline-none transition focus:border-emerald-400"
          placeholder="Enter destination address"
        >
      </div>

      <p v-if="errorMessage" class="text-sm text-rose-400">{{ errorMessage }}</p>

      <button
        type="button"
        class="w-full rounded-lg bg-emerald-500 px-4 py-2 font-semibold text-slate-950 transition hover:bg-action-hover disabled:cursor-not-allowed disabled:opacity-60"
        :disabled="isSubmittingWithdrawal || !walletId || !selectedRouteId"
        @click="submitWithdrawal"
      >
        {{ isSubmittingWithdrawal ? 'Submitting...' : 'Submit withdrawal request' }}
      </button>
    </div>

    <div
      v-else-if="isLoadingAddress"
      class="rounded-lg border border-slate-700 bg-slate-900/70 px-3 py-2 text-sm text-slate-300"
    >
      Requesting deposit address...
    </div>

    <div
      v-else-if="depositAddress"
      class="space-y-4 rounded-lg border border-emerald-500/20 bg-emerald-500/10 p-3"
    >
      <div class="grid gap-4 md:grid-cols-[220px,1fr] md:items-start">
        <div
          v-if="qrCodeDataUrl"
          class="mx-auto w-full max-w-[220px] rounded-xl border border-slate-700 bg-slate-950/80 p-3"
        >
          <img
            :src="qrCodeDataUrl"
            alt="Deposit address QR code"
            class="block h-auto w-full rounded-md"
          >
        </div>

        <div>
          <p class="text-xs uppercase tracking-wide text-emerald-200">Deposit address</p>
          <p class="mt-1 break-all font-mono text-sm text-white">{{ depositAddress.address }}</p>

          <p v-if="depositAddress.tag" class="mt-2 text-xs text-slate-200">
            Tag: <span class="font-mono">{{ depositAddress.tag }}</span>
          </p>

          <p v-if="depositAddress.memo" class="mt-2 text-xs text-slate-200">
            Memo: <span class="font-mono">{{ depositAddress.memo }}</span>
          </p>

          <p class="mt-3 text-xs text-slate-300">
            Send only {{ depositAddress.provider_currency_route?.provider_currency_code ?? 'selected' }}
            via {{ depositAddress.provider_currency_route?.network_label ?? depositAddress.provider_currency_route?.network_code ?? 'selected network' }}.
          </p>
        </div>
      </div>
    </div>

    <div
      v-else-if="errorMessage"
      class="rounded-lg border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs text-rose-300"
    >
      {{ errorMessage }}
    </div>

    <div
      v-if="successMessage"
      class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-xs text-emerald-300"
    >
      {{ successMessage }}
    </div>
  </div>
</template>
