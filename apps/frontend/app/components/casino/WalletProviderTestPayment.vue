<script setup lang="ts">
import { ofetch } from 'ofetch'
import { config } from '~/config'
import { usePlayerAuth } from '~/composables/usePlayerAuth'
import { useCountryBlocking } from '~/composables/useCountryBlocking'
import { ref, computed, watch } from 'vue'

type ProviderRoute = {
  id: number
  network_code: string
  network_label: string | null
}

const props = defineProps<{
  walletId?: number | null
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

const amount = ref<number | null>(null)
const isSubmitting = ref(false)
const errorMessage = ref('')

watch(
  () => props.routes,
  (routes) => {
    if (!props.selectedRouteId && routes.length === 1) {
      emit('update:selectedRouteId', routes[0].id)
    }
  },
  { immediate: true },
)

const submitLabel = computed(() => props.direction === 'deposit' ? 'Deposit' : 'Withdrawal')
const amountStep = computed(() => props.precision > 0 ? 1 / (10 ** props.precision) : 1)
const availableAmount = computed(() => props.balanceMinor / (10 ** props.precision))
const formattedAvailableAmount = computed(() => availableAmount.value.toLocaleString(undefined, {
  minimumFractionDigits: 0,
  maximumFractionDigits: props.precision,
}))

const useMaximumAmount = () => {
  amount.value = availableAmount.value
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

const submit = async () => {
  if (props.direction === 'deposit' && !props.currencyId) {
    errorMessage.value = 'Please select currency.'
    return
  }

  if (props.direction === 'withdrawal' && !props.walletId) {
    errorMessage.value = 'Please select a wallet.'
    return
  }

  if (!props.selectedRouteId) {
    errorMessage.value = 'Please select route.'
    return
  }

  if (!amount.value || amount.value <= 0) {
    errorMessage.value = 'Please enter a valid amount.'
    return
  }

  const amountMajor = normalizeMajorAmount(amount.value, props.precision)

  if (!amountMajor) {
    errorMessage.value = 'Please enter a valid amount.'
    return
  }

  isSubmitting.value = true
  errorMessage.value = ''

  const idempotencyKey = typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
    ? crypto.randomUUID()
    : `${Date.now()}-${Math.random().toString(36).slice(2, 10)}`

  try {
    const endpoint = props.direction === 'deposit'
      ? '/api/player/deposit-requests'
      : '/api/player/withdrawal-requests'

    const body = props.direction === 'deposit'
      ? {
          amount: amountMajor,
          currency_id: props.currencyId,
          idempotency_key: idempotencyKey,
          meta: {
            provider_currency_route_id: props.selectedRouteId,
          },
        }
      : {
          amount: amountMajor,
          wallet_id: props.walletId,
          idempotency_key: idempotencyKey,
          meta: {
            provider_currency_route_id: props.selectedRouteId,
          },
        }

    await ofetch(endpoint, {
      method: 'POST',
      baseURL: config.apiBaseUrl,
      headers: authHeader.value,
      body,
    })

    amount.value = null
    emit('submitted')
  } catch (error: any) {
    if (blockFromError(error)) {
      return
    }

    errorMessage.value = error?.data?.message ?? 'Failed to submit request.'
    console.error(error)
  } finally {
    isSubmitting.value = false
  }
}
</script>

<template>
  <div class="space-y-3 rounded-lg border border-slate-700 bg-slate-950/70 p-3">
    <div v-if="routes.length > 1">
      <label class="mb-1 block text-sm text-slate-300">Route</label>
      <select
        :value="selectedRouteId ?? ''"
        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 outline-none transition focus:border-emerald-400"
        @change="emit('update:selectedRouteId', Number(($event.target as HTMLSelectElement).value) || null)"
      >
        <option value="" disabled>Select route</option>
        <option v-for="route in routes" :key="route.id" :value="route.id">
          {{ route.network_label ?? route.network_code }}
        </option>
      </select>
    </div>

    <div v-else-if="routes[0]" class="rounded-lg border border-slate-800 bg-slate-900/70 px-3 py-2 text-sm text-slate-200">
      Route: {{ routes[0].network_label ?? routes[0].network_code }}
    </div>

    <p class="text-xs text-slate-500">
      No real funds are transferred by this method.
    </p>

    <div>
      <div class="mb-1 flex items-center justify-between gap-3">
        <label class="block text-sm text-slate-300">Amount</label>
        <span v-if="direction === 'withdrawal'" class="text-xs text-slate-400">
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
        v-model.number="amount"
        type="number"
        :min="amountStep"
        :step="amountStep"
        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 outline-none transition focus:border-emerald-400"
        placeholder="Enter amount"
      >
    </div>

    <p v-if="errorMessage" class="text-sm text-rose-400">
      {{ errorMessage }}
    </p>

    <button
      type="button"
      class="w-full rounded-lg bg-emerald-500 px-4 py-2 font-semibold text-slate-950 transition hover:bg-action-hover disabled:cursor-not-allowed disabled:opacity-60"
      :disabled="isSubmitting || !selectedRouteId || (direction === 'deposit' ? !currencyId : !walletId)"
      @click="submit"
    >
      {{ isSubmitting ? 'Processing...' : submitLabel }}
    </button>
  </div>
</template>
