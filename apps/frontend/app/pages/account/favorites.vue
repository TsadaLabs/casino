<script setup lang="ts">
import { IconHeart, IconHeartFilled } from '@tabler/icons-vue'
import { computed, watch } from 'vue'
import { trackFavorite, useGameFavorites } from '~/composables/useGameFavorites'
import { resolveGameImageUrl, gameImageSrcset } from '~/utils/gameImage'

const { page, pending, removed, change, error, refresh } = useGameFavorites()
const games = computed(() => page.value?.data.map(game => ({
  ...game,
  cover: resolveGameImageUrl(game),
  srcset: gameImageSrcset(game),
})))
watch(page, () => trackFavorite({ event_type: 'favorites.viewed', surface: 'account' }), { once: true, flush: 'post' })
</script>

<template>
  <section aria-labelledby="favorites-heading" :aria-busy="pending">
    <h2 id="favorites-heading" class="mb-4 text-2xl font-bold tracking-tight text-white">Favorites</h2>
    <div aria-live="polite">
      <p v-if="error" class="mb-3 text-sm text-slate-300">
        {{ error }}
        <button type="button" class="min-h-11 px-2 font-semibold text-emerald-300" @click="refresh()">Retry</button>
      </p>
      <p v-else-if="removed" class="mb-3 flex items-center justify-between gap-3 rounded-xl bg-slate-800 px-4 text-sm">
        <span class="min-w-0 break-words">{{ removed.name }} removed.</span>
        <button type="button" class="min-h-11 font-semibold text-emerald-300" :disabled="pending" @click="change(removed, true)">Undo</button>
      </p>
      <p v-else-if="!page && pending" class="text-slate-400">Loading favorites…</p>
    </div>
    <ul v-if="games?.length" class="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
      <li v-for="game in games" :key="game.id" class="flex items-center gap-2 rounded-xl bg-slate-900 p-2 ring-1 ring-inset ring-slate-800">
        <RouterLink :to="{ name: 'game', params: { slug: game.slug } }" class="flex min-h-14 min-w-0 flex-1 items-center gap-3 rounded-lg font-semibold hover:text-emerald-300">
          <img
            v-if="game.cover" :src="game.cover" :srcset="game.srcset"
            sizes="88px" alt="" loading="lazy" class="h-16 w-[28%] max-w-[88px] rounded-lg object-contain"
          >
          <span class="min-w-0 break-words">{{ game.name }}</span>
        </RouterLink>
        <button
          type="button" :aria-label="'Remove ' + game.name + ' from favorites'" :disabled="pending"
          class="grid size-11 shrink-0 place-items-center rounded-xl text-emerald-400 hover:bg-slate-800 disabled:opacity-60"
          @click="change(game, false)"
        >
          <IconHeartFilled :size="21" aria-hidden="true" />
        </button>
      </li>
    </ul>
    <div v-else-if="page && !error && !pending" class="rounded-xl border border-slate-800 p-6 text-center">
      <IconHeart class="mx-auto text-emerald-400" :size="30" aria-hidden="true" />
      <p class="mt-3 font-semibold">No favorites to show</p>
      <p class="mt-1 text-sm text-slate-400">Tap the heart on a game page to save it here.</p>
      <RouterLink to="/" class="mt-4 inline-flex min-h-11 items-center font-semibold text-emerald-300">Browse games →</RouterLink>
    </div>
    <nav v-if="page?.meta.prev_cursor || page?.meta.next_cursor" aria-label="Favorites pages" class="mt-4 flex gap-4">
      <button v-if="page.meta.prev_cursor" type="button" :disabled="pending" class="min-h-11 text-emerald-300" @click="refresh(page.meta.prev_cursor)">Previous</button>
      <button v-if="page.meta.next_cursor" type="button" :disabled="pending" class="ml-auto min-h-11 text-emerald-300" @click="refresh(page.meta.next_cursor)">Next</button>
    </nav>
  </section>
</template>
