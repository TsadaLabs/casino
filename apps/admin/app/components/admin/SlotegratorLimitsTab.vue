<script setup lang="ts">
type MerchantLimit = {
  amount: string
  currency: string
  providers: string[]
}

type MerchantFreespinLimit = {
  quantity: number
  currency: string
  providers: string[]
}

type LimitsResponse = {
  data: MerchantLimit[]
}

type FreespinLimitsResponse = {
  data: MerchantFreespinLimit[]
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const requestHeaders = computed(() => (authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined))

const limits = ref<MerchantLimit[]>([])
const freespinLimits = ref<MerchantFreespinLimit[]>([])

const isLoadingLimits = ref(false)
const isLoadingFreespinLimits = ref(false)

const limitsErrorMessage = ref('')
const freespinErrorMessage = ref('')

const loadLimits = async () => {
  isLoadingLimits.value = true
  limitsErrorMessage.value = ''

  try {
    const response = await $fetch<LimitsResponse>('/api/admin/providers/slotegrator/limits', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
    })

    limits.value = response.data ?? []
  } catch (error) {
    limitsErrorMessage.value = 'Failed to load merchant limits.'
    console.error(error)
  } finally {
    isLoadingLimits.value = false
  }
}

const loadFreespinLimits = async () => {
  isLoadingFreespinLimits.value = true
  freespinErrorMessage.value = ''

  try {
    const response = await $fetch<FreespinLimitsResponse>('/api/admin/providers/slotegrator/free-spins', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
    })

    freespinLimits.value = response.data ?? []
  } catch (error) {
    freespinErrorMessage.value = 'Failed to load merchant freespin limits.'
    console.error(error)
  } finally {
    isLoadingFreespinLimits.value = false
  }
}

const refreshData = async () => {
  await Promise.all([loadLimits(), loadFreespinLimits()])
}

onMounted(async () => {
  await refreshData()
})
</script>

<template>
  <div class="space-y-4">
    <div class="flex justify-end">
      <button
        type="button"
        class="rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-60"
        :disabled="isLoadingLimits || isLoadingFreespinLimits"
        @click="refreshData"
      >
        Refresh
      </button>
    </div>

    <section class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
      <h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-300">Merchant limits</h3>

      <div v-if="limitsErrorMessage" class="mt-3 rounded-md border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs text-rose-300">
        {{ limitsErrorMessage }}
      </div>

      <div v-else-if="isLoadingLimits" class="mt-3 rounded-md border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs text-zinc-400">
        Loading merchant limits...
      </div>

      <div v-else-if="limits.length === 0" class="mt-3 rounded-md border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs text-zinc-400">
        No limits found.
      </div>

      <div v-else class="mt-3 overflow-x-auto rounded-md border border-zinc-800">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-900/60 text-zinc-300">
            <tr>
              <th class="px-3 py-2 font-medium">Amount</th>
              <th class="px-3 py-2 font-medium">Currency</th>
              <th class="px-3 py-2 font-medium">Providers</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="(limit, index) in limits" :key="`${limit.currency}-${index}`" class="bg-zinc-950/20">
              <td class="px-3 py-2">{{ limit.amount }}</td>
              <td class="px-3 py-2">{{ limit.currency }}</td>
              <td class="px-3 py-2">{{ limit.providers.join(', ') || '-' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
      <h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-300">Merchant freespin limits</h3>

      <div v-if="freespinErrorMessage" class="mt-3 rounded-md border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs text-rose-300">
        {{ freespinErrorMessage }}
      </div>

      <div v-else-if="isLoadingFreespinLimits" class="mt-3 rounded-md border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs text-zinc-400">
        Loading merchant freespin limits...
      </div>

      <div v-else-if="freespinLimits.length === 0" class="mt-3 rounded-md border border-zinc-800 bg-zinc-900/50 px-3 py-2 text-xs text-zinc-400">
        No freespin limits found.
      </div>

      <div v-else class="mt-3 overflow-x-auto rounded-md border border-zinc-800">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-900/60 text-zinc-300">
            <tr>
              <th class="px-3 py-2 font-medium">Quantity</th>
              <th class="px-3 py-2 font-medium">Currency</th>
              <th class="px-3 py-2 font-medium">Providers</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="(limit, index) in freespinLimits" :key="`${limit.currency}-${index}`" class="bg-zinc-950/20">
              <td class="px-3 py-2">{{ limit.quantity }}</td>
              <td class="px-3 py-2">{{ limit.currency }}</td>
              <td class="px-3 py-2">{{ limit.providers.join(', ') || '-' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
