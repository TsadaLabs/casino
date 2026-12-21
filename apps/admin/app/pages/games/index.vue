<script setup lang="ts">
import GamesSectionLayout from '~/components/admin/GamesSectionLayout.vue'
import type { GameImage } from '~/utils/gameImage'

definePageMeta({
  layout: 'dashboard',
})

type Publisher = {
  id: number
  name: string
  slug: string
}

type Category = {
  id: number
  name: string
  slug: string
}

type Game = {
  id: number
  publisher_id: number
  name: string
  slug: string
  image_url: string | null
  images?: GameImage[]
  is_active: boolean
  publisher?: Publisher
  categories?: Category[]
}

type GameCollectionResponse = {
  data: Game[]
  meta?: {
    next_cursor?: string | null
    prev_cursor?: string | null
  }
  links?: {
    next?: string | null
    prev?: string | null
  }
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const games = ref<Game[]>([])
const isLoading = ref(false)
const errorMessage = ref('')
const successMessage = ref('')
const search = ref('')
const perPage = ref(20)
const nextCursor = ref<string | null>(null)
const prevCursor = ref<string | null>(null)
const isDisablingGamesWithoutImages = ref(false)

const perPageOptions = [10, 20, 50, 100]

const extractCursorFromLink = (link: string | null | undefined): string | null => {
  if (!link) {
    return null
  }

  try {
    const url = new URL(link)
    return url.searchParams.get('cursor')
  } catch {
    return null
  }
}

const loadGames = async (cursor: string | null = null) => {
  isLoading.value = true
  errorMessage.value = ''
  successMessage.value = ''

  const searchTerm = search.value.trim()

  try {
    const headers = authHeader.value.Authorization
      ? { Authorization: authHeader.value.Authorization }
      : undefined

    const response = await $fetch<GameCollectionResponse>('/api/admin/games', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers,
      query: {
        per_page: perPage.value,
        cursor: cursor ?? undefined,
        search: searchTerm !== '' ? searchTerm : undefined,
      },
    })

    games.value = response.data ?? []
    nextCursor.value = response.meta?.next_cursor ?? extractCursorFromLink(response.links?.next)
    prevCursor.value = response.meta?.prev_cursor ?? extractCursorFromLink(response.links?.prev)
  } catch (error) {
    errorMessage.value = 'Failed to load games. Please make sure you are logged in as admin.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const searchGames = async () => {
  await loadGames(null)
}

const resetSearch = async () => {
  search.value = ''
  await loadGames(null)
}

const disableGamesWithoutImages = async () => {
  if (isLoading.value || isDisablingGamesWithoutImages.value) {
    return
  }

  const confirmed = window.confirm('Disable all active games that do not have any image?')

  if (!confirmed) {
    return
  }

  isDisablingGamesWithoutImages.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const headers = authHeader.value.Authorization
      ? { Authorization: authHeader.value.Authorization }
      : undefined

    const response = await $fetch<{ data: { disabled_games: number, message: string } }>('/api/admin/games/disable-without-images', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers,
      method: 'POST',
      body: {
        confirm: true,
      },
    })

    await loadGames(null)
    successMessage.value = response.data.message
  } catch (error) {
    errorMessage.value = 'Failed to disable games without images.'
    console.error(error)
  } finally {
    isDisablingGamesWithoutImages.value = false
  }
}

const goToNextPage = async () => {
  if (!nextCursor.value) {
    return
  }

  await loadGames(nextCursor.value)
}

const goToPrevPage = async () => {
  if (!prevCursor.value) {
    return
  }

  await loadGames(prevCursor.value)
}

watch(perPage, async () => {
  await loadGames(null)
})

onMounted(async () => {
  await loadGames()
})
</script>

<template>
  <GamesSectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex flex-wrap items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Games</h2>

        <div class="flex flex-wrap items-center gap-2">
          <input
            v-model="search"
            type="search"
            placeholder="Search by ID, name, category, studio"
            class="w-72 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="searchGames"
          >

          <button
            type="button"
            class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
            :disabled="isLoading"
            @click="searchGames"
          >
            Search
          </button>

          <button
            type="button"
            class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
            :disabled="isLoading"
            @click="resetSearch"
          >
            Reset
          </button>

          <button
            type="button"
            class="rounded-md border border-rose-500/50 px-4 py-2 text-sm font-medium text-rose-300 hover:bg-rose-500/10 disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="isLoading || isDisablingGamesWithoutImages"
            @click="disableGamesWithoutImages"
          >
            Disable without images
          </button>
        </div>
      </header>

      <div v-if="successMessage" class="p-6 pb-0">
        <p class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
          {{ successMessage }}
        </p>
      </div>

      <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
        Loading games...
      </div>

      <div v-else-if="errorMessage" class="p-6">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>
      </div>

      <div v-else-if="games.length === 0" class="p-6 text-sm text-zinc-400">
        <template v-if="search.trim()">No games found.</template>
        <template v-else>
          <h3 class="font-medium text-white">Build your game catalog</h3>
          <p class="mt-1">Import games, artwork, categories and studios from GamingDBX. New games stay disabled.</p>
          <NuxtLink to="/games/catalog" class="mt-4 inline-block rounded-md bg-amber-500 px-4 py-2 font-medium text-zinc-950 hover:bg-amber-400">
            Import from GamingDBX
          </NuxtLink>
        </template>
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">ID</th>
              <th class="px-4 py-3 font-medium">Name</th>
              <th class="px-4 py-3 font-medium">Slug</th>
              <th class="px-4 py-3 font-medium">Studio</th>
              <th class="px-4 py-3 font-medium">Categories</th>
              <th class="px-4 py-3 font-medium">Status</th>
              <th class="px-4 py-3 font-medium">Image</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="game in games" :key="game.id" class="hover:bg-zinc-800/40">
              <td class="px-4 py-3">{{ game.id }}</td>
              <td class="px-4 py-3 font-medium">
                <NuxtLink
                  :to="`/games/${game.id}`"
                  class="text-amber-400 underline decoration-amber-500/60 underline-offset-2 transition-colors hover:text-amber-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500/60"
                >
                  {{ game.name }}
                </NuxtLink>
              </td>
              <td class="px-4 py-3">{{ game.slug }}</td>
              <td class="px-4 py-3">{{ game.publisher?.name ?? '-' }}</td>
              <td class="px-4 py-3">{{ (game.categories ?? []).map(category => category.name).join(', ') || '-' }}</td>
              <td class="px-4 py-3">
                <span
                  class="inline-flex rounded-full border px-2 py-1 text-xs font-medium"
                  :class="game.is_active ? 'border-emerald-500/40 text-emerald-300' : 'border-zinc-700 text-zinc-400'"
                >
                  {{ game.is_active ? 'Active' : 'Disabled' }}
                </span>
              </td>
              <td class="px-4 py-3">
                <img
                  v-if="resolveGameImageUrl(game)"
                  :src="resolveGameImageUrl(game) ?? undefined"
                  :alt="game.name"
                  class="max-h-[50px] w-auto rounded border border-zinc-700 object-contain"
                  loading="lazy"
                >
                <span v-else>-</span>
              </td>
            </tr>
          </tbody>
        </table>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-800 p-4">
          <label class="flex items-center gap-2 text-sm text-zinc-300">
            Per page
            <select
              v-model.number="perPage"
              class="rounded-md border border-zinc-700 bg-zinc-950 px-2 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
              :disabled="isLoading"
            >
              <option v-for="option in perPageOptions" :key="option" :value="option">
                {{ option }}
              </option>
            </select>
          </label>

          <div class="flex items-center gap-2">
          <button
            type="button"
            class="rounded-md border border-zinc-700 px-3 py-2 text-sm text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="isLoading || !prevCursor"
            @click="goToPrevPage"
          >
            Previous
          </button>

          <button
            type="button"
            class="rounded-md border border-zinc-700 px-3 py-2 text-sm text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="isLoading || !nextCursor"
            @click="goToNextPage"
          >
            Next
          </button>
          </div>
        </div>
      </div>
    </section>
  </GamesSectionLayout>
</template>
