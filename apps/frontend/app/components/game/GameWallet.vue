<script setup lang="ts">
import { computed } from 'vue'
import { usePlayerWallets } from '~/composables/usePlayerWallets'

defineProps<{ disabled: boolean }>()
const currencyId = defineModel<number>()
const { wallets } = usePlayerWallets()
const funds = computed(() => wallets.value.filter(w => w.type === 'funds' && w.currency.is_enabled))
</script>

<template>
  <label class="flex min-h-11 items-center justify-between gap-2 text-sm text-slate-300">
    Test wallet
    <select v-model="currencyId" :disabled="disabled || !funds.length"
      class="h-10 rounded-lg border border-slate-700 bg-slate-900 px-2 text-base font-semibold text-white disabled:text-slate-300">
      <option v-if="!funds.length" disabled>No wallet</option>
      <option v-for="wallet in funds" :key="wallet.id" :value="wallet.currency_id">{{ wallet.currency.code }}</option>
    </select>
  </label>
</template>
