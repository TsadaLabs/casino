<script setup lang="ts">
import GamesSectionLayout from '~/components/admin/GamesSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type Category = {
  id: number
  name: string
  slug: string
  image_url: string | null
  games_count?: number
}

type CategoryResponse = {
  data: Category
}

const route = useRoute()
const categoryId = computed(() => String(route.params.id ?? ''))

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const requestHeaders = computed(() => (authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined))

const category = ref<Category | null>(null)

const loadCategoryMeta = async () => {
  if (!categoryId.value || !requestHeaders.value) {
    return
  }

  try {
    const response = await $fetch<CategoryResponse>(`/api/admin/categories/${categoryId.value}`, {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
    })

    category.value = (response as CategoryResponse).data ?? (response as unknown as Category)
  } catch (error) {
    console.error(error)
  }
}

const categoryMenu = computed(() => [
  { label: 'General', to: `/games/categories/${categoryId.value}` },
  { label: 'Games', to: `/games/categories/${categoryId.value}/games` },
])

const isMenuActive = (to: string) => {
  if (to === `/games/categories/${categoryId.value}`) {
    return route.path === to
  }

  return route.path.startsWith(to)
}

watch(
  () => [categoryId.value, authHeader.value.Authorization],
  async () => {
    await loadCategoryMeta()
  },
  { immediate: true },
)
</script>

<template>
  <GamesSectionLayout>
    <section class="space-y-6">
      <header class="flex items-center justify-between gap-4 rounded-xl border border-zinc-800 bg-zinc-900 p-6">
        <div>
          <h2 class="text-lg font-semibold text-white">{{ category?.name ?? `Category #${categoryId}` }}</h2>
          <p class="mt-1 text-xs text-zinc-400">{{ category?.slug ?? 'Slug: -' }}</p>
        </div>

        <NuxtLink
          to="/games/categories"
          class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
        >
          Back to categories
        </NuxtLink>
      </header>

      <nav class="flex flex-wrap gap-2 rounded-xl border border-zinc-800 bg-zinc-900 p-3">
        <NuxtLink
          v-for="item in categoryMenu"
          :key="item.to"
          :to="item.to"
          :class="[
            'rounded-md px-3 py-2 text-sm font-medium transition-colors',
            isMenuActive(item.to)
              ? 'bg-amber-500 text-white'
              : 'text-zinc-300 hover:bg-zinc-800 hover:text-white',
          ]"
        >
          {{ item.label }}
        </NuxtLink>
      </nav>

      <NuxtPage />
    </section>
  </GamesSectionLayout>
</template>
