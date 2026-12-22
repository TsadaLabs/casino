<script lang="ts">
import { sharedResource } from '~/composables/usePublicData'

type PublicBonus = {
  id: number
  code: string
  name: string
  description: string | null
  type: string
  status: string
  currency: {
    id: number
    code: string
    name: string
    symbol: string | null
  } | null
  amount_minor: number | null
  percentage: number | null
  max_bonus_amount_minor: number | null
  min_deposit_amount_minor: number | null
  wagering_multiplier: number | null
  validity_hours: number | null
  bonus_config_json: Record<string, unknown> | null
}

type PublicBonusResponse = {
  data: PublicBonus[]
}

const promotionPage = sharedResource<PublicBonusResponse>('/api/public/bonuses?per_page=100', 60_000)
</script>

<script setup lang="ts">
import { computed } from 'vue'

void promotionPage.start()
const { data, pending, error } = promotionPage

const bonuses = computed(() => data.value?.data ?? [])

const formatBonusType = (value: string): string => value
  .split('_')
  .map(part => part.charAt(0).toUpperCase() + part.slice(1))
  .join(' ')
</script>

<template>
  <main class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8">
    <div class="mb-5 flex items-center justify-between">
      <h1 class="text-xl font-bold sm:text-2xl">Promotions</h1>
      <RouterLink to="/" class="text-sm text-emerald-400 hover:text-emerald-300">Back to home</RouterLink>
    </div>

    <p class="mb-6 text-sm text-slate-400">
      Explore currently active bonuses.
    </p>

    <div v-if="error" class="rounded-lg border border-red-500/40 bg-red-950/30 p-3 text-sm text-red-200">
      Failed to load active bonuses.
    </div>

    <div v-else-if="pending" class="text-sm text-slate-400">
      Loading active bonuses...
    </div>

    <div v-else-if="bonuses.length === 0" class="rounded-lg border border-slate-800 bg-slate-900 p-5 text-sm text-slate-400">
      No active bonuses available right now.
    </div>

    <div v-else class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
      <article
        v-for="bonus in bonuses"
        :key="bonus.id"
        class="rounded-xl border border-slate-800 bg-slate-900 p-5"
      >
        <div class="flex items-center justify-between gap-3">
          <h2 class="text-base font-semibold text-white">{{ bonus.name }}</h2>
          <span class="rounded-full border border-emerald-500/40 bg-emerald-500/10 px-2 py-0.5 text-xs font-medium text-emerald-300">
            {{ formatBonusType(bonus.type) }}
          </span>
        </div>

        <p class="mt-1 text-xs text-slate-400">{{ bonus.code }}</p>

        <p v-if="bonus.description" class="mt-3 text-sm text-slate-300">
          {{ bonus.description }}
        </p>

        <dl class="mt-4 grid grid-cols-2 gap-x-3 gap-y-2 text-sm text-slate-300">
          <div>
            <dt class="text-xs uppercase tracking-wide text-slate-500">Amount</dt>
            <dd>{{ bonus.amount_minor ?? '-' }}</dd>
          </div>
          <div>
            <dt class="text-xs uppercase tracking-wide text-slate-500">Percent</dt>
            <dd>{{ bonus.percentage ?? '-' }}</dd>
          </div>
          <div>
            <dt class="text-xs uppercase tracking-wide text-slate-500">Min Deposit</dt>
            <dd>{{ bonus.min_deposit_amount_minor ?? '-' }}</dd>
          </div>
          <div>
            <dt class="text-xs uppercase tracking-wide text-slate-500">Max Bonus</dt>
            <dd>{{ bonus.max_bonus_amount_minor ?? '-' }}</dd>
          </div>
          <div>
            <dt class="text-xs uppercase tracking-wide text-slate-500">Wagering</dt>
            <dd>{{ bonus.wagering_multiplier ?? '-' }}</dd>
          </div>
          <div>
            <dt class="text-xs uppercase tracking-wide text-slate-500">Validity (h)</dt>
            <dd>{{ bonus.validity_hours ?? '-' }}</dd>
          </div>
          <div class="col-span-2">
            <dt class="text-xs uppercase tracking-wide text-slate-500">Currency</dt>
            <dd>{{ bonus.currency?.code ?? '-' }}</dd>
          </div>
        </dl>
      </article>
    </div>
  </main>
</template>
