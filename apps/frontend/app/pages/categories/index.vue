<script lang="ts">
import { sharedResource } from '~/composables/usePublicData'

type CategoryItem = {
  id: number
  name: string
  slug: string
  image_url: string | null
}

type CategoryApiResponse = {
  data: CategoryItem[]
  meta?: {
    next_cursor?: string | null
  }
}

const categoryPage = sharedResource<CategoryApiResponse>('/api/public/categories?per_page=12', 60_000)
</script>

<script setup lang="ts">
import { ofetch } from 'ofetch'
import { config } from '~/config'
import { ref, onBeforeUnmount, onMounted, watch, nextTick } from 'vue'

void categoryPage.start()
const { data, pending, error } = categoryPage

const categories = ref<CategoryItem[]>(data.value?.data ?? [])
const nextCursor = ref<string | null>(data.value?.meta?.next_cursor ?? null)
watch(data, (page) => {
  categories.value = page?.data ?? []
  nextCursor.value = page?.meta?.next_cursor ?? null
})
const loadingMore = ref(false)
const loadMoreError = ref<string | null>(null)

let isScrollTickScheduled = false

const tryLoadMoreIfNeeded = () => {
  if (!nextCursor.value || loadingMore.value) {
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
    const response = await ofetch<CategoryApiResponse>('/api/public/categories', {
      baseURL: config.apiBaseUrl,
      query: {
        per_page: 12,
        cursor: nextCursor.value,
      },
    })

    categories.value = [...categories.value, ...(response.data ?? [])]
    nextCursor.value = response.meta?.next_cursor ?? null
  } catch {
    loadMoreError.value = 'Failed to load more categories'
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
    <div class="mb-4 flex items-center justify-between">
      <h1 class="text-xl font-bold sm:text-2xl">Categories</h1>
      <RouterLink to="/" class="text-sm text-emerald-400 hover:text-emerald-300">Back to home</RouterLink>
    </div>

    <div v-if="error" class="rounded-lg border border-red-500/40 bg-red-950/30 p-3 text-sm text-red-200">
      Failed to load categories
    </div>

    <div v-else-if="pending" class="text-sm text-slate-400">Loading categories...</div>

    <div v-else-if="categories.length === 0" class="text-sm text-slate-400">No categories available</div>

    <div v-else class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
      <RouterLink
        v-for="category in categories"
        :key="category.id"
        :to="`/categories/${category.slug}`"
        class="rounded-xl border border-slate-800 bg-slate-900 p-4"
      >
        <div class="mb-3 h-24 rounded-lg bg-gradient-to-br from-slate-700 to-slate-800" />
        <h2 class="truncate text-sm font-semibold">{{ category.name }}</h2>
        <p class="mt-1 truncate text-xs text-slate-400">{{ category.slug }}</p>
      </RouterLink>
    </div>

    <div v-if="loadingMore" class="mt-5 text-center text-sm text-slate-400">
      Loading more categories...
    </div>

    <div v-if="loadMoreError" class="mt-3 text-center text-sm text-red-300">
      {{ loadMoreError }}
    </div>
  </main>
</template>
