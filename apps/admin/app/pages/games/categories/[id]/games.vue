<script setup lang="ts">
type CategoryGame = {
  id: number
  name: string
  slug: string
}

type Category = {
  id: number
  name: string
  slug: string
  games: CategoryGame[]
}

type CategoryResponse = {
  data: Category
}

type SearchGame = {
  id: number
  name: string
  slug: string
}

type SearchGamesResponse = {
  data: SearchGame[]
}

const route = useRoute()
const categoryId = computed(() => Number(route.params.id))

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const requestHeaders = computed(() => (authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined))

const category = ref<Category | null>(null)
const selectedGameIds = ref<number[]>([])
const selectedGamesMap = ref<Record<number, CategoryGame>>({})

const search = ref('')
const searchResults = ref<SearchGame[]>([])

const isLoading = ref(false)
const isSearching = ref(false)
const isSaving = ref(false)
const successMessage = ref('')
const errorMessage = ref('')

const initialGameIds = computed(() => {
  if (!category.value) {
    return []
  }

  return category.value.games.map(game => game.id)
})

const selectedGames = computed(() => selectedGameIds.value
  .map(id => selectedGamesMap.value[id])
  .filter((item): item is CategoryGame => Boolean(item)))

const currentGamesPerPage = ref(10)
const currentGamesPerPageOptions = [10, 20, 50, 100]
const currentGamesPage = ref(1)

const currentGamesTotalPages = computed(() => {
  return Math.max(1, Math.ceil(selectedGames.value.length / currentGamesPerPage.value))
})

const paginatedSelectedGames = computed(() => {
  const start = (currentGamesPage.value - 1) * currentGamesPerPage.value
  const end = start + currentGamesPerPage.value

  return selectedGames.value.slice(start, end)
})

const isDirty = computed(() => {
  const current = [...new Set(initialGameIds.value)].sort((a, b) => a - b)
  const next = [...new Set(selectedGameIds.value)].sort((a, b) => a - b)

  return current.length !== next.length || current.some((id, index) => id !== next[index])
})

const hydrateSelectedFromCategory = () => {
  if (!category.value) {
    selectedGameIds.value = []
    selectedGamesMap.value = {}
    return
  }

  selectedGameIds.value = category.value.games.map(game => game.id)
  selectedGamesMap.value = category.value.games.reduce<Record<number, CategoryGame>>((acc, game) => {
    acc[game.id] = game
    return acc
  }, {})
}

const loadCategory = async () => {
  const response = await $fetch<CategoryResponse>(`/api/admin/categories/${categoryId.value}`, {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    headers: requestHeaders.value,
  })

  category.value = (response as CategoryResponse).data ?? (response as unknown as Category)
  hydrateSelectedFromCategory()
}

const loadSearchResults = async () => {
  isSearching.value = true

  try {
    const response = await $fetch<SearchGamesResponse>('/api/admin/games', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
      query: {
        per_page: 20,
        search: search.value.trim() || undefined,
      },
    })

    searchResults.value = response.data ?? []
  } catch (error) {
    console.error(error)
  } finally {
    isSearching.value = false
  }
}

const loadTab = async () => {
  if (!Number.isFinite(categoryId.value) || categoryId.value <= 0) {
    errorMessage.value = 'Invalid category id.'
    return
  }

  isLoading.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    await Promise.all([
      loadCategory(),
      loadSearchResults(),
    ])
  } catch (error: any) {
    errorMessage.value = error?.data?.message || 'Failed to load category games.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const addGame = async (game: SearchGame) => {
  if (selectedGameIds.value.includes(game.id) || isSaving.value || !category.value) {
    return
  }

  const nextGameIds = [...selectedGameIds.value, game.id]

  selectedGameIds.value = nextGameIds
  selectedGamesMap.value = {
    ...selectedGamesMap.value,
    [game.id]: {
      id: game.id,
      name: game.name,
      slug: game.slug,
    },
  }

  isSaving.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    await syncCategoryGames(nextGameIds, `Game \"${game.name}\" added to category.`)
  } catch (error: any) {
    const apiMessage = error?.data?.message
    errorMessage.value = typeof apiMessage === 'string' && apiMessage.length > 0
      ? apiMessage
      : 'Failed to add game to category.'
    await loadCategory()
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

const removeGame = async (gameId: number) => {
  if (isSaving.value || !category.value) {
    return
  }

  const game = selectedGamesMap.value[gameId]
  const nextGameIds = selectedGameIds.value.filter(id => id !== gameId)

  selectedGameIds.value = nextGameIds

  isSaving.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    await syncCategoryGames(nextGameIds, game
      ? `Game \"${game.name}\" removed from category.`
      : 'Game removed from category.')
  } catch (error: any) {
    const apiMessage = error?.data?.message
    errorMessage.value = typeof apiMessage === 'string' && apiMessage.length > 0
      ? apiMessage
      : 'Failed to remove game from category.'
    await loadCategory()
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

const goToPrevCurrentGamesPage = () => {
  if (currentGamesPage.value <= 1) {
    return
  }

  currentGamesPage.value -= 1
}

const goToNextCurrentGamesPage = () => {
  if (currentGamesPage.value >= currentGamesTotalPages.value) {
    return
  }

  currentGamesPage.value += 1
}

const syncCategoryGames = async (gameIds: number[], successText: string) => {
  const response = await $fetch<CategoryResponse>(`/api/admin/categories/${categoryId.value}/games`, {
    method: 'PUT',
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    headers: requestHeaders.value,
    body: {
      game_ids: [...new Set(gameIds)],
    },
  })

  category.value = (response as CategoryResponse).data ?? (response as unknown as Category)
  hydrateSelectedFromCategory()
  successMessage.value = successText
}

const saveGames = async () => {
  if (!category.value || isSaving.value || !isDirty.value) {
    return
  }

  isSaving.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    await syncCategoryGames(selectedGameIds.value, 'Category games updated successfully.')
  } catch (error: any) {
    const apiMessage = error?.data?.message
    errorMessage.value = typeof apiMessage === 'string' && apiMessage.length > 0
      ? apiMessage
      : 'Failed to update category games.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

watch(
  () => [categoryId.value, authHeader.value.Authorization],
  async () => {
    if (!authHeader.value.Authorization) {
      return
    }

    await loadTab()
  },
  { immediate: true },
)

watch(
  () => [selectedGames.value.length, currentGamesPerPage.value],
  () => {
    if (currentGamesPage.value > currentGamesTotalPages.value) {
      currentGamesPage.value = currentGamesTotalPages.value
    }

    if (currentGamesPage.value < 1) {
      currentGamesPage.value = 1
    }
  },
)
</script>

<template>
  <section class="space-y-4 rounded-xl border border-zinc-800 bg-zinc-900 p-6">
    <header class="flex flex-wrap items-center justify-between gap-3">
      <h3 class="text-base font-semibold text-white">Games</h3>

      <div class="flex items-center gap-2">
        <button
          type="button"
          class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
          :disabled="isLoading || isSaving"
          @click="loadTab"
        >
          Refresh
        </button>

        <button
          type="button"
          class="rounded-md border border-amber-500/60 px-4 py-2 text-sm font-medium text-amber-300 hover:bg-amber-500/10 disabled:cursor-not-allowed disabled:opacity-50"
          :disabled="isLoading || isSaving || !isDirty"
          @click="saveGames"
        >
          {{ isSaving ? 'Saving...' : 'Save changes' }}
        </button>
      </div>
    </header>

    <p
      v-if="successMessage"
      class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300"
    >
      {{ successMessage }}
    </p>

    <p
      v-if="errorMessage"
      class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300"
    >
      {{ errorMessage }}
    </p>

    <section class="space-y-3 rounded-lg border border-zinc-800 bg-zinc-950/50 p-4">
      <div class="flex flex-wrap items-center gap-2">
        <input
          v-model="search"
          type="text"
          placeholder="Search games by id, name, category, publisher"
          class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none md:w-[28rem]"
          :disabled="isLoading || isSaving || isSearching"
          @keyup.enter="loadSearchResults"
        >

        <button
          type="button"
          class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
          :disabled="isLoading || isSaving || isSearching"
          @click="loadSearchResults"
        >
          {{ isSearching ? 'Searching...' : 'Search' }}
        </button>
      </div>

      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">ID</th>
              <th class="px-4 py-3 font-medium">Name</th>
              <th class="px-4 py-3 font-medium">Slug</th>
              <th class="px-4 py-3 font-medium">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="game in searchResults" :key="game.id" class="hover:bg-zinc-800/40">
              <td class="px-4 py-3">{{ game.id }}</td>
              <td class="px-4 py-3 font-medium">{{ game.name }}</td>
              <td class="px-4 py-3">{{ game.slug }}</td>
              <td class="px-4 py-3">
                <button
                  type="button"
                  class="rounded-md border px-3 py-1.5 text-xs font-medium"
                  :class="selectedGameIds.includes(game.id)
                    ? 'border-zinc-700 text-zinc-400'
                    : 'border-emerald-500/50 text-emerald-300 hover:bg-emerald-500/10'"
                  :disabled="selectedGameIds.includes(game.id) || isSaving"
                  @click="addGame(game)"
                >
                  {{ selectedGameIds.includes(game.id) ? 'Added' : 'Add' }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section class="space-y-3 rounded-lg border border-zinc-800 bg-zinc-950/50 p-4">
      <h4 class="text-sm font-medium text-zinc-200">Current category games</h4>

      <div v-if="isLoading" class="text-sm text-zinc-400">
        Loading category games...
      </div>

      <div v-else-if="selectedGames.length === 0" class="text-sm text-zinc-400">
        No games assigned to this category.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">ID</th>
              <th class="px-4 py-3 font-medium">Name</th>
              <th class="px-4 py-3 font-medium">Slug</th>
              <th class="px-4 py-3 font-medium">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="game in paginatedSelectedGames" :key="game.id" class="hover:bg-zinc-800/40">
              <td class="px-4 py-3">{{ game.id }}</td>
              <td class="px-4 py-3 font-medium">{{ game.name }}</td>
              <td class="px-4 py-3">{{ game.slug }}</td>
              <td class="px-4 py-3">
                <button
                  type="button"
                  class="rounded-md border border-rose-500/50 px-3 py-1.5 text-xs font-medium text-rose-300 hover:bg-rose-500/10"
                  :disabled="isSaving"
                  @click="removeGame(game.id)"
                >
                  Remove
                </button>
              </td>
            </tr>
          </tbody>
        </table>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-800 p-4">
          <label class="flex items-center gap-2 text-sm text-zinc-300">
            Per page
            <select
              v-model.number="currentGamesPerPage"
              class="rounded-md border border-zinc-700 bg-zinc-950 px-2 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
              :disabled="isSaving"
            >
              <option v-for="option in currentGamesPerPageOptions" :key="option" :value="option">
                {{ option }}
              </option>
            </select>
          </label>

          <div class="text-sm text-zinc-400">
            Page {{ currentGamesPage }} / {{ currentGamesTotalPages }}
          </div>

          <div class="flex items-center gap-2">
            <button
              type="button"
              class="rounded-md border border-zinc-700 px-3 py-2 text-sm text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-50"
              :disabled="isSaving || currentGamesPage <= 1"
              @click="goToPrevCurrentGamesPage"
            >
              Previous
            </button>

            <button
              type="button"
              class="rounded-md border border-zinc-700 px-3 py-2 text-sm text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-50"
              :disabled="isSaving || currentGamesPage >= currentGamesTotalPages"
              @click="goToNextCurrentGamesPage"
            >
              Next
            </button>
          </div>
        </div>
      </div>
    </section>
  </section>
</template>
