<script setup lang="ts">
import { gameImageSrcset, resolveGameImageUrl } from '~/utils/gameImage'
import { ref, computed } from 'vue'
import type { GameImage } from '~/utils/gameImage'

type GameCardGame = {
  id?: number | string
  name?: string | null
  slug?: string | null
  image_url?: string | null
  images?: GameImage[] | null
  badge?: string | null
}

const props = withDefaults(defineProps<{
  game: GameCardGame
  mode?: 'row' | 'grid'
  fromSearch?: boolean
}>(), {
  mode: 'grid',
})

const imageFailed = ref(false)

const cardClass = computed(() => {
  if (props.mode === 'row') {
    return 'group relative block aspect-[2/3] w-40 min-w-40 overflow-hidden rounded-xl bg-slate-900 outline-none sm:w-44 sm:min-w-44'
  }

  return 'group relative block aspect-[2/3] w-full overflow-hidden rounded-xl bg-slate-900 outline-none'
})

const resolvedTo = computed(() => {
  if (props.game?.slug) {
    if (props.fromSearch) return { name: 'game', params: { slug: props.game.slug }, state: { fromSearch: true } }
    return `/games/${props.game.slug}`
  }

  return undefined
})

const clickableClass = computed(() => {
  if (!resolvedTo.value) {
    return ''
  }

  return 'transition duration-200 ease-out hover:-translate-y-0.5 hover:scale-[1.02] hover:shadow-2xl hover:shadow-black/30 focus-visible:scale-[1.02] focus-visible:ring-2 focus-visible:ring-emerald-400 focus-visible:ring-offset-2 focus-visible:ring-offset-slate-950 motion-reduce:transform-none'
})

const hasImage = computed(() => {
  return Boolean(resolvedImageUrl.value) && !imageFailed.value
})

const resolvedName = computed(() => {
  return props.game?.name ?? ''
})

const accessibleLabel = computed(() => {
  return resolvedName.value ? `Play ${resolvedName.value}` : 'Open game'
})

const resolvedBadge = computed(() => {
  return props.game?.badge ?? undefined
})

const resolvedImageUrl = computed(() => {
  return resolveGameImageUrl(props.game)
})

const resolvedImageSrcset = computed(() => gameImageSrcset(props.game))

const handleImageError = () => {
  imageFailed.value = true
}
</script>

<template>
  <RouterLink
    v-if="resolvedTo"
    :to="resolvedTo"
    :aria-label="accessibleLabel"
    :class="[cardClass, clickableClass]"
  >
    <img
      v-if="hasImage"
      :src="resolvedImageUrl ?? undefined"
      :srcset="resolvedImageSrcset"
      sizes="(max-width: 639px) 160px, 176px"
      alt=""
      class="h-full w-full object-cover transition duration-300 ease-out group-hover:brightness-90 group-focus-visible:brightness-90 motion-reduce:transition-none"
      loading="lazy"
      decoding="async"
      @error="handleImageError"
    >
    <span
      v-if="resolvedBadge"
      class="absolute left-2 top-2 rounded-full bg-emerald-950/85 px-2 py-0.5 text-[11px] font-semibold text-emerald-200 shadow-sm"
    >
      {{ resolvedBadge }}
    </span>
  </RouterLink>

  <article v-else :class="cardClass" :aria-label="resolvedName || undefined">
    <img
      v-if="hasImage"
      :src="resolvedImageUrl ?? undefined"
      :srcset="resolvedImageSrcset"
      sizes="(max-width: 639px) 50vw, (max-width: 1279px) 33vw, 17vw"
      :alt="resolvedName"
      class="h-full w-full object-cover"
      loading="lazy"
      decoding="async"
      @error="handleImageError"
    >
    <span
      v-if="resolvedBadge"
      class="absolute left-2 top-2 rounded-full bg-emerald-950/85 px-2 py-0.5 text-[11px] font-semibold text-emerald-200 shadow-sm"
    >
      {{ resolvedBadge }}
    </span>
  </article>
</template>
