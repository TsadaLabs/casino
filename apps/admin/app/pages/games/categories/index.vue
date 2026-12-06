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
  sort_order: number
  games_count?: number
}

type CategoryCollectionResponse = {
  data: Category[]
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const requestHeaders = computed(() => (authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined))

const categories = ref<Category[]>([])
const isLoading = ref(false)
const errorMessage = ref('')

const loadCategories = async () => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<CategoryCollectionResponse>('/api/admin/categories', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
      query: {
        per_page: 100,
      },
    })

    categories.value = response.data ?? []
  } catch (error) {
    errorMessage.value = 'Failed to load categories. Please make sure you are logged in as admin.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

onMounted(async () => {
  await loadCategories()
})
</script>

<template>
  <GamesSectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Categories</h2>

        <div class="flex items-center gap-2">
          <NuxtLink
            to="/games/categories/new"
            class="rounded-md border border-amber-500/60 px-4 py-2 text-sm font-medium text-amber-300 hover:bg-amber-500/10"
          >
            Create
          </NuxtLink>

          <button
            type="button"
            class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
            :disabled="isLoading"
            @click="loadCategories"
          >
            Refresh
          </button>
        </div>
      </header>

      <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
        Loading categories...
      </div>

      <div v-else-if="errorMessage" class="p-6">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>
      </div>

      <div v-else-if="categories.length === 0" class="p-6 text-sm text-zinc-400">
        No categories found.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">ID</th>
              <th class="px-4 py-3 font-medium">Name</th>
              <th class="px-4 py-3 font-medium">Slug</th>
              <th class="px-4 py-3 font-medium">Sort Order</th>
              <th class="px-4 py-3 font-medium">Games Count</th>
              <th class="px-4 py-3 font-medium">Image URL</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="category in categories" :key="category.id" class="hover:bg-zinc-800/40">
              <td class="px-4 py-3">{{ category.id }}</td>
              <td class="px-4 py-3 font-medium">
                <NuxtLink
                  :to="`/games/categories/${category.id}`"
                  class="text-amber-400 hover:text-amber-300"
                >
                  {{ category.name }}
                </NuxtLink>
              </td>
              <td class="px-4 py-3">{{ category.slug }}</td>
              <td class="px-4 py-3">{{ category.sort_order ?? 0 }}</td>
              <td class="px-4 py-3">{{ category.games_count ?? 0 }}</td>
              <td class="px-4 py-3">{{ category.image_url || '-' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </GamesSectionLayout>
</template>
