<script setup lang="ts">
definePageMeta({
  layout: 'dashboard',
})

type AdminBanner = {
  id: number
  title: Record<string, string>
  image_url: string
  link_type: string
  link_target: string | null
  status: string
  audience: string
  bonus?: {
    id: number
    code: string
    name: string
    status: string
  } | null
  placements?: Array<{
    placement_key: string | null
    placement_label: string | null
    sort_order: number
    is_active: boolean
  }>
}

type BannerCollectionResponse = {
  data: AdminBanner[]
  meta?: {
    next_cursor?: string | null
    prev_cursor?: string | null
  }
  links?: {
    next?: string | null
    prev?: string | null
  }
}

type BannerPlacement = {
  id: number
  key: string
  label: string
  is_active: boolean
  include_in_bootstrap: boolean
  max_items: number | null
}

type PlacementCollectionResponse = {
  data: BannerPlacement[]
}

type PlacementActionResponse = {
  data: BannerPlacement
  message?: string
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const banners = ref<AdminBanner[]>([])
const placements = ref<BannerPlacement[]>([])
const isLoading = ref(false)
const isLoadingPlacements = ref(false)
const errorMessage = ref('')
const placementErrorMessage = ref('')
const search = ref('')
const status = ref('')
const audience = ref('')
const linkType = ref('')
const perPage = ref(20)
const nextCursor = ref<string | null>(null)
const prevCursor = ref<string | null>(null)
const deletingBannerId = ref<number | null>(null)
const deactivatingBannerId = ref<number | null>(null)
const activatingBannerId = ref<number | null>(null)
const savingPlacementId = ref<number | 'new' | null>(null)
const deletingPlacementId = ref<number | null>(null)

const placementForm = reactive({
  key: '',
  label: '',
  is_active: true,
  include_in_bootstrap: false,
  max_items: 6 as number | null,
})

const statusOptions = ['draft', 'active', 'inactive']
const audienceOptions = ['all', 'guests', 'authenticated']
const linkTypeOptions = ['none', 'internal', 'external', 'bonus', 'game', 'category']
const perPageOptions = [10, 20, 50, 100]

const headers = computed(() => authHeader.value.Authorization
  ? { Authorization: authHeader.value.Authorization }
  : undefined)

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

const localizedTitle = (title: Record<string, string> | null | undefined): string => {
  if (!title) {
    return ''
  }

  return title.en || Object.values(title).find(Boolean) || ''
}

const loadBanners = async (cursor: string | null = null) => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<BannerCollectionResponse>('/api/admin/banners', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      query: {
        per_page: perPage.value,
        cursor: cursor ?? undefined,
        search: search.value.trim() || undefined,
        status: status.value || undefined,
        audience: audience.value || undefined,
        link_type: linkType.value || undefined,
      },
    })

    banners.value = response.data ?? []
    nextCursor.value = response.meta?.next_cursor ?? extractCursorFromLink(response.links?.next)
    prevCursor.value = response.meta?.prev_cursor ?? extractCursorFromLink(response.links?.prev)
  } catch (error) {
    errorMessage.value = 'Failed to load banners.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const loadPlacements = async () => {
  isLoadingPlacements.value = true
  placementErrorMessage.value = ''

  try {
    const response = await $fetch<PlacementCollectionResponse>('/api/admin/banner-placements', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      query: {
        per_page: 100,
      },
    })

    placements.value = response.data ?? []
  } catch (error) {
    placementErrorMessage.value = 'Failed to load banner placements.'
    console.error(error)
  } finally {
    isLoadingPlacements.value = false
  }
}

const applyFilters = async () => {
  await loadBanners(null)
}

const resetFilters = async () => {
  search.value = ''
  status.value = ''
  audience.value = ''
  linkType.value = ''
  await loadBanners(null)
}

const goToNextPage = async () => {
  if (nextCursor.value) {
    await loadBanners(nextCursor.value)
  }
}

const goToPrevPage = async () => {
  if (prevCursor.value) {
    await loadBanners(prevCursor.value)
  }
}

const activateBanner = async (banner: AdminBanner) => {
  activatingBannerId.value = banner.id
  errorMessage.value = ''

  try {
    await $fetch(`/api/admin/banners/${banner.id}/activate`, {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    await loadBanners(null)
  } catch (error) {
    errorMessage.value = 'Failed to activate banner.'
    console.error(error)
  } finally {
    activatingBannerId.value = null
  }
}

const deactivateBanner = async (banner: AdminBanner) => {
  deactivatingBannerId.value = banner.id
  errorMessage.value = ''

  try {
    await $fetch(`/api/admin/banners/${banner.id}/deactivate`, {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    await loadBanners(null)
  } catch (error) {
    errorMessage.value = 'Failed to deactivate banner.'
    console.error(error)
  } finally {
    deactivatingBannerId.value = null
  }
}

const deleteBanner = async (banner: AdminBanner) => {
  const confirmed = window.confirm(`Delete banner ${localizedTitle(banner.title) || banner.id}?`)
  if (!confirmed) {
    return
  }

  deletingBannerId.value = banner.id
  errorMessage.value = ''

  try {
    await $fetch(`/api/admin/banners/${banner.id}`, {
      method: 'DELETE',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    await loadBanners(null)
  } catch (error) {
    errorMessage.value = 'Failed to delete banner.'
    console.error(error)
  } finally {
    deletingBannerId.value = null
  }
}

const resetPlacementForm = () => {
  placementForm.key = ''
  placementForm.label = ''
  placementForm.is_active = true
  placementForm.include_in_bootstrap = false
  placementForm.max_items = 6
}

const createPlacement = async () => {
  savingPlacementId.value = 'new'
  placementErrorMessage.value = ''

  try {
    await $fetch<PlacementActionResponse>('/api/admin/banner-placements', {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      body: {
        key: placementForm.key.trim(),
        label: placementForm.label.trim(),
        is_active: placementForm.is_active,
        include_in_bootstrap: placementForm.include_in_bootstrap,
        max_items: placementForm.max_items,
      },
    })

    resetPlacementForm()
    await loadPlacements()
  } catch (error: any) {
    placementErrorMessage.value = error?.data?.message || 'Failed to create placement.'
    console.error(error)
  } finally {
    savingPlacementId.value = null
  }
}

const updatePlacement = async (placement: BannerPlacement) => {
  savingPlacementId.value = placement.id
  placementErrorMessage.value = ''

  try {
    await $fetch<PlacementActionResponse>(`/api/admin/banner-placements/${placement.id}`, {
      method: 'PUT',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      body: {
        key: placement.key.trim(),
        label: placement.label.trim(),
        is_active: placement.is_active,
        include_in_bootstrap: placement.include_in_bootstrap,
        max_items: placement.max_items,
      },
    })

    await loadPlacements()
  } catch (error: any) {
    placementErrorMessage.value = error?.data?.message || 'Failed to update placement.'
    console.error(error)
  } finally {
    savingPlacementId.value = null
  }
}

const deletePlacement = async (placement: BannerPlacement) => {
  const confirmed = window.confirm(`Delete placement ${placement.label}? Attached banner order will be removed.`)
  if (!confirmed) {
    return
  }

  deletingPlacementId.value = placement.id
  placementErrorMessage.value = ''

  try {
    await $fetch(`/api/admin/banner-placements/${placement.id}`, {
      method: 'DELETE',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    await loadPlacements()
    await loadBanners(null)
  } catch (error: any) {
    placementErrorMessage.value = error?.data?.message || 'Failed to delete placement.'
    console.error(error)
  } finally {
    deletingPlacementId.value = null
  }
}

watch(perPage, async () => {
  await loadBanners(null)
})

onMounted(async () => {
  await Promise.all([
    loadBanners(),
    loadPlacements(),
  ])
})
</script>

<template>
  <section class="space-y-6">
    <div>
      <h1 class="text-2xl font-bold tracking-tight text-white">Banners</h1>
      <p class="mt-1 text-sm text-zinc-400">Manage banner content and display placements.</p>
    </div>

    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex flex-wrap items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Banner Library</h2>

        <div class="flex flex-wrap items-center gap-2">
          <NuxtLink
            to="/banners/new"
            class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-sm font-medium text-emerald-300 hover:bg-emerald-500/20"
          >
            Create Banner
          </NuxtLink>

          <input
            v-model="search"
            type="search"
            placeholder="Search title/link/image"
            class="w-60 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >

          <select v-model="status" class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none" :disabled="isLoading">
            <option value="">status: all</option>
            <option v-for="option in statusOptions" :key="option" :value="option">{{ option }}</option>
          </select>

          <select v-model="audience" class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none" :disabled="isLoading">
            <option value="">audience: all</option>
            <option v-for="option in audienceOptions" :key="option" :value="option">{{ option }}</option>
          </select>

          <select v-model="linkType" class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none" :disabled="isLoading">
            <option value="">link: all</option>
            <option v-for="option in linkTypeOptions" :key="option" :value="option">{{ option }}</option>
          </select>

          <button type="button" class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800" :disabled="isLoading" @click="applyFilters">
            Apply
          </button>

          <button type="button" class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800" :disabled="isLoading" @click="resetFilters">
            Reset
          </button>
        </div>
      </header>

      <div v-if="isLoading" class="p-6 text-sm text-zinc-400">Loading banners...</div>

      <div v-else-if="errorMessage" class="p-6">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">{{ errorMessage }}</p>
      </div>

      <div v-else-if="banners.length === 0" class="p-6 text-sm text-zinc-400">No banners found.</div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">Preview</th>
              <th class="px-4 py-3 font-medium">Title</th>
              <th class="px-4 py-3 font-medium">Status</th>
              <th class="px-4 py-3 font-medium">Audience</th>
              <th class="px-4 py-3 font-medium">Link</th>
              <th class="px-4 py-3 font-medium">Placements</th>
              <th class="px-4 py-3 font-medium">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="banner in banners" :key="banner.id" class="hover:bg-zinc-800/40">
              <td class="px-4 py-3">
                <div class="h-14 w-24 overflow-hidden rounded-md border border-zinc-800 bg-zinc-950">
                  <img :src="banner.image_url" :alt="localizedTitle(banner.title)" class="h-full w-full object-cover">
                </div>
              </td>
              <td class="px-4 py-3">
                <div class="font-medium text-white">{{ localizedTitle(banner.title) || `Banner #${banner.id}` }}</div>
                <div class="mt-1 max-w-xs truncate text-xs text-zinc-500">{{ banner.image_url }}</div>
              </td>
              <td class="px-4 py-3">{{ banner.status }}</td>
              <td class="px-4 py-3">{{ banner.audience }}</td>
              <td class="px-4 py-3">
                <div>{{ banner.link_type }}</div>
                <div class="max-w-xs truncate text-xs text-zinc-500">{{ banner.bonus?.code ?? banner.link_target ?? '-' }}</div>
              </td>
              <td class="px-4 py-3">
                <div v-if="banner.placements?.length" class="flex max-w-xs flex-wrap gap-1">
                  <span
                    v-for="placement in banner.placements"
                    :key="`${banner.id}-${placement.placement_key}`"
                    class="rounded border border-zinc-700 px-2 py-0.5 text-xs text-zinc-300"
                  >
                    {{ placement.placement_key }} #{{ placement.sort_order }}
                  </span>
                </div>
                <span v-else class="text-zinc-500">-</span>
              </td>
              <td class="px-4 py-3">
                <div class="flex flex-wrap items-center gap-2">
                  <NuxtLink :to="`/banners/${banner.id}`" class="inline-flex rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-200 hover:bg-zinc-800">
                    Edit
                  </NuxtLink>
                  <button
                    v-if="banner.status !== 'active'"
                    type="button"
                    class="inline-flex rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-1.5 text-xs font-medium text-emerald-300 hover:bg-emerald-500/20 disabled:opacity-50"
                    :disabled="activatingBannerId === banner.id"
                    @click="activateBanner(banner)"
                  >
                    {{ activatingBannerId === banner.id ? 'Activating...' : 'Activate' }}
                  </button>
                  <button
                    v-if="banner.status === 'active'"
                    type="button"
                    class="inline-flex rounded-md border border-amber-500/30 bg-amber-500/10 px-3 py-1.5 text-xs font-medium text-amber-300 hover:bg-amber-500/20 disabled:opacity-50"
                    :disabled="deactivatingBannerId === banner.id"
                    @click="deactivateBanner(banner)"
                  >
                    {{ deactivatingBannerId === banner.id ? 'Deactivating...' : 'Deactivate' }}
                  </button>
                  <button
                    type="button"
                    class="inline-flex rounded-md border border-rose-500/30 bg-rose-500/10 px-3 py-1.5 text-xs font-medium text-rose-300 hover:bg-rose-500/20 disabled:opacity-50"
                    :disabled="deletingBannerId === banner.id"
                    @click="deleteBanner(banner)"
                  >
                    {{ deletingBannerId === banner.id ? 'Deleting...' : 'Delete' }}
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-800 p-4">
          <label class="flex items-center gap-2 text-sm text-zinc-300">
            Per page
            <select v-model.number="perPage" class="rounded-md border border-zinc-700 bg-zinc-950 px-2 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none" :disabled="isLoading">
              <option v-for="option in perPageOptions" :key="option" :value="option">{{ option }}</option>
            </select>
          </label>

          <div class="flex items-center gap-2">
            <button type="button" class="rounded-md border border-zinc-700 px-3 py-2 text-sm text-zinc-300 hover:bg-zinc-800 disabled:opacity-50" :disabled="isLoading || !prevCursor" @click="goToPrevPage">
              Previous
            </button>
            <button type="button" class="rounded-md border border-zinc-700 px-3 py-2 text-sm text-zinc-300 hover:bg-zinc-800 disabled:opacity-50" :disabled="isLoading || !nextCursor" @click="goToNextPage">
              Next
            </button>
          </div>
        </div>
      </div>
    </section>

    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Placements</h2>
      </header>

      <div class="space-y-5 p-6">
        <div v-if="placementErrorMessage" class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ placementErrorMessage }}
        </div>

        <form class="grid grid-cols-1 gap-3 rounded-lg border border-zinc-800 bg-zinc-950/50 p-4 md:grid-cols-5" @submit.prevent="createPlacement">
          <input v-model="placementForm.key" type="text" required placeholder="home_carousel" class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 outline-none ring-amber-500/50 focus:ring">
          <input v-model="placementForm.label" type="text" required placeholder="Home carousel" class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 outline-none ring-amber-500/50 focus:ring">
          <input v-model.number="placementForm.max_items" type="number" min="1" max="100" placeholder="Max items" class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 outline-none ring-amber-500/50 focus:ring">
          <label class="flex items-center gap-2 text-sm text-zinc-300">
            <input v-model="placementForm.include_in_bootstrap" type="checkbox" class="h-4 w-4 rounded border-zinc-700 bg-zinc-950 text-amber-500">
            Bootstrap
          </label>
          <button type="submit" class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-sm font-medium text-emerald-300 hover:bg-emerald-500/20 disabled:opacity-50" :disabled="savingPlacementId === 'new'">
            {{ savingPlacementId === 'new' ? 'Creating...' : 'Create Placement' }}
          </button>
        </form>

        <div v-if="isLoadingPlacements" class="text-sm text-zinc-400">Loading placements...</div>
        <div v-else-if="placements.length === 0" class="text-sm text-zinc-400">No placements found.</div>
        <div v-else class="overflow-x-auto">
          <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
            <thead class="bg-zinc-950/40 text-zinc-300">
              <tr>
                <th class="px-4 py-3 font-medium">Key</th>
                <th class="px-4 py-3 font-medium">Label</th>
                <th class="px-4 py-3 font-medium">Max</th>
                <th class="px-4 py-3 font-medium">Active</th>
                <th class="px-4 py-3 font-medium">Bootstrap</th>
                <th class="px-4 py-3 font-medium">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-zinc-800">
              <tr v-for="placement in placements" :key="placement.id">
                <td class="px-4 py-3">
                  <input v-model="placement.key" type="text" class="w-48 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 font-mono text-xs text-zinc-100 outline-none ring-amber-500/50 focus:ring">
                </td>
                <td class="px-4 py-3">
                  <input v-model="placement.label" type="text" class="w-56 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 outline-none ring-amber-500/50 focus:ring">
                </td>
                <td class="px-4 py-3">
                  <input v-model.number="placement.max_items" type="number" min="1" max="100" class="w-24 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 outline-none ring-amber-500/50 focus:ring">
                </td>
                <td class="px-4 py-3">
                  <input v-model="placement.is_active" type="checkbox" class="h-4 w-4 rounded border-zinc-700 bg-zinc-950 text-amber-500">
                </td>
                <td class="px-4 py-3">
                  <input v-model="placement.include_in_bootstrap" type="checkbox" class="h-4 w-4 rounded border-zinc-700 bg-zinc-950 text-amber-500">
                </td>
                <td class="px-4 py-3">
                  <div class="flex items-center gap-2">
                    <button type="button" class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-1.5 text-xs font-medium text-emerald-300 hover:bg-emerald-500/20 disabled:opacity-50" :disabled="savingPlacementId === placement.id" @click="updatePlacement(placement)">
                      {{ savingPlacementId === placement.id ? 'Saving...' : 'Save' }}
                    </button>
                    <button type="button" class="rounded-md border border-rose-500/30 bg-rose-500/10 px-3 py-1.5 text-xs font-medium text-rose-300 hover:bg-rose-500/20 disabled:opacity-50" :disabled="deletingPlacementId === placement.id" @click="deletePlacement(placement)">
                      {{ deletingPlacementId === placement.id ? 'Deleting...' : 'Delete' }}
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </section>
</template>
