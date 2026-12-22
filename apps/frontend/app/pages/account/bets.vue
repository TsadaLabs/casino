<script setup lang="ts">
import { ofetch } from 'ofetch'
import { config } from '~/config'
import { usePlayerAuth } from '~/composables/usePlayerAuth'
import { ref, onMounted } from 'vue'

const { authHeader } = usePlayerAuth()

type PlayerBet = {
  id: number
  provider_id: number
  provider: string
  currency_id: number | null
  currency_code: string
  game_id: number | null
  session_id: number | null
  status: string
  is_closed: boolean
  bet: string
  payout: string
  bet_minor: number
  payout_minor: number
  started_at: string | null
  last_transaction_at: string | null
}

type PlayerBetsResponse = {
  data: PlayerBet[]
}

const bets = ref<PlayerBet[]>([])
const isLoading = ref(false)
const loadError = ref<string | null>(null)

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

const formatAmount = (amount: string, currencyCode: string) => {
  return `${amount} ${currencyCode}`
}

const fetchBets = async () => {
  isLoading.value = true
  loadError.value = null

  try {
    const response = await ofetch<PlayerBetsResponse>('/api/player/bets', {
      method: 'GET',
      baseURL: config.apiBaseUrl,
      headers: authHeader.value.Authorization
        ? { Authorization: authHeader.value.Authorization }
        : undefined,
    })

    bets.value = response.data ?? []
  } catch {
    bets.value = []
    loadError.value = 'Failed to load bets. Please try again.'
  } finally {
    isLoading.value = false
  }
}

onMounted(() => {
  fetchBets()
})
</script>

<template>
  <div>
        <div
          v-if="isLoading"
          class="rounded-xl border border-slate-800 bg-slate-950/60 p-6 text-sm text-slate-400"
        >
          Loading bets...
        </div>

        <div
          v-else-if="loadError"
          class="rounded-xl border border-rose-800/60 bg-rose-950/30 p-6 text-sm text-rose-300"
        >
          {{ loadError }}
        </div>

        <div
          v-else-if="bets.length === 0"
          class="rounded-xl border border-slate-800 bg-slate-950/60 p-6 text-sm text-slate-400"
        >
          No bets yet.
        </div>

        <div v-else class="overflow-hidden rounded-xl border border-slate-800 bg-slate-950/60">
          <table class="min-w-full divide-y divide-slate-800 text-sm">
            <thead class="bg-slate-900/70 text-left text-xs uppercase tracking-wide text-slate-400">
              <tr>
                <th class="px-4 py-3">ID</th>
                <th class="px-4 py-3">Provider</th>
                <th class="px-4 py-3">Game ID</th>
                <th class="px-4 py-3">Session</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Bet</th>
                <th class="px-4 py-3">Payout</th>
                <th class="px-4 py-3">Last transaction</th>
              </tr>
            </thead>

            <tbody class="divide-y divide-slate-800 text-slate-200">
              <tr v-for="bet in bets" :key="bet.id" class="hover:bg-slate-900/40">
                <td class="px-4 py-3">#{{ bet.id }}</td>
                <td class="px-4 py-3">{{ bet.provider || `#${bet.provider_id}` }}</td>
                <td class="px-4 py-3">{{ bet.game_id ?? '-' }}</td>
                <td class="px-4 py-3">{{ bet.session_id ?? '-' }}</td>
                <td class="px-4 py-3">
                  <span
                    class="rounded-md border px-2 py-1 text-xs"
                    :class="bet.is_closed
                      ? 'border-slate-600 bg-slate-800 text-slate-300'
                      : 'border-emerald-500/50 bg-emerald-500/10 text-emerald-300'"
                  >
                    {{ bet.status }}
                  </span>
                </td>
                <td class="px-4 py-3">{{ formatAmount(bet.bet, bet.currency_code) }}</td>
                <td class="px-4 py-3">{{ formatAmount(bet.payout, bet.currency_code) }}</td>
                <td class="px-4 py-3 text-slate-400">{{ formatDateTime(bet.last_transaction_at) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
  </div>
</template>
