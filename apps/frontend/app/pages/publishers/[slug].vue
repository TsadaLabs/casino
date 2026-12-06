<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import type { GameImage } from '~/utils/gameImage'

type PublisherItem = {
  id: number
  name: string
  slug: string
  image_url: string | null
  images?: GameImage[]
}

type GameItem = {
  id: number
  publisher_id: number
  name: string
  slug: string
  image_url: string | null
}

type PublisherShowResponse = {
  data: PublisherItem
}

type PublisherGamesResponse = {
  data: GameItem[]
  meta?: {
    next_cursor?: string | null
  }
}

const route = useRoute()
const config = useRuntimeConfig()

const slug = computed(() => String(route.params.slug ?? ''))

const { data: publisherData, pending: publisherPending, error: publisherError } = await useFetch<PublisherShowResponse>(
  () => `/api/public/publishers/${slug.value}`,
  {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    key: () => `publisher-show-${slug.value}`,
    watch: [slug],
  },
)

const { data: gamesData, pending: gamesPending, error: gamesError } = await useFetch<PublisherGamesResponse>(
  () => `/api/public/publishers/${slug.value}/games`,
  {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    key: () => `publisher-games-${slug.value}`,
    watch: [slug],
    query: {
      per_page: 24,
    },
  },
)

const publisherSeoTitle = computed(() => {
  const publisherName = publisherData.value?.data?.name?.trim()

  if (!publisherName) {
    return 'Casino Game Providers | TsadaBet'
  }

  return `${publisherName} Casino Games Online | TsadaBet`
})

const publisherSeoDescription = computed(() => {
  const publisherName = publisherData.value?.data?.name?.trim()

  if (!publisherName) {
    return 'Browse casino game providers and available games at TsadaBet.'
  }

  return `Explore ${publisherName} casino games at TsadaBet. Browse slots, live casino games, and available demo play options.`
})

useSeoMeta({
  title: () => publisherSeoTitle.value,
  ogTitle: () => publisherSeoTitle.value,
  description: () => publisherSeoDescription.value,
  ogDescription: () => publisherSeoDescription.value,
})

const games = ref<GameItem[]>(gamesData.value?.data ?? [])
const nextCursor = ref<string | null>(gamesData.value?.meta?.next_cursor ?? null)
const loadingMore = ref(false)
const loadMoreError = ref<string | null>(null)

let isScrollTickScheduled = false

watch(gamesData, (value) => {
  games.value = value?.data ?? []
  nextCursor.value = value?.meta?.next_cursor ?? null
  loadMoreError.value = null
})

const tryLoadMoreIfNeeded = () => {
  if (import.meta.server || !nextCursor.value || loadingMore.value) {
    return
  }

  const documentElement = document.documentElement
  const distanceToBottom = documentElement.scrollHeight - (window.scrollY + window.innerHeight)

  if (distanceToBottom <= 400) {
    loadMore()
  }
}

const loadMore = async () => {
  if (!nextCursor.value || loadingMore.value) {
    return
  }

  loadMoreError.value = null
  loadingMore.value = true

  try {
    const response = await $fetch<PublisherGamesResponse>(`/api/public/publishers/${slug.value}/games`, {
      baseURL: config.public.apiBaseUrl,
      query: {
        per_page: 24,
        cursor: nextCursor.value,
      },
    })

    games.value = [...games.value, ...(response.data ?? [])]
    nextCursor.value = response.meta?.next_cursor ?? null
  } catch {
    loadMoreError.value = 'Failed to load more games'
  } finally {
    loadingMore.value = false

    await nextTick()
    tryLoadMoreIfNeeded()
  }
}

const onScroll = () => {
  if (isScrollTickScheduled) {
    return
  }

  isScrollTickScheduled = true

  requestAnimationFrame(() => {
    tryLoadMoreIfNeeded()
    isScrollTickScheduled = false
  })
}

onMounted(() => {
  window.addEventListener('scroll', onScroll, { passive: true })
  window.addEventListener('resize', onScroll)
  nextTick(() => {
    tryLoadMoreIfNeeded()
  })
})

watch(nextCursor, async () => {
  await nextTick()
  tryLoadMoreIfNeeded()
})

onBeforeUnmount(() => {
  window.removeEventListener('scroll', onScroll)
  window.removeEventListener('resize', onScroll)
})
</script>

<template>
  <main class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8">
    <div class="mb-5 flex items-center justify-between">
      <h1 class="text-xl font-bold sm:text-2xl">
        {{ publisherData?.data?.name ?? 'Publisher' }}
      </h1>
      <NuxtLink to="/publishers" class="text-sm text-emerald-400 hover:text-emerald-300">Back to publishers</NuxtLink>
    </div>

    <div v-if="publisherError" class="rounded-lg border border-red-500/40 bg-red-950/30 p-3 text-sm text-red-200">
      Publisher not found
    </div>

    <template v-else>
      <p class="mb-4 text-xs text-slate-400">
        {{ publisherData?.data?.slug }}
      </p>

      <div v-if="gamesError" class="rounded-lg border border-red-500/40 bg-red-950/30 p-3 text-sm text-red-200">
        Failed to load games
      </div>

      <div v-else-if="publisherPending || gamesPending" class="text-sm text-slate-400">Loading games...</div>

      <div v-else-if="games.length === 0" class="text-sm text-slate-400">No games available for this publisher</div>

      <div v-else class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
        <GameCard
          v-for="game in games"
          :key="game.id"
          :game="game"
        />
      </div>

      <div v-if="loadingMore" class="mt-5 text-center text-sm text-slate-400">
        Loading more games...
      </div>

      <div v-if="loadMoreError" class="mt-3 text-center text-sm text-red-300">
        {{ loadMoreError }}
      </div>
    </template>
  </main>
</template>
