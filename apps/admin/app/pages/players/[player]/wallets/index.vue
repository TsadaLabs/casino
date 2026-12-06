<script setup lang="ts">
type Currency = {
  id: number
  code: string
  name: string
  symbol: string
  precision: number
}

type Wallet = {
  id: number
  currency_id: number
  type: 'funds' | 'bonus'
  balance_minor: number
  currency: Currency | null
}

type WalletCollectionResponse = {
  data: Wallet[]
}

const route = useRoute()
const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const playerId = computed(() => String(route.params.player ?? ''))

const wallets = ref<Wallet[]>([])
const isLoading = ref(false)
const errorMessage = ref('')

const formatMinor = (value: number, precision: number): string => {
  return (value / (10 ** precision)).toFixed(precision)
}

const loadWallets = async () => {
  if (!playerId.value) {
    errorMessage.value = 'Player id is missing.'
    return
  }

  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<WalletCollectionResponse>(`/api/admin/players/${playerId.value}/wallets`, {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: {
        ...authHeader.value,
      },
    })

    wallets.value = response.data ?? []
  } catch (error) {
    errorMessage.value = 'Failed to load player wallets.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

onMounted(async () => {
  await loadWallets()
})
</script>

<template>
  <section class="rounded-xl border border-zinc-800 bg-zinc-900">
    <header class="flex items-center justify-between gap-4 border-b border-zinc-800 p-6">
      <h2 class="text-lg font-semibold text-white">Wallets</h2>

      <button
        type="button"
        class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
        :disabled="isLoading"
        @click="loadWallets"
      >
        Refresh
      </button>
    </header>

    <div class="border-b border-zinc-800 px-6 py-3 text-sm text-zinc-400">
      Wallets for player #{{ playerId }}
    </div>

    <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
      Loading wallets...
    </div>

    <div v-else-if="errorMessage" class="p-6">
      <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
        {{ errorMessage }}
      </p>
    </div>

    <div v-else-if="wallets.length === 0" class="p-6 text-sm text-zinc-400">
      No wallets found.
    </div>

    <div v-else class="overflow-x-auto">
      <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
        <thead class="bg-zinc-950/40 text-zinc-300">
          <tr>
            <th class="px-4 py-3 font-medium">Wallet ID</th>
            <th class="px-4 py-3 font-medium">Currency</th>
            <th class="px-4 py-3 font-medium">Type</th>
            <th class="px-4 py-3 font-medium">Balance</th>
            <th class="px-4 py-3 font-medium">Minor Units</th>
            <th class="px-4 py-3 font-medium">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-zinc-800 text-zinc-100">
          <tr v-for="wallet in wallets" :key="wallet.id" class="hover:bg-zinc-800/40">
            <td class="px-4 py-3">{{ wallet.id }}</td>
            <td class="px-4 py-3">
              {{ wallet.currency?.code ?? `#${wallet.currency_id}` }}
            </td>
            <td class="px-4 py-3">
              <span
                :class="wallet.type === 'bonus' ? 'text-violet-300' : 'text-emerald-300'"
              >
                {{ wallet.type }}
              </span>
            </td>
            <td class="px-4 py-3">
              <NuxtLink
                :to="`/players/${playerId}/wallets/${wallet.id}`"
                class="text-amber-400 hover:text-amber-300"
              >
                {{ formatMinor(wallet.balance_minor, wallet.currency?.precision ?? 2) }}
              </NuxtLink>
            </td>
            <td class="px-4 py-3 text-zinc-400">
              {{ wallet.balance_minor }}
            </td>
            <td class="px-4 py-3">
              <NuxtLink
                :to="`/players/${playerId}/wallets/${wallet.id}`"
                class="inline-flex rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-200 hover:bg-zinc-800"
              >
                Ledger
              </NuxtLink>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>