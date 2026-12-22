<script setup lang="ts">
import { ofetch } from 'ofetch'
import { config } from '~/config'
import { usePlayerAuth } from '~/composables/usePlayerAuth'
import { ref, onMounted } from 'vue'

type PlayerBonus = {
  id: number
  status: string
  is_claimable: boolean
  bonus_amount_minor: number
  bonus_balance_minor: number
  locked_winnings_minor: number
  wagering_multiplier: number | string | null
  wagering_required_minor: number
  wagering_completed_minor: number
  activated_at: string | null
  expires_at: string | null
  completed_at: string | null
  cancelled_at: string | null
  cancel_reason: string | null
  bonus?: {
    id: number
    code: string
    name: string
    type: string
  } | null
  currency?: {
    id: number
    code: string
    name: string
    symbol: string | null
  } | null
  snapshot_json?: {
    wallet_mode?: string | null
    bonus_mode?: string | null
    win_mode?: string | null
    completion_mode?: string | null
  } | null
}

type PlayerBonusesResponse = {
  data: PlayerBonus[]
}

type PlayerBonusActionResponse = {
  message?: string
  data: PlayerBonus
}

const { authHeader } = usePlayerAuth()

const bonuses = ref<PlayerBonus[]>([])
const isLoading = ref(false)
const loadError = ref<string | null>(null)
const actionError = ref<string | null>(null)
const cancellingBonusId = ref<number | null>(null)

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

const formatMinor = (value: number, precision = 2) => {
  return (value / (10 ** precision)).toFixed(precision)
}

const wageringProgress = (bonus: PlayerBonus) => {
  if (bonus.wagering_required_minor <= 0) {
    return 'No wagering'
  }

  return `${formatMinor(bonus.wagering_completed_minor)} / ${formatMinor(bonus.wagering_required_minor)}`
}

const fetchBonuses = async () => {
  isLoading.value = true
  loadError.value = null

  try {
    const response = await ofetch<PlayerBonusesResponse>('/api/player/bonuses', {
      method: 'GET',
      baseURL: config.apiBaseUrl,
      headers: authHeader.value.Authorization
        ? { Authorization: authHeader.value.Authorization }
        : undefined,
    })

    bonuses.value = response.data ?? []
  } catch {
    bonuses.value = []
    loadError.value = 'Failed to load bonuses. Please try again.'
  } finally {
    isLoading.value = false
  }
}

const canCancelBonus = (bonus: PlayerBonus) => ['offered', 'pending', 'active'].includes(bonus.status)

const replaceBonusInList = (nextBonus: PlayerBonus) => {
  bonuses.value = bonuses.value.map((bonus) => bonus.id === nextBonus.id ? nextBonus : bonus)
}

const cancelBonus = async (bonus: PlayerBonus) => {
  if (!canCancelBonus(bonus) || cancellingBonusId.value !== null) {
    return
  }

  const confirmed = window.confirm(
    bonus.status === 'active'
      ? 'Cancel this active bonus? This will stop the current bonus and may activate the next pending bonus.'
      : 'Cancel this bonus offer?'
  )

  if (!confirmed) {
    return
  }

  cancellingBonusId.value = bonus.id
  actionError.value = null

  try {
    const response = await ofetch<PlayerBonusActionResponse>(`/api/player/bonuses/${bonus.id}/cancel`, {
      method: 'POST',
      baseURL: config.apiBaseUrl,
      headers: authHeader.value.Authorization
        ? { Authorization: authHeader.value.Authorization }
        : undefined,
    })

    replaceBonusInList(response.data)
    await fetchBonuses()
  } catch (error: any) {
    actionError.value = error?.data?.message || 'Failed to cancel bonus. Please try again.'
  } finally {
    cancellingBonusId.value = null
  }
}

onMounted(() => {
  fetchBonuses()
})
</script>

<template>
  <div>
        <div
          v-if="isLoading"
          class="rounded-xl border border-slate-800 bg-slate-950/60 p-6 text-sm text-slate-400"
        >
          Loading bonuses...
        </div>

        <div
          v-else-if="loadError"
          class="rounded-xl border border-rose-800/60 bg-rose-950/30 p-6 text-sm text-rose-300"
        >
          {{ loadError }}
        </div>

        <div
          v-else-if="actionError"
          class="rounded-xl border border-rose-800/60 bg-rose-950/30 p-6 text-sm text-rose-300"
        >
          {{ actionError }}
        </div>

        <div
          v-else-if="bonuses.length === 0"
          class="rounded-xl border border-slate-800 bg-slate-950/60 p-6 text-sm text-slate-400"
        >
          No bonuses yet.
        </div>

        <div v-else class="space-y-4">
          <article
            v-for="bonus in bonuses"
            :key="bonus.id"
            class="rounded-xl border border-slate-800 bg-slate-950/60 p-5"
          >
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div>
                <h2 class="text-lg font-semibold text-white">
                  {{ bonus.bonus?.name ?? `Bonus #${bonus.id}` }}
                </h2>
                <p class="mt-1 text-sm text-slate-400">
                  {{ bonus.bonus?.type ?? 'unknown' }} · {{ bonus.currency?.code ?? '-' }}
                </p>
              </div>

              <span
                class="rounded-md border px-2 py-1 text-xs font-medium"
                :class="bonus.status === 'active'
                  ? 'border-emerald-500/50 bg-emerald-500/10 text-emerald-300'
                  : bonus.status === 'offered'
                    ? 'border-amber-500/50 bg-amber-500/10 text-amber-200'
                  : 'border-slate-700 bg-slate-900 text-slate-300'"
              >
                {{ bonus.status }}
              </span>
            </div>

            <div v-if="canCancelBonus(bonus)" class="mt-4 flex justify-end">
              <button
                type="button"
                class="rounded-lg border border-rose-500/40 bg-rose-500/10 px-3 py-2 text-sm font-medium text-rose-200 transition hover:bg-rose-500/20 disabled:cursor-not-allowed disabled:opacity-60"
                :disabled="cancellingBonusId === bonus.id"
                @click="cancelBonus(bonus)"
              >
                {{ cancellingBonusId === bonus.id ? 'Cancelling...' : 'Cancel Bonus' }}
              </button>
            </div>

            <p
              v-if="bonus.status === 'offered'"
              class="mt-3 rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-sm text-amber-100"
            >
              This bonus is claimable and has not been activated yet. No bonus balance is available until the offer is claimed.
            </p>

            <dl class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
              <div class="rounded-lg border border-slate-800 bg-slate-900/50 p-3">
                <dt class="text-xs uppercase tracking-wide text-slate-500">Bonus Amount</dt>
                <dd class="mt-2 text-sm text-slate-100">
                  {{ formatMinor(bonus.bonus_amount_minor) }} {{ bonus.currency?.code ?? '' }}
                </dd>
              </div>

              <div class="rounded-lg border border-slate-800 bg-slate-900/50 p-3">
                <dt class="text-xs uppercase tracking-wide text-slate-500">Bonus Balance</dt>
                <dd class="mt-2 text-sm text-slate-100">
                  {{ formatMinor(bonus.bonus_balance_minor) }} {{ bonus.currency?.code ?? '' }}
                </dd>
              </div>

              <div class="rounded-lg border border-slate-800 bg-slate-900/50 p-3">
                <dt class="text-xs uppercase tracking-wide text-slate-500">Locked Winnings</dt>
                <dd class="mt-2 text-sm text-slate-100">
                  {{ formatMinor(bonus.locked_winnings_minor) }} {{ bonus.currency?.code ?? '' }}
                </dd>
              </div>

              <div class="rounded-lg border border-slate-800 bg-slate-900/50 p-3">
                <dt class="text-xs uppercase tracking-wide text-slate-500">Wagering</dt>
                <dd class="mt-2 text-sm text-slate-100">
                  {{ wageringProgress(bonus) }}
                </dd>
              </div>
            </dl>

            <dl class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4 text-sm">
              <div>
                <dt class="text-slate-500">Activated</dt>
                <dd class="mt-1 text-slate-200">{{ formatDateTime(bonus.activated_at) }}</dd>
              </div>

              <div>
                <dt class="text-slate-500">Expires</dt>
                <dd class="mt-1 text-slate-200">{{ formatDateTime(bonus.expires_at) }}</dd>
              </div>

              <div>
                <dt class="text-slate-500">Completed</dt>
                <dd class="mt-1 text-slate-200">{{ formatDateTime(bonus.completed_at) }}</dd>
              </div>

              <div>
                <dt class="text-slate-500">Cancelled</dt>
                <dd class="mt-1 text-slate-200">{{ formatDateTime(bonus.cancelled_at) }}</dd>
              </div>
            </dl>

            <div class="mt-4 grid gap-3 lg:grid-cols-2">
              <div class="rounded-lg border border-slate-800 bg-slate-900/50 p-3 text-sm">
                <h3 class="text-xs uppercase tracking-wide text-slate-500">Policy</h3>
                <dl class="mt-3 space-y-2 text-slate-200">
                  <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Wallet Mode</dt>
                    <dd>{{ bonus.snapshot_json?.wallet_mode ?? '-' }}</dd>
                  </div>
                  <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Bonus Mode</dt>
                    <dd>{{ bonus.snapshot_json?.bonus_mode ?? '-' }}</dd>
                  </div>
                  <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Win Mode</dt>
                    <dd>{{ bonus.snapshot_json?.win_mode ?? '-' }}</dd>
                  </div>
                  <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Completion Mode</dt>
                    <dd class="text-right">{{ bonus.snapshot_json?.completion_mode ?? '-' }}</dd>
                  </div>
                </dl>
              </div>

              <div class="rounded-lg border border-slate-800 bg-slate-900/50 p-3 text-sm">
                <h3 class="text-xs uppercase tracking-wide text-slate-500">Details</h3>
                <dl class="mt-3 space-y-2 text-slate-200">
                  <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Claimable</dt>
                    <dd>{{ bonus.is_claimable ? 'yes' : 'no' }}</dd>
                  </div>
                  <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Code</dt>
                    <dd>{{ bonus.bonus?.code ?? '-' }}</dd>
                  </div>
                  <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Type</dt>
                    <dd>{{ bonus.bonus?.type ?? '-' }}</dd>
                  </div>
                  <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Wagering Multiplier</dt>
                    <dd>{{ bonus.wagering_multiplier ?? '-' }}</dd>
                  </div>
                  <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Cancel Reason</dt>
                    <dd class="text-right">{{ bonus.cancel_reason ?? '-' }}</dd>
                  </div>
                </dl>
              </div>
            </div>
          </article>
        </div>
  </div>
</template>
