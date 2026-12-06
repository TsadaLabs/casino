<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import type { GameImage } from '~/utils/gameImage'

type SearchGameItem = {
  id: number
  publisher_id: number
  name: string
  slug: string
  image_url: string | null
  images?: GameImage[]
}

type SearchResponse = {
  data: SearchGameItem[]
}

const props = defineProps<{
  query: string
}>()

const config = useRuntimeConfig()
const debouncedQuery = ref(props.query.trim())

let debounceTimer: ReturnType<typeof setTimeout> | null = null

watch(
  () => props.query,
  (nextQuery) => {
    if (debounceTimer) {
      clearTimeout(debounceTimer)
    }

    debounceTimer = setTimeout(() => {
      debouncedQuery.value = nextQuery.trim()
    }, 300)
  },
)

onBeforeUnmount(() => {
  if (debounceTimer) {
    clearTimeout(debounceTimer)
  }
})

const endpoint = computed(() => '/api/public/games')

const { data, pending, error } = await useFetch<SearchResponse>(endpoint, {
  baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
  key: () => `home-search-${debouncedQuery.value}`,
  query: computed(() => ({
    per_page: 24,
    search: debouncedQuery.value,
  })),
  watch: [debouncedQuery],
})

const items = computed(() => data.value?.data ?? [])
</script>

<template>
  <section class="mx-auto max-w-7xl px-4 pt-5 sm:px-6 lg:px-8">
    <div class="mb-3 flex items-center justify-between">
      <h3 class="text-base font-semibold sm:text-lg">Search Results</h3>
      <span class="text-xs uppercase tracking-wider text-slate-400">{{ query }}</span>
    </div>

    <div v-if="pending" class="text-sm text-slate-400">Searching games...</div>

    <div v-else-if="error" class="rounded-lg border border-red-500/40 bg-red-950/30 p-3 text-sm text-red-200">
      Failed to load search results
    </div>

    <div v-else-if="items.length === 0" class="text-sm text-slate-400">
      No games found
    </div>

    <div v-else class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
      <GameCard
        v-for="game in items"
        :key="game.id"
        :game="game"
      />
    </div>
  </section>
</template>
