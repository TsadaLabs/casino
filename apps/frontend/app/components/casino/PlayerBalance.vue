<script setup lang="ts">
import { usePlayerWallets } from '~/composables/usePlayerWallets'
import { ref, computed } from 'vue'
import BottomSheet from '~/components/casino/BottomSheet.vue'

const { wallets, selectedWallet, selectWallet } = usePlayerWallets()

const props = withDefaults(defineProps<{
  embedded?: boolean
}>(), {
  embedded: false,
})

const isOpen = ref(false)
const isSelecting = ref(false)
const errorMessage = ref('')

const fundsWallets = computed(() => {
  return wallets.value.filter(wallet => wallet.type === 'funds')
})

const bonusWalletsByCurrencyId = computed(() => {
  const pairs = wallets.value
    .filter(wallet => wallet.type === 'bonus')
    .map(wallet => [wallet.currency_id, wallet] as const)

  return new Map<number, (typeof wallets.value)[number]>(pairs)
})

const currentWallet = computed(() => selectedWallet.value)

const formatMinor = (value: number, precision: number) => {
  const divisor = 10 ** precision
  return (value / divisor).toFixed(precision)
}

const toggle = () => {
  isOpen.value = !isOpen.value
}

const handleSelectWallet = async (walletId: number) => {
  if (isSelecting.value) {
    return
  }

  isSelecting.value = true
  errorMessage.value = ''

  try {
    await selectWallet(walletId)
    isOpen.value = false
  } catch {
    errorMessage.value = 'Failed to select wallet.'
  } finally {
    isSelecting.value = false
  }
}
</script>

<template>
  <div class="relative">
    <button
      class="flex items-center gap-2 px-3 py-1.5 text-sm text-slate-200 transition"
      :class="props.embedded
        ? 'border-r border-slate-700 hover:bg-slate-800/70'
        : 'rounded-lg border border-slate-700 hover:border-slate-500'"
      type="button"
      @click="toggle"
    >
      <template v-if="currentWallet">
        <span>{{ currentWallet.currency.symbol ?? '' }}</span>
        <span>{{ formatMinor(currentWallet.balance_minor, currentWallet.currency.precision) }}</span>
      </template>
      <template v-else>
        <span>No wallets</span>
      </template>
      <span :class="isOpen ? 'rotate-180' : ''" class="transition">▾</span>
    </button>

    <div
      v-if="isOpen"
      class="absolute right-0 z-30 mt-2 hidden w-[min(22rem,calc(100vw-1rem))] rounded-lg border border-slate-700 bg-slate-900 p-2 shadow-xl sm:block"
    >
      <template v-if="fundsWallets.length > 0">
        <button
          v-for="wallet in fundsWallets"
          :key="wallet.id"
          type="button"
          class="mb-1 w-full rounded-md border px-3 py-2 text-left text-sm last:mb-0"
          :class="wallet.id === currentWallet?.id ? 'border-emerald-500/70 bg-emerald-500/10' : 'border-slate-800 hover:border-slate-600'"
          :disabled="isSelecting"
          @click="handleSelectWallet(wallet.id)"
        >
          <div class="flex items-center justify-between">
            <span class="font-semibold text-slate-100">{{ wallet.currency.code }} {{ wallet.currency.symbol ?? '' }}</span>
            <span v-if="wallet.id === currentWallet?.id" class="text-xs text-emerald-400">selected</span>
          </div>
          <div class="mt-1 text-slate-300">
            <div>Funds: {{ formatMinor(wallet.balance_minor, wallet.currency.precision) }}</div>
            <div v-if="bonusWalletsByCurrencyId.get(wallet.currency_id)?.balance_minor">
              Bonus: {{ formatMinor(bonusWalletsByCurrencyId.get(wallet.currency_id)?.balance_minor ?? 0, wallet.currency.precision) }}
            </div>
          </div>
        </button>
      </template>
      <div v-else class="px-3 py-2 text-sm text-slate-400">
        No wallets available
      </div>
      <p v-if="errorMessage" class="mt-2 px-3 text-xs text-rose-400">
        {{ errorMessage }}
      </p>
    </div>

    <BottomSheet :open="isOpen" title="Select wallet" @close="isOpen = false">
      <template v-if="fundsWallets.length > 0">
        <button
          v-for="wallet in fundsWallets"
          :key="wallet.id"
          type="button"
          class="mb-2 w-full rounded-xl border px-4 py-3 text-left text-sm last:mb-0"
          :class="wallet.id === currentWallet?.id ? 'border-emerald-500/70 bg-emerald-500/10' : 'border-slate-800 bg-slate-950/40 active:border-slate-600'"
          :disabled="isSelecting"
          @click="handleSelectWallet(wallet.id)"
        >
          <div class="flex items-center justify-between gap-3">
            <span class="font-semibold text-slate-100">{{ wallet.currency.code }} {{ wallet.currency.symbol ?? '' }}</span>
            <span v-if="wallet.id === currentWallet?.id" class="text-xs font-medium text-emerald-400">selected</span>
          </div>
          <div class="mt-2 text-slate-300">
            <div>Funds: {{ formatMinor(wallet.balance_minor, wallet.currency.precision) }}</div>
            <div v-if="bonusWalletsByCurrencyId.get(wallet.currency_id)?.balance_minor">
              Bonus: {{ formatMinor(bonusWalletsByCurrencyId.get(wallet.currency_id)?.balance_minor ?? 0, wallet.currency.precision) }}
            </div>
          </div>
        </button>
      </template>
      <div v-else class="rounded-xl border border-slate-800 px-4 py-3 text-sm text-slate-400">
        No wallets available
      </div>
      <p v-if="errorMessage" class="mt-3 px-1 text-xs text-rose-400">
        {{ errorMessage }}
      </p>
    </BottomSheet>
  </div>
</template>
