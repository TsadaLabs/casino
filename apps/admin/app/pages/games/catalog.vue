<script setup lang="ts">
import GamesSectionLayout from '~/components/admin/GamesSectionLayout.vue'

definePageMeta({ layout: 'dashboard' })

const { provider, runs, preview, busy, error, ready, current, active, summary, stage, metrics, refresh, perform, stop } = useCatalogSync()

onMounted(refresh)
onBeforeUnmount(stop)
</script>

<template>
  <GamesSectionLayout>
    <section class="space-y-5 rounded-xl border border-zinc-800 bg-zinc-900 p-5 sm:p-6">
      <header class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
          <img src="/providers/gamingdbx.png" alt="" class="size-11 rounded-lg bg-white object-contain p-1">
          <div>
            <h2 class="text-lg font-semibold text-white">GamingDBX catalog</h2>
            <p class="text-sm text-zinc-400">{{ ready ? 'Manual sync only' : 'Catalog source' }}</p>
          </div>
        </div>
        <NuxtLink v-if="provider" :to="`/providers/${provider.id}`" class="text-sm text-amber-400 hover:text-amber-300">Connection settings</NuxtLink>
      </header>

      <div v-if="error" role="alert" class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-rose-500/10 p-4 text-sm text-rose-300">
        {{ error }}
        <button type="button" class="underline" :disabled="busy" @click="refresh">Refresh</button>
      </div>
      <div v-if="active && current" class="space-y-3 rounded-lg bg-zinc-950/50 p-4" aria-live="polite">
        <div class="flex flex-wrap items-center justify-between gap-2 text-sm text-zinc-200">
          <span>{{ stage }} · {{ current.processed_items.toLocaleString() }} records</span>
          <button type="button" class="text-rose-300 disabled:opacity-50" :disabled="busy || current.status === 'cancelling'" @click="perform('cancel')">Cancel import</button>
        </div>
        <progress v-if="current.total_items" class="block h-2 w-full accent-amber-500" :value="current.progress_percent" max="100">{{ current.progress_percent }}%</progress>
      </div>
      <p v-else-if="!provider && busy" class="text-sm text-zinc-400">Loading catalog status…</p>
      <div v-else-if="!ready" class="space-y-3 text-sm text-zinc-300">
        <p>Save a GamingDBX API key and enable the connection to import games. You can set up game launch later.</p>
        <NuxtLink :to="provider ? `/providers/${provider.id}` : '/providers'" class="inline-block rounded-md bg-amber-500 px-4 py-2 font-medium text-zinc-950">Set up GamingDBX</NuxtLink>
      </div>
      <div v-else class="space-y-4">
        <p v-if="current?.status === 'failed' || current?.status === 'cancelled'" class="text-sm text-amber-300">
          {{ current.status === 'cancelled' ? 'Import cancelled.' : 'Catalog sync failed.' }}
          {{ current.processed_items ? 'Completed pages were saved.' : 'No records were saved in this run.' }}
          {{ current.mode === 'full' ? 'Run a full import again to finish.' : 'Sync changes again to finish.' }}
        </p>
        <div v-if="summary" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
          <NuxtLink v-for="metric in metrics" :key="metric.label" :to="metric.to" class="rounded-lg border border-zinc-800 bg-zinc-950/50 p-4 hover:border-zinc-600">
            <p class="text-sm text-zinc-400">{{ metric.label }}</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-white">{{ metric.value?.toLocaleString() ?? '—' }}</p>
          </NuxtLink>
        </div>
        <p v-if="summary?.uncategorized" class="text-sm text-amber-300">{{ summary.uncategorized }} games need a category.</p>
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-lg border border-zinc-800 p-4">
          <div class="max-w-lg space-y-1">
            <h3 class="font-medium text-white">{{ preview ? `${preview.games_count.toLocaleString()} games across ${preview.studios_count.toLocaleString()} studios` : summary ? 'Update catalog' : 'Build your catalog' }}</h3>
            <p class="text-sm text-zinc-400">Import all studios, games, categories and available artwork. New games stay disabled. Existing activation settings are preserved.</p>
          </div>
          <div class="flex flex-wrap items-center gap-3 text-sm">
            <button v-if="preview" type="button" :disabled="busy" class="text-zinc-300" @click="preview = undefined">Back</button>
            <button v-else-if="summary" type="button" :disabled="busy" class="text-zinc-300" @click="perform('preview')">Full import</button>
            <button type="button" :disabled="busy || preview?.games_count === 0" class="rounded-md bg-amber-500 px-4 py-2 font-medium text-zinc-950 hover:bg-amber-400 disabled:opacity-50" @click="perform(preview ? 'full' : summary ? 'incremental' : 'preview')">
              {{ busy ? 'Loading…' : preview ? 'Import catalog' : summary ? 'Sync changes' : 'Preview catalog' }}
            </button>
          </div>
        </div>
      </div>
    </section>
    <section v-if="runs.length" class="overflow-hidden rounded-xl border border-zinc-800 bg-zinc-900">
      <div class="flex items-center justify-between gap-3 p-5">
        <h3 class="font-medium text-white">Import history</h3>
        <button type="button" class="text-sm text-zinc-300" :disabled="busy" @click="refresh">Refresh</button>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full whitespace-nowrap text-left text-sm text-zinc-300">
          <thead class="bg-zinc-950/40 text-zinc-400">
            <tr><th v-for="label in ['Started', 'Import', 'Status', 'New games', 'Existing games']" :key="label" class="px-5 py-3 font-medium">{{ label }}</th></tr>
          </thead>
          <tbody class="divide-y divide-zinc-800">
            <tr v-for="run in runs" :key="run.id">
              <td class="px-5 py-3">{{ new Date(run.created_at).toLocaleString() }}</td>
              <td class="px-5 py-3">{{ run.mode === 'full' ? 'Full catalog' : 'Changes' }}</td>
              <td class="px-5 py-3 capitalize" :class="{ 'text-emerald-400': run.status === 'completed', 'text-rose-300': run.status === 'failed' }">{{ run.status }}</td>
              <td class="px-5 py-3">{{ run.meta?.created_games ?? '—' }}</td>
              <td class="px-5 py-3">{{ run.meta?.matched_games ?? '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </GamesSectionLayout>
</template>
