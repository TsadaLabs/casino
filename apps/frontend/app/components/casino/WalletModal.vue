<script setup lang="ts">
import { usePlayerWallets } from '~/composables/usePlayerWallets'
import { usePaymentProviders } from '~/composables/useBootstrap'
import { ref, computed, watch, defineAsyncComponent } from 'vue'
import type { PublicPaymentCurrency, PublicPaymentProvider } from '~/composables/useBootstrap'
import type { PlayerWallet } from '~/composables/usePlayerWallets'
import BottomSheet from '~/components/casino/BottomSheet.vue'

const WalletProviderCrypto = defineAsyncComponent(() => import('./WalletProviderCrypto.vue'))
const WalletProviderTestPayment = defineAsyncComponent(() => import('./WalletProviderTestPayment.vue'))

const props = defineProps<{
  open: boolean
  initialTab?: 'deposit' | 'withdrawal'
}>()

const emit = defineEmits<{
  close: []
  submitted: []
}>()

const { wallets } = usePlayerWallets()
const {
  paymentProviders: paymentProviderCatalog,
  error: bootstrapError,
  status: bootstrapStatus,
} = usePaymentProviders()

const activeTab = ref<'deposit' | 'withdrawal'>('deposit')
const selectedProviderId = ref<number | null>(null)
const selectedCurrencyId = ref<number | null>(null)
const selectedWithdrawalWalletId = ref<number | null>(null)
const selectedRouteId = ref<number | null>(null)

const routeDirection = computed(() => activeTab.value === 'withdrawal' ? 'withdraw' : 'deposit')
const isLoadingProviders = computed(() => bootstrapStatus.value === 'pending')

const resolveProviderComponent = (flow: PublicPaymentProvider['flow']) => {
  if (flow === 'test-payment') {
    return WalletProviderTestPayment
  }

  if (flow === 'crypto-wallet') {
    return WalletProviderCrypto
  }

  return null
}

const paymentProviders = computed<PublicPaymentProvider[]>(() => paymentProviderCatalog.value
  .filter(provider => resolveProviderComponent(provider.flow) !== null)
  .map(provider => ({
    ...provider,
    currencies: provider.currencies
      .map(currency => ({
        ...currency,
        routes: currency.routes.filter(route => (
          route.direction === 'both' || route.direction === routeDirection.value
        )),
      }))
      .filter(currency => currency.routes.length > 0),
  }))
  .filter(provider => provider.currencies.length > 0))

const selectedProvider = computed(() => paymentProviders.value.find(
  provider => provider.id === selectedProviderId.value,
) ?? null)
const selectedCurrency = computed(() => selectedProvider.value?.currencies.find(
  currency => currency.id === selectedCurrencyId.value,
) ?? null)
const withdrawalWallets = computed(() => {
  const supportedCurrencyIds = new Set(selectedProvider.value?.currencies.map(currency => currency.id) ?? [])

  return wallets.value.filter(wallet => (
    wallet.type === 'funds' && supportedCurrencyIds.has(wallet.currency_id)
  ))
})
const selectedFundsWallet = computed(() => {
  if (activeTab.value === 'withdrawal') {
    return withdrawalWallets.value.find(wallet => wallet.id === selectedWithdrawalWalletId.value) ?? null
  }

  return wallets.value.find(
    wallet => wallet.type === 'funds' && wallet.currency_id === selectedCurrencyId.value,
  ) ?? null
})
const selectedProviderRoutes = computed(() => selectedCurrency.value?.routes ?? [])
const selectedPrecision = computed(() => selectedCurrency.value?.precision ?? 0)
const providerComponent = computed(() => selectedProvider.value
  ? resolveProviderComponent(selectedProvider.value.flow)
  : null)
const providerComponentKey = computed(() => [
  activeTab.value,
  selectedProviderId.value,
  selectedCurrencyId.value,
  selectedWithdrawalWalletId.value,
].join(':'))

const providerMonogram = (provider: PublicPaymentProvider) => {
  const monogram = provider.display_name.trim().split(/\s+/).map(part => part[0]).join('').slice(0, 2)

  return monogram.toUpperCase() || '$'
}

const providerDescription = (provider: PublicPaymentProvider) => {
  return activeTab.value === 'deposit'
    ? provider.deposit_description
    : provider.withdrawal_description
}

const currencyMark = (currency: Pick<PublicPaymentCurrency, 'symbol' | 'code'>) => {
  return currency.symbol?.trim() || currency.code.slice(0, 2).toUpperCase()
}

const currencyNetworkLabel = (currency: PublicPaymentCurrency) => {
  const count = currency.routes.length

  return `${count} ${count === 1 ? 'network' : 'networks'}`
}

const walletCurrency = (wallet: PlayerWallet) => selectedProvider.value?.currencies.find(
  currency => currency.id === wallet.currency_id,
) ?? null

const walletNetworkLabel = (wallet: PlayerWallet) => {
  const currency = walletCurrency(wallet)

  return currency ? currencyNetworkLabel(currency) : ''
}

const formatWalletBalance = (wallet: PlayerWallet) => {
  const precision = wallet.currency.precision
  const amount = wallet.balance_minor / (10 ** precision)

  return amount.toLocaleString(undefined, {
    minimumFractionDigits: 0,
    maximumFractionDigits: precision,
  })
}

const resetSelection = () => {
  selectedProviderId.value = null
  selectedCurrencyId.value = null
  selectedWithdrawalWalletId.value = null
  selectedRouteId.value = null
}

const selectProvider = (provider: PublicPaymentProvider) => {
  selectedProviderId.value = provider.id
  selectedWithdrawalWalletId.value = null

  if (activeTab.value === 'withdrawal') {
    const supportedCurrencyIds = new Set(provider.currencies.map(currency => currency.id))
    const eligibleWallets = wallets.value.filter(wallet => (
      wallet.type === 'funds' && supportedCurrencyIds.has(wallet.currency_id)
    ))
    const wallet = eligibleWallets.length === 1 ? eligibleWallets[0] : null

    selectedWithdrawalWalletId.value = wallet?.id ?? null
    selectedCurrencyId.value = wallet?.currency_id ?? null
  } else {
    selectedCurrencyId.value = provider.currencies.length === 1
      ? provider.currencies[0]?.id ?? null
      : null
  }

  selectedRouteId.value = null
}

const selectCurrency = (currency: PublicPaymentCurrency) => {
  selectedCurrencyId.value = currency.id
}

const selectWithdrawalWallet = (wallet: PlayerWallet) => {
  selectedWithdrawalWalletId.value = wallet.id
  selectedCurrencyId.value = wallet.currency_id
}

const showProviderList = () => {
  resetSelection()
}

const handleProviderSubmitted = () => {
  emit('submitted')
  emit('close')
  resetSelection()
}

watch(() => props.open, (isOpen) => {
  if (!isOpen) {
    return
  }

  activeTab.value = props.initialTab ?? 'deposit'
  resetSelection()
}, { immediate: true })

watch(activeTab, (value, oldValue) => {
  if (!props.open || value === oldValue) {
    return
  }

  resetSelection()
})

watch(selectedCurrencyId, () => {
  const routes = selectedCurrency.value?.routes ?? []
  selectedRouteId.value = routes.length === 1 ? routes[0]?.id ?? null : null
})
</script>

<template>
  <BottomSheet :open="open" title="Wallet" :mobile-only="false" @close="emit('close')">
    <div class="mb-4 flex rounded-lg border border-slate-700 p-1">
      <button
        type="button"
        class="flex-1 rounded-md px-3 py-2 text-sm font-medium"
        :class="activeTab === 'deposit' ? 'bg-emerald-500 text-slate-950' : 'text-slate-200 hover:bg-slate-800'"
        @click="activeTab = 'deposit'"
      >
        Deposit
      </button>
      <button
        type="button"
        class="flex-1 rounded-md px-3 py-2 text-sm font-medium"
        :class="activeTab === 'withdrawal' ? 'bg-emerald-500 text-slate-950' : 'text-slate-200 hover:bg-slate-800'"
        @click="activeTab = 'withdrawal'"
      >
        Withdrawal
      </button>
    </div>

    <div v-if="!selectedProvider">
      <div class="mb-3">
        <h3 class="text-sm font-semibold text-slate-100">Choose payment method</h3>
        <p class="mt-1 text-xs text-slate-400">
          Select how you want to {{ activeTab === 'deposit' ? 'add' : 'withdraw' }} funds.
        </p>
      </div>

      <div
        v-if="isLoadingProviders"
        class="rounded-lg border border-slate-700 bg-slate-950/70 px-4 py-6 text-center text-sm text-slate-300"
      >
        Loading payment methods...
      </div>

      <div
        v-else-if="bootstrapError"
        class="rounded-lg border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300"
      >
        Failed to load payment methods.
      </div>

      <div
        v-else-if="paymentProviders.length > 0"
        :class="paymentProviders.length === 1 ? 'grid grid-cols-1 gap-3' : 'grid grid-cols-1 gap-3 sm:grid-cols-2'"
      >
        <button
          v-for="provider in paymentProviders"
          :key="provider.id"
          type="button"
          class="group flex min-h-36 flex-col justify-between rounded-xl border border-slate-700 bg-slate-950/70 p-4 text-left transition hover:border-emerald-400/70 hover:bg-emerald-500/10 focus:outline-none focus:ring-2 focus:ring-emerald-400/60"
          @click="selectProvider(provider)"
        >
          <span class="flex h-11 w-11 items-center justify-center rounded-xl border border-emerald-400/30 bg-emerald-500/10 text-sm font-bold text-emerald-300 transition group-hover:border-emerald-300/60">
            <svg v-if="provider.display_icon === 'crypto'" viewBox="0 0 24 24" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
              <rect x="3" y="6" width="18" height="13" rx="3" />
              <path stroke-linecap="round" d="M16 11h5v4h-5a2 2 0 0 1 0-4Z" />
              <path stroke-linecap="round" d="M6 6V4.5A1.5 1.5 0 0 1 7.5 3h9" />
            </svg>
            <span v-else>{{ providerMonogram(provider) }}</span>
          </span>

          <span class="mt-5 block w-full">
            <span class="flex items-center justify-between gap-2">
              <span class="truncate text-sm font-semibold text-slate-100">{{ provider.display_name }}</span>
              <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-slate-500 transition group-hover:translate-x-0.5 group-hover:text-emerald-300" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6" />
              </svg>
            </span>
            <span class="mt-1 line-clamp-2 block text-xs text-slate-400">
              {{ providerDescription(provider) || `${provider.currencies.length} ${provider.currencies.length === 1 ? 'currency' : 'currencies'}` }}
            </span>
          </span>
        </button>
      </div>

      <div
        v-else
        class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-300"
      >
        No payment methods are available for {{ activeTab === 'deposit' ? 'deposits' : 'withdrawals' }}.
      </div>
    </div>

    <div v-else class="space-y-4">
      <button
        type="button"
        class="inline-flex items-center gap-2 text-sm text-slate-400 transition hover:text-emerald-300"
        @click="showProviderList"
      >
        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6" />
        </svg>
        Payment methods
      </button>

      <div class="flex items-center gap-3 rounded-xl border border-slate-700 bg-slate-950/70 p-3">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-emerald-400/30 bg-emerald-500/10 text-xs font-bold text-emerald-300">
          <svg v-if="selectedProvider.display_icon === 'crypto'" viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <rect x="3" y="6" width="18" height="13" rx="3" />
            <path stroke-linecap="round" d="M16 11h5v4h-5a2 2 0 0 1 0-4Z" />
            <path stroke-linecap="round" d="M6 6V4.5A1.5 1.5 0 0 1 7.5 3h9" />
          </svg>
          <span v-else>{{ providerMonogram(selectedProvider) }}</span>
        </span>
        <div>
          <p class="text-sm font-semibold text-slate-100">{{ selectedProvider.display_name }}</p>
          <p class="text-xs text-slate-400">
            {{ providerDescription(selectedProvider) || (activeTab === 'deposit' ? 'Deposit' : 'Withdrawal') }}
          </p>
        </div>
      </div>

      <fieldset v-if="activeTab === 'deposit'">
        <legend class="mb-2 text-sm font-medium text-slate-200">Choose currency</legend>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
          <button
            v-for="currency in selectedProvider.currencies"
            :key="currency.id"
            type="button"
            :aria-pressed="selectedCurrencyId === currency.id"
            :class="[
              'group flex min-h-20 items-center gap-3 rounded-xl border p-3 text-left outline-none transition focus:ring-2 focus:ring-emerald-400/60',
              selectedCurrencyId === currency.id
                ? 'border-emerald-400 bg-emerald-500/10 shadow-sm shadow-emerald-950/40'
                : 'border-slate-700 bg-slate-950/70 hover:border-slate-500 hover:bg-slate-900',
            ]"
            @click="selectCurrency(currency)"
          >
            <span
              :class="[
                'flex h-11 w-11 shrink-0 items-center justify-center rounded-full border text-sm font-bold transition',
                selectedCurrencyId === currency.id
                  ? 'border-emerald-400/60 bg-emerald-500/15 text-emerald-200'
                  : 'border-slate-700 bg-slate-900 text-slate-300 group-hover:border-slate-500',
              ]"
            >
              {{ currencyMark(currency) }}
            </span>

            <span class="min-w-0 flex-1">
              <span class="flex items-center justify-between gap-2">
                <span class="font-semibold text-slate-100">{{ currency.code }}</span>
                <svg
                  v-if="selectedCurrencyId === currency.id"
                  viewBox="0 0 24 24"
                  class="h-5 w-5 shrink-0 text-emerald-300"
                  fill="none"
                  stroke="currentColor"
                  stroke-width="2"
                  aria-hidden="true"
                >
                  <path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6" />
                </svg>
              </span>
              <span class="mt-0.5 block truncate text-xs text-slate-400">{{ currency.name }}</span>
              <span class="mt-1 block text-[11px] text-slate-500">{{ currencyNetworkLabel(currency) }}</span>
            </span>
          </button>
        </div>
      </fieldset>

      <fieldset v-else>
        <legend class="mb-2 text-sm font-medium text-slate-200">Choose wallet</legend>
        <div v-if="withdrawalWallets.length > 0" class="grid grid-cols-1 gap-2 sm:grid-cols-2">
          <button
            v-for="wallet in withdrawalWallets"
            :key="wallet.id"
            type="button"
            :aria-pressed="selectedWithdrawalWalletId === wallet.id"
            :class="[
              'group flex min-h-24 items-center gap-3 rounded-xl border p-3 text-left outline-none transition focus:ring-2 focus:ring-emerald-400/60',
              selectedWithdrawalWalletId === wallet.id
                ? 'border-emerald-400 bg-emerald-500/10 shadow-sm shadow-emerald-950/40'
                : 'border-slate-700 bg-slate-950/70 hover:border-slate-500 hover:bg-slate-900',
            ]"
            @click="selectWithdrawalWallet(wallet)"
          >
            <span
              :class="[
                'flex h-11 w-11 shrink-0 items-center justify-center rounded-full border text-sm font-bold transition',
                selectedWithdrawalWalletId === wallet.id
                  ? 'border-emerald-400/60 bg-emerald-500/15 text-emerald-200'
                  : 'border-slate-700 bg-slate-900 text-slate-300 group-hover:border-slate-500',
              ]"
            >
              {{ currencyMark(wallet.currency) }}
            </span>

            <span class="min-w-0 flex-1">
              <span class="flex items-center justify-between gap-2">
                <span class="font-semibold text-slate-100">{{ wallet.currency.code }}</span>
                <svg
                  v-if="selectedWithdrawalWalletId === wallet.id"
                  viewBox="0 0 24 24"
                  class="h-5 w-5 shrink-0 text-emerald-300"
                  fill="none"
                  stroke="currentColor"
                  stroke-width="2"
                  aria-hidden="true"
                >
                  <path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6" />
                </svg>
              </span>
              <span class="mt-0.5 block truncate text-xs text-slate-400">
                Available: {{ formatWalletBalance(wallet) }} {{ wallet.currency.code }}
              </span>
              <span class="mt-1 block text-[11px] text-slate-500">{{ walletNetworkLabel(wallet) }}</span>
            </span>
          </button>
        </div>

        <p
          v-else
          class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-300"
        >
          You do not have a wallet supported by this payment method.
        </p>
      </fieldset>

      <component
        :is="providerComponent"
        v-if="providerComponent && selectedCurrency && selectedFundsWallet"
        :key="providerComponentKey"
        :wallet-id="selectedFundsWallet.id"
        :currency-id="selectedCurrency.id"
        :currency-code="selectedCurrency.code"
        :precision="selectedPrecision"
        :balance-minor="selectedFundsWallet.balance_minor"
        :routes="selectedProviderRoutes"
        :selected-route-id="selectedRouteId"
        :direction="activeTab"
        @update:selected-route-id="selectedRouteId = $event"
        @submitted="handleProviderSubmitted"
      />

      <p
        v-else-if="activeTab === 'deposit' && selectedCurrency && !selectedFundsWallet"
        class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-300"
      >
        A funds wallet is not available for the selected currency.
      </p>
    </div>
  </BottomSheet>
</template>
