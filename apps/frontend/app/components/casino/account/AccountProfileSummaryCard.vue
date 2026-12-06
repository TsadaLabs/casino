<script setup lang="ts">
const props = withDefaults(defineProps<{
  rankAvatarPath?: string | null
  rankName?: string | null
  playerDisplayName?: string | null
  email?: string | null
}>(), {
  rankAvatarPath: '/ranks/bronze.png',
  rankName: 'Bronze',
  playerDisplayName: 'Player',
  email: null,
})

const emit = defineEmits<{
  logout: []
}>()
</script>

<template>
  <article class="flex items-center justify-between gap-4 rounded-xl border border-slate-800 bg-slate-950/60 p-4">
    <div class="flex min-w-0 items-center gap-4">
      <div class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-full border border-emerald-400/40 bg-slate-950">
        <img
          :src="props.rankAvatarPath ?? '/ranks/bronze.png'"
          :alt="`${props.rankName ?? 'Bronze'} rank avatar`"
          class="h-full w-full object-cover"
          width="80"
          height="80"
        >
      </div>

      <div class="min-w-0">
        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-emerald-300">
          {{ props.rankName ?? 'Bronze' }}
        </p>
        <h1 class="mt-1 truncate text-2xl font-bold text-white">
          {{ props.playerDisplayName ?? 'Player' }}
        </h1>
        <p class="mt-1 truncate text-sm text-slate-400">
          {{ props.email ?? '-' }}
        </p>
      </div>
    </div>

    <button
      type="button"
      class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-rose-500/50 bg-rose-500/10 text-rose-200 transition hover:border-rose-400 hover:bg-rose-500/20 focus:outline-none focus:ring-2 focus:ring-rose-400/60 focus:ring-offset-2 focus:ring-offset-slate-950"
      aria-label="Logout"
      title="Logout"
      @click="emit('logout')"
    >
      <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6A2.25 2.25 0 0 0 5.25 5.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15" />
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 12h8.25m0 0-3-3m3 3-3 3" />
      </svg>
    </button>
  </article>
</template>
