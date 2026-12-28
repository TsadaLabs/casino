<script setup lang="ts">
import { IconChevronLeft, IconChevronRight, IconHeartFilled } from '@tabler/icons-vue'
import { computed, ref, watch } from 'vue'
import { trackFavorite, useGameFavorites } from '~/composables/useGameFavorites'
import { gameImageSrcset, resolveGameImageUrl } from '~/utils/gameImage'

const props = defineProps<{ limit: number }>()
const { page, error } = useGameFavorites({ limit: () => props.limit })
const games = computed(() => error.value ? [] : (page.value?.data ?? []).slice(0, props.limit).map(game => ({
  ...game, src: resolveGameImageUrl(game), srcset: gameImageSrcset(game),
})))
const artwork = ref<Record<number, 'wide' | 'missing'>>({})
function classify(id: number, event: Event) {
  const image = event.target as HTMLImageElement
  if (image.naturalWidth > image.naturalHeight) artwork.value[id] = 'wide'
  else delete artwork.value[id]
}

const track = ref<HTMLElement>()
const canGoBack = ref(false)
const canGoForward = ref(false)

function updateEdges() {
  const el = track.value
  if (!el) return
  canGoBack.value = el.scrollLeft > 1
  canGoForward.value = el.scrollLeft + el.clientWidth < el.scrollWidth - 1
}

function move(direction: number) {
  const el = track.value
  if (!el) return
  el.scrollBy({ left: direction * el.clientWidth, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' })
}

let viewed = false
watch(track, (el, _, cleanup) => {
  if (!el) return
  const resize = new ResizeObserver(updateEdges)
  resize.observe(el)
  let inView = false
  function recordView() {
    if (viewed || !inView || el !== track.value || !games.value.length || document.visibilityState !== 'visible') return
    viewed = true
    trackFavorite({ event_type: 'favorites.viewed', surface: 'lobby', visible_games_count: games.value.length })
    observer.disconnect()
  }
  const observer = new IntersectionObserver(([entry]) => {
    inView = !!entry && entry.intersectionRatio >= 0.5
    recordView()
  }, { threshold: 0.5 })
  if (!viewed) observer.observe(el)
  document.addEventListener('visibilitychange', recordView)
  cleanup(() => {
    resize.disconnect()
    observer.disconnect()
    document.removeEventListener('visibilitychange', recordView)
  })
}, { flush: 'post' })
watch(games, updateEdges, { flush: 'post' })
</script>

<template>
  <section v-if="games.length" aria-label="Favorites" class="mx-auto max-w-7xl px-4 pt-5 sm:px-6 lg:px-8">
    <div class="mb-3 flex items-center gap-2">
      <IconHeartFilled class="text-emerald-400" :size="19" aria-hidden="true" />
      <h3 class="mr-auto text-base font-semibold sm:text-lg">Favorites</h3>
      <RouterLink
        to="/account/favorites" class="-my-3.5 py-3.5 text-xs uppercase tracking-wider text-emerald-400 hover:underline"
        @click="trackFavorite({ event_type: 'favorites.see_all.clicked', surface: 'lobby', visible_games_count: games.length })"
      >See all</RouterLink>
      <div v-if="canGoBack || canGoForward" class="-my-1 ml-2 hidden gap-1 md:flex">
        <button type="button" aria-label="Previous favorites" :disabled="!canGoBack" @click="move(-1)"
          class="grid size-9 place-items-center rounded-lg bg-slate-800 hover:bg-slate-700 disabled:opacity-40">
          <IconChevronLeft :size="18" />
        </button>
        <button type="button" aria-label="Next favorites" :disabled="!canGoForward" @click="move(1)"
          class="grid size-9 place-items-center rounded-lg bg-slate-800 hover:bg-slate-700 disabled:opacity-40">
          <IconChevronRight :size="18" />
        </button>
      </div>
    </div>
    <div ref="track"
      class="-mr-4 flex snap-x snap-mandatory gap-2.5 overflow-x-auto pb-2 pr-4 [scrollbar-width:none] sm:mr-0 sm:gap-3 sm:pr-0"
      @scroll.passive="updateEdges"
    >
      <RouterLink
        v-for="(game, index) in games" :key="game.id"
        :to="{ name: 'game', params: { slug: game.slug }, state: { favoritePosition: index + 1, favoriteCount: games.length } }"
        :aria-label="game.name" :title="game.name"
        class="relative flex aspect-[3/4] w-[clamp(6.5rem,27vw,7rem)] flex-none snap-start flex-col items-center justify-center overflow-hidden rounded-xl bg-slate-900 transition hover:brightness-110 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-emerald-300 sm:w-32"
      >
        <template v-if="game.src && artwork[game.id] !== 'missing'">
          <img v-if="artwork[game.id] === 'wide'" :src="game.src" :srcset="game.srcset" sizes="128px"
            class="absolute inset-0 size-full object-cover opacity-50 blur-lg" alt="">
          <img :src="game.src" :srcset="game.srcset" sizes="128px" loading="lazy" decoding="async" alt=""
            class="relative w-full" :class="artwork[game.id] === 'wide' ? 'mt-3 min-h-0 flex-1 object-contain' : 'h-full object-cover'"
            @load="classify(game.id, $event)" @error="artwork[game.id] = 'missing'">
        </template>
        <span v-if="!game.src || artwork[game.id]" class="relative grid h-12 w-full place-items-center px-2 pb-1 text-center text-xs font-semibold sm:text-sm">
          <span class="line-clamp-2">{{ game.name }}</span>
        </span>
      </RouterLink>
    </div>
  </section>
</template>
