<script setup lang="ts">
import SettingsSectionLayout from '~/components/admin/SettingsSectionLayout.vue'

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

type Publisher = {
  id: number
  name: string
  slug: string
  image_url: string | null
  games_count?: number
}

type Game = {
  id: number
  publisher_id: number
  name: string
  slug: string
  image_url: string | null
  category_ids?: number[]
}

type CollectionResponse<T> = {
  data: T[]
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const categories = ref<Category[]>([])
const publishers = ref<Publisher[]>([])
const games = ref<Game[]>([])

const isLoading = ref(false)
const isClearingCatalog = ref(false)
const errorMessage = ref('')
const catalogClearMessage = ref('')

const editingCategoryId = ref<number | null>(null)
const editingPublisherId = ref<number | null>(null)
const editingGameId = ref<number | null>(null)

const categoryForm = reactive({
  name: '',
  slug: '',
  image_url: '',
})

const publisherForm = reactive({
  name: '',
  slug: '',
  image_url: '',
})

const gameForm = reactive({
  publisher_id: null as number | null,
  name: '',
  slug: '',
  image_url: '',
  category_ids: [] as number[],
})

const resetCategoryForm = () => {
  editingCategoryId.value = null
  categoryForm.name = ''
  categoryForm.slug = ''
  categoryForm.image_url = ''
}

const resetPublisherForm = () => {
  editingPublisherId.value = null
  publisherForm.name = ''
  publisherForm.slug = ''
  publisherForm.image_url = ''
}

const resetGameForm = () => {
  editingGameId.value = null
  gameForm.publisher_id = publishers.value[0]?.id ?? null
  gameForm.name = ''
  gameForm.slug = ''
  gameForm.image_url = ''
  gameForm.category_ids = []
}

const apiFetch = <T>(path: string, options: any = {}) => {
  return $fetch<T>(path, {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    headers: {
      ...authHeader.value,
    },
    ...options,
  })
}

const loadAll = async () => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const [categoriesResponse, publishersResponse, gamesResponse] = await Promise.all([
      apiFetch<CollectionResponse<Category>>('/api/admin/categories', { query: { per_page: 100 } }),
      apiFetch<CollectionResponse<Publisher>>('/api/admin/publishers', { query: { per_page: 100 } }),
      apiFetch<CollectionResponse<Game>>('/api/admin/games', { query: { per_page: 100 } }),
    ])

    categories.value = categoriesResponse.data ?? []
    publishers.value = publishersResponse.data ?? []
    games.value = gamesResponse.data ?? []

    if (!gameForm.publisher_id) {
      gameForm.publisher_id = publishers.value[0]?.id ?? null
    }
  } catch (error) {
    errorMessage.value = 'Failed to load games settings resources.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const saveCategory = async () => {
  const payload = {
    name: categoryForm.name,
    slug: categoryForm.slug,
    image_url: categoryForm.image_url || null,
  }

  if (editingCategoryId.value) {
    await apiFetch(`/api/admin/categories/${editingCategoryId.value}`, { method: 'PUT', body: payload })
  } else {
    await apiFetch('/api/admin/categories', { method: 'POST', body: payload })
  }

  await loadAll()
  resetCategoryForm()
}

const savePublisher = async () => {
  const payload = {
    name: publisherForm.name,
    slug: publisherForm.slug,
    image_url: publisherForm.image_url || null,
  }

  if (editingPublisherId.value) {
    await apiFetch(`/api/admin/publishers/${editingPublisherId.value}`, { method: 'PUT', body: payload })
  } else {
    await apiFetch('/api/admin/publishers', { method: 'POST', body: payload })
  }

  await loadAll()
  resetPublisherForm()
}

const saveGame = async () => {
  if (!gameForm.publisher_id) {
    errorMessage.value = 'Select publisher for game.'
    return
  }

  const payload = {
    publisher_id: gameForm.publisher_id,
    name: gameForm.name,
    slug: gameForm.slug,
    image_url: gameForm.image_url || null,
    category_ids: gameForm.category_ids,
  }

  if (editingGameId.value) {
    await apiFetch(`/api/admin/games/${editingGameId.value}`, { method: 'PUT', body: payload })
  } else {
    await apiFetch('/api/admin/games', { method: 'POST', body: payload })
  }

  await loadAll()
  resetGameForm()
}

const editCategory = (category: Category) => {
  editingCategoryId.value = category.id
  categoryForm.name = category.name
  categoryForm.slug = category.slug
  categoryForm.image_url = category.image_url ?? ''
}

const editPublisher = (publisher: Publisher) => {
  editingPublisherId.value = publisher.id
  publisherForm.name = publisher.name
  publisherForm.slug = publisher.slug
  publisherForm.image_url = publisher.image_url ?? ''
}

const editGame = (game: Game) => {
  editingGameId.value = game.id
  gameForm.publisher_id = game.publisher_id
  gameForm.name = game.name
  gameForm.slug = game.slug
  gameForm.image_url = game.image_url ?? ''
  gameForm.category_ids = game.category_ids ?? []
}

const removeCategory = async (id: number) => {
  await apiFetch(`/api/admin/categories/${id}`, { method: 'DELETE' })
  await loadAll()
}

const removePublisher = async (id: number) => {
  await apiFetch(`/api/admin/publishers/${id}`, { method: 'DELETE' })
  await loadAll()
}

const removeGame = async (id: number) => {
  await apiFetch(`/api/admin/games/${id}`, { method: 'DELETE' })
  await loadAll()
}

const clearCatalog = async () => {
  const confirmed = window.confirm(
    'This will permanently remove all games, categories, and publishers. Continue?',
  )

  if (!confirmed) {
    return
  }

  isClearingCatalog.value = true
  catalogClearMessage.value = ''
  errorMessage.value = ''

  try {
    const response = await apiFetch<{
      data: {
        message: string
        counts: {
          deleted_games: number
          deleted_categories: number
          deleted_publishers: number
        }
      }
    }>('/api/admin/catalog/clear', {
      method: 'POST',
      body: {
        confirm: true,
      },
    })

    const counts = response.data.counts
    catalogClearMessage.value = `${response.data.message} Deleted games: ${counts.deleted_games}, categories: ${counts.deleted_categories}, publishers: ${counts.deleted_publishers}.`
    resetGameForm()
    resetCategoryForm()
    resetPublisherForm()
    await loadAll()
  } catch (error) {
    errorMessage.value = 'Failed to clear catalog.'
    console.error(error)
  } finally {
    isClearingCatalog.value = false
  }
}

onMounted(async () => {
  await loadAll()
})
</script>

<template>
  <SettingsSectionLayout>
    <div class="space-y-4">
      <section class="rounded-xl border border-zinc-800 bg-zinc-900 p-6" v-if="errorMessage">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>
      </section>

      <section class="rounded-xl border border-zinc-800 bg-zinc-900 p-6" v-if="catalogClearMessage">
        <p class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
          {{ catalogClearMessage }}
        </p>
      </section>

      <section class="rounded-xl border border-zinc-800 bg-zinc-900">
        <header class="border-b border-zinc-800 p-6">
          <h2 class="text-lg font-semibold text-white">Categories</h2>
        </header>
        <div class="grid gap-4 p-6 md:grid-cols-4">
          <input v-model="categoryForm.name" type="text" placeholder="Name" class="rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
          <input v-model="categoryForm.slug" type="text" placeholder="Slug" class="rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
          <input v-model="categoryForm.image_url" type="text" placeholder="Image URL" class="rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
          <div class="flex gap-2">
            <button type="button" class="rounded-md bg-amber-500 px-4 py-2 text-sm font-medium text-white hover:bg-amber-600" @click="saveCategory" :disabled="isLoading">
              {{ editingCategoryId ? 'Update' : 'Create' }}
            </button>
            <button v-if="editingCategoryId" type="button" class="rounded-md border border-zinc-700 px-4 py-2 text-sm text-zinc-300 hover:bg-zinc-800" @click="resetCategoryForm">
              Cancel
            </button>
          </div>
        </div>
        <div class="overflow-x-auto px-6 pb-6">
          <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
            <thead class="text-zinc-300"><tr><th class="px-2 py-2">Name</th><th class="px-2 py-2">Slug</th><th class="px-2 py-2">Games</th><th class="px-2 py-2">Actions</th></tr></thead>
            <tbody class="divide-y divide-zinc-800 text-zinc-100">
              <tr v-for="category in categories" :key="category.id"><td class="px-2 py-2">{{ category.name }}</td><td class="px-2 py-2">{{ category.slug }}</td><td class="px-2 py-2">{{ category.games_count ?? 0 }}</td><td class="px-2 py-2 flex gap-2"><button type="button" class="rounded border border-zinc-700 px-2 py-1 text-xs" @click="editCategory(category)">Edit</button><button type="button" class="rounded border border-rose-500/40 px-2 py-1 text-xs text-rose-300" @click="removeCategory(category.id)">Delete</button></td></tr>
            </tbody>
          </table>
        </div>
      </section>

      <section class="rounded-xl border border-zinc-800 bg-zinc-900">
        <header class="border-b border-zinc-800 p-6">
          <h2 class="text-lg font-semibold text-white">Publishers</h2>
        </header>
        <div class="grid gap-4 p-6 md:grid-cols-4">
          <input v-model="publisherForm.name" type="text" placeholder="Name" class="rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
          <input v-model="publisherForm.slug" type="text" placeholder="Slug" class="rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
          <input v-model="publisherForm.image_url" type="text" placeholder="Image URL" class="rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
          <div class="flex gap-2">
            <button type="button" class="rounded-md bg-amber-500 px-4 py-2 text-sm font-medium text-white hover:bg-amber-600" @click="savePublisher" :disabled="isLoading">
              {{ editingPublisherId ? 'Update' : 'Create' }}
            </button>
            <button v-if="editingPublisherId" type="button" class="rounded-md border border-zinc-700 px-4 py-2 text-sm text-zinc-300 hover:bg-zinc-800" @click="resetPublisherForm">
              Cancel
            </button>
          </div>
        </div>
        <div class="overflow-x-auto px-6 pb-6">
          <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
            <thead class="text-zinc-300"><tr><th class="px-2 py-2">Name</th><th class="px-2 py-2">Slug</th><th class="px-2 py-2">Games</th><th class="px-2 py-2">Actions</th></tr></thead>
            <tbody class="divide-y divide-zinc-800 text-zinc-100">
              <tr v-for="publisher in publishers" :key="publisher.id"><td class="px-2 py-2">{{ publisher.name }}</td><td class="px-2 py-2">{{ publisher.slug }}</td><td class="px-2 py-2">{{ publisher.games_count ?? 0 }}</td><td class="px-2 py-2 flex gap-2"><button type="button" class="rounded border border-zinc-700 px-2 py-1 text-xs" @click="editPublisher(publisher)">Edit</button><button type="button" class="rounded border border-rose-500/40 px-2 py-1 text-xs text-rose-300" @click="removePublisher(publisher.id)">Delete</button></td></tr>
            </tbody>
          </table>
        </div>
      </section>

      <section class="rounded-xl border border-zinc-800 bg-zinc-900">
        <header class="border-b border-zinc-800 p-6">
          <h2 class="text-lg font-semibold text-white">Games</h2>
        </header>
        <div class="grid gap-4 p-6 md:grid-cols-5">
          <select v-model.number="gameForm.publisher_id" class="rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
            <option :value="null" disabled>Select publisher</option>
            <option v-for="publisher in publishers" :key="publisher.id" :value="publisher.id">{{ publisher.name }}</option>
          </select>
          <input v-model="gameForm.name" type="text" placeholder="Name" class="rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
          <input v-model="gameForm.slug" type="text" placeholder="Slug" class="rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
          <input v-model="gameForm.image_url" type="text" placeholder="Image URL" class="rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
          <select v-model="gameForm.category_ids" multiple class="rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white min-h-24">
            <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option>
          </select>
        </div>
        <div class="px-6 pb-4 flex gap-2">
          <button type="button" class="rounded-md bg-amber-500 px-4 py-2 text-sm font-medium text-white hover:bg-amber-600" @click="saveGame" :disabled="isLoading">
            {{ editingGameId ? 'Update' : 'Create' }}
          </button>
          <button v-if="editingGameId" type="button" class="rounded-md border border-zinc-700 px-4 py-2 text-sm text-zinc-300 hover:bg-zinc-800" @click="resetGameForm">
            Cancel
          </button>
        </div>
        <div class="overflow-x-auto px-6 pb-6">
          <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
            <thead class="text-zinc-300"><tr><th class="px-2 py-2">Name</th><th class="px-2 py-2">Slug</th><th class="px-2 py-2">Publisher</th><th class="px-2 py-2">Categories</th><th class="px-2 py-2">Actions</th></tr></thead>
            <tbody class="divide-y divide-zinc-800 text-zinc-100">
              <tr v-for="game in games" :key="game.id"><td class="px-2 py-2">{{ game.name }}</td><td class="px-2 py-2">{{ game.slug }}</td><td class="px-2 py-2">{{ publishers.find(p => p.id === game.publisher_id)?.name ?? '-' }}</td><td class="px-2 py-2">{{ (game.category_ids ?? []).map(id => categories.find(c => c.id === id)?.name).filter(Boolean).join(', ') || '-' }}</td><td class="px-2 py-2 flex gap-2"><button type="button" class="rounded border border-zinc-700 px-2 py-1 text-xs" @click="editGame(game)">Edit</button><button type="button" class="rounded border border-rose-500/40 px-2 py-1 text-xs text-rose-300" @click="removeGame(game.id)">Delete</button></td></tr>
            </tbody>
          </table>
        </div>
      </section>

      <section class="rounded-xl border border-rose-500/40 bg-rose-500/5 p-6">
        <h2 class="text-lg font-semibold text-rose-300">Danger Zone</h2>
        <p class="mt-2 text-sm text-zinc-300">
          Clears the main catalog data: games, categories, and publishers. This action cannot be undone.
        </p>
        <div class="mt-4">
          <button
            type="button"
            class="rounded-md border border-rose-500/60 bg-rose-500/10 px-4 py-2 text-sm font-medium text-rose-200 hover:bg-rose-500/20 disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="isClearingCatalog || isLoading"
            @click="clearCatalog"
          >
            {{ isClearingCatalog ? 'Clearing...' : 'Clear catalog' }}
          </button>
        </div>
      </section>
    </div>
  </SettingsSectionLayout>
</template>
