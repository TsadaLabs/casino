<script setup lang="ts">
const props = withDefaults(defineProps<{
  progressLabel?: string | null
  rankProgressPercent: number
  lifetimeXp: number
  rankName?: string | null
  nextRankName?: string | null
}>(), {
  progressLabel: 'Max rank reached',
  rankName: 'Bronze',
  nextRankName: null,
})
</script>

<template>
  <article class="rounded-xl border border-slate-800 bg-slate-950/60 p-4">
    <div class="flex items-start justify-between gap-4">
      <div>
        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">
          XP Progress
        </p>
        <h2 class="mt-1 text-lg font-semibold text-white">
          {{ props.progressLabel ?? 'Max rank reached' }}
        </h2>
      </div>
      <div class="shrink-0 text-right">
        <p class="text-2xl font-bold text-emerald-300">
          {{ props.rankProgressPercent }}%
        </p>
        <p class="text-xs text-slate-500">
          {{ props.lifetimeXp.toLocaleString() }} XP
        </p>
      </div>
    </div>

    <div class="mt-4 h-3 overflow-hidden rounded-full bg-slate-800">
      <div
        class="h-full rounded-full bg-emerald-400 transition-[width]"
        :style="{ width: `${props.rankProgressPercent}%` }"
      />
    </div>

    <div class="mt-2 flex items-center justify-between text-xs text-slate-400">
      <span>{{ props.rankName ?? 'Bronze' }}</span>
      <span>{{ props.nextRankName ?? 'Top rank' }}</span>
    </div>
  </article>
</template>
