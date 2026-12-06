<script setup lang="ts">
import LoyaltySectionLayout from '~/components/admin/LoyaltySectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type CasinoRank = {
  id: number
  code: string
  name: string
  threshold_xp: number
  sort_order: number
  is_active: boolean
  benefits: Record<string, unknown> | null
  avatar_url: string | null
  created_at: string | null
  updated_at: string | null
}

type RankCollectionResponse = {
  data: CasinoRank[]
  meta?: {
    next_cursor?: string | null
    prev_cursor?: string | null
  }
  links?: {
    next?: string | null
    prev?: string | null
  }
}

type RankResponse = {
  data: CasinoRank
}

type RankForm = {
  code: string
  name: string
  threshold_xp: number
  sort_order: number
  is_active: boolean
  benefitsJson: string
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const ranks = ref<CasinoRank[]>([])
const isLoading = ref(false)
const isSubmitting = ref(false)
const errorMessage = ref('')
const successMessage = ref('')
const perPage = ref(50)
const nextCursor = ref<string | null>(null)
const prevCursor = ref<string | null>(null)
const editingRankId = ref<number | null>(null)
const deletingRankId = ref<number | null>(null)

const newRank = reactive<RankForm>({
  code: '',
  name: '',
  threshold_xp: 0,
  sort_order: 0,
  is_active: true,
  benefitsJson: '',
})

const editRank = reactive<RankForm>({
  code: '',
  name: '',
  threshold_xp: 0,
  sort_order: 0,
  is_active: true,
  benefitsJson: '',
})

const perPageOptions = [20, 50, 100]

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

const formatBenefits = (benefits: Record<string, unknown> | null): string => {
  if (!benefits) {
    return ''
  }

  return JSON.stringify(benefits, null, 2)
}

const parseBenefits = (value: string): Record<string, unknown> | null => {
  const trimmed = value.trim()
  if (trimmed === '') {
    return null
  }

  const parsed = JSON.parse(trimmed) as unknown
  if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
    throw new Error('Benefits must be a JSON object.')
  }

  return parsed as Record<string, unknown>
}

const resetNewRank = () => {
  newRank.code = ''
  newRank.name = ''
  newRank.threshold_xp = 0
  newRank.sort_order = 0
  newRank.is_active = true
  newRank.benefitsJson = ''
}

const loadRanks = async (cursor: string | null = null) => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<RankCollectionResponse>('/api/admin/ranks', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      query: {
        per_page: perPage.value,
        cursor: cursor ?? undefined,
      },
    })

    ranks.value = response.data ?? []
    nextCursor.value = response.meta?.next_cursor ?? extractCursorFromLink(response.links?.next)
    prevCursor.value = response.meta?.prev_cursor ?? extractCursorFromLink(response.links?.prev)
  } catch (error) {
    errorMessage.value = 'Failed to load ranks.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const createRank = async () => {
  if (newRank.code.trim() === '' || newRank.name.trim() === '') {
    errorMessage.value = 'Code and name are required.'
    return
  }

  isSubmitting.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const response = await $fetch<RankResponse>('/api/admin/ranks', {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      body: {
        code: newRank.code.trim(),
        name: newRank.name.trim(),
        threshold_xp: Number(newRank.threshold_xp),
        sort_order: Number(newRank.sort_order),
        is_active: newRank.is_active,
        benefits: parseBenefits(newRank.benefitsJson),
      },
    })

    successMessage.value = `Rank ${response.data.name} created.`
    resetNewRank()
    await loadRanks(null)
  } catch (error) {
    errorMessage.value = error instanceof SyntaxError
      ? 'Benefits JSON is invalid.'
      : error instanceof Error
        ? error.message
        : 'Failed to create rank.'
    console.error(error)
  } finally {
    isSubmitting.value = false
  }
}

const startEditing = (rank: CasinoRank) => {
  editingRankId.value = rank.id
  successMessage.value = ''
  errorMessage.value = ''
  editRank.code = rank.code
  editRank.name = rank.name
  editRank.threshold_xp = rank.threshold_xp
  editRank.sort_order = rank.sort_order
  editRank.is_active = rank.is_active
  editRank.benefitsJson = formatBenefits(rank.benefits)
}

const cancelEditing = () => {
  editingRankId.value = null
  editRank.code = ''
  editRank.name = ''
  editRank.threshold_xp = 0
  editRank.sort_order = 0
  editRank.is_active = true
  editRank.benefitsJson = ''
}

const updateRank = async (rank: CasinoRank) => {
  if (editRank.code.trim() === '' || editRank.name.trim() === '') {
    errorMessage.value = 'Code and name are required.'
    return
  }

  isSubmitting.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const response = await $fetch<RankResponse>(`/api/admin/ranks/${rank.id}`, {
      method: 'PUT',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      body: {
        code: editRank.code.trim(),
        name: editRank.name.trim(),
        threshold_xp: Number(editRank.threshold_xp),
        sort_order: Number(editRank.sort_order),
        is_active: editRank.is_active,
        benefits: parseBenefits(editRank.benefitsJson),
      },
    })

    successMessage.value = `Rank ${response.data.name} updated.`
    cancelEditing()
    await loadRanks(null)
  } catch (error) {
    errorMessage.value = error instanceof SyntaxError
      ? 'Benefits JSON is invalid.'
      : error instanceof Error
        ? error.message
        : 'Failed to update rank.'
    console.error(error)
  } finally {
    isSubmitting.value = false
  }
}

const deleteRank = async (rank: CasinoRank) => {
  const shouldDelete = confirm(`Delete rank ${rank.name} (${rank.code})?`)
  if (!shouldDelete) {
    return
  }

  deletingRankId.value = rank.id
  errorMessage.value = ''
  successMessage.value = ''

  try {
    await $fetch(`/api/admin/ranks/${rank.id}`, {
      method: 'DELETE',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    successMessage.value = `Rank ${rank.name} deleted.`
    await loadRanks(null)
  } catch (error) {
    errorMessage.value = 'Failed to delete rank.'
    console.error(error)
  } finally {
    deletingRankId.value = null
  }
}

const goToNextPage = async () => {
  if (!nextCursor.value) {
    return
  }

  await loadRanks(nextCursor.value)
}

const goToPrevPage = async () => {
  if (!prevCursor.value) {
    return
  }

  await loadRanks(prevCursor.value)
}

watch(perPage, async () => {
  await loadRanks(null)
})

onMounted(async () => {
  await loadRanks()
})
</script>

<template>
  <LoyaltySectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="space-y-1 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Ranks</h2>
        <p class="text-sm text-zinc-400">Configure XP thresholds and active loyalty ranks.</p>
      </header>

      <div class="border-b border-zinc-800 p-6">
        <h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-400">Create Rank</h3>

        <div class="mt-3 grid gap-3 xl:grid-cols-[minmax(120px,0.8fr)_minmax(160px,1fr)_140px_120px_120px_minmax(220px,1.5fr)_auto]">
          <input
            v-model="newRank.code"
            type="text"
            placeholder="code"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isSubmitting"
          >

          <input
            v-model="newRank.name"
            type="text"
            placeholder="name"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isSubmitting"
          >

          <input
            v-model.number="newRank.threshold_xp"
            type="number"
            min="0"
            placeholder="threshold XP"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isSubmitting"
          >

          <input
            v-model.number="newRank.sort_order"
            type="number"
            min="0"
            placeholder="sort"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isSubmitting"
          >

          <label class="inline-flex items-center gap-2 rounded-md border border-zinc-700 px-3 py-2 text-sm text-zinc-300">
            <input
              v-model="newRank.is_active"
              type="checkbox"
              :disabled="isSubmitting"
            >
            Active
          </label>

          <textarea
            v-model="newRank.benefitsJson"
            rows="1"
            placeholder='benefits JSON, e.g. {"cashback_percent": 2}'
            class="min-h-10 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 font-mono text-xs text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isSubmitting"
          />

          <button
            type="button"
            class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-sm font-medium text-emerald-300 hover:bg-emerald-500/20 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="isSubmitting"
            @click="createRank"
          >
            Create
          </button>
        </div>
      </div>

      <div v-if="successMessage" class="p-6 pb-0">
        <p class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
          {{ successMessage }}
        </p>
      </div>

      <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
        Loading ranks...
      </div>

      <div v-else-if="errorMessage" class="p-6">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>
      </div>

      <div v-else-if="ranks.length === 0" class="p-6 text-sm text-zinc-400">
        No ranks found.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">Image</th>
              <th class="px-4 py-3 font-medium">Code</th>
              <th class="px-4 py-3 font-medium">Name</th>
              <th class="px-4 py-3 font-medium">Threshold XP</th>
              <th class="px-4 py-3 font-medium">Sort</th>
              <th class="px-4 py-3 font-medium">Status</th>
              <th class="px-4 py-3 font-medium">Benefits</th>
              <th class="px-4 py-3 font-medium">Updated</th>
              <th class="px-4 py-3 font-medium">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="rank in ranks" :key="rank.id" class="hover:bg-zinc-800/40 align-top">
              <template v-if="editingRankId === rank.id">
                <td class="px-4 py-3">
                  <div class="flex h-14 w-14 items-center justify-center overflow-hidden rounded-lg border border-zinc-700 bg-zinc-950/60">
                    <img
                      v-if="rank.avatar_url"
                      :src="rank.avatar_url"
                      :alt="`${rank.name} rank`"
                      class="h-full w-full object-contain"
                      width="56"
                      height="56"
                    >
                    <span v-else class="text-xs text-zinc-600">—</span>
                  </div>
                </td>
                <td class="px-4 py-3">
                  <input
                    v-model="editRank.code"
                    type="text"
                    class="w-36 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 font-mono text-xs text-zinc-100 focus:border-amber-500 focus:outline-none"
                    :disabled="isSubmitting"
                  >
                </td>
                <td class="px-4 py-3">
                  <input
                    v-model="editRank.name"
                    type="text"
                    class="w-44 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
                    :disabled="isSubmitting"
                  >
                </td>
                <td class="px-4 py-3">
                  <input
                    v-model.number="editRank.threshold_xp"
                    type="number"
                    min="0"
                    class="w-36 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
                    :disabled="isSubmitting"
                  >
                </td>
                <td class="px-4 py-3">
                  <input
                    v-model.number="editRank.sort_order"
                    type="number"
                    min="0"
                    class="w-24 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
                    :disabled="isSubmitting"
                  >
                </td>
                <td class="px-4 py-3">
                  <label class="inline-flex items-center gap-2 rounded-md border border-zinc-700 px-3 py-2 text-sm text-zinc-300">
                    <input
                      v-model="editRank.is_active"
                      type="checkbox"
                      :disabled="isSubmitting"
                    >
                    Active
                  </label>
                </td>
                <td class="px-4 py-3">
                  <textarea
                    v-model="editRank.benefitsJson"
                    rows="4"
                    class="w-80 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 font-mono text-xs text-zinc-100 focus:border-amber-500 focus:outline-none"
                    :disabled="isSubmitting"
                  />
                </td>
                <td class="px-4 py-3 text-zinc-400">
                  {{ rank.updated_at ? new Date(rank.updated_at).toLocaleString() : '-' }}
                </td>
                <td class="px-4 py-3">
                  <div class="flex items-center gap-2">
                    <button
                      type="button"
                      class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-1.5 text-xs font-medium text-emerald-300 hover:bg-emerald-500/20 disabled:cursor-not-allowed disabled:opacity-50"
                      :disabled="isSubmitting"
                      @click="updateRank(rank)"
                    >
                      Save
                    </button>
                    <button
                      type="button"
                      class="rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-50"
                      :disabled="isSubmitting"
                      @click="cancelEditing"
                    >
                      Cancel
                    </button>
                  </div>
                </td>
              </template>

              <template v-else>
                <td class="px-4 py-3">
                  <div class="flex h-14 w-14 items-center justify-center overflow-hidden rounded-lg border border-zinc-700 bg-zinc-950/60">
                    <img
                      v-if="rank.avatar_url"
                      :src="rank.avatar_url"
                      :alt="`${rank.name} rank`"
                      class="h-full w-full object-contain"
                      width="56"
                      height="56"
                      loading="lazy"
                    >
                    <span v-else class="text-xs text-zinc-600">—</span>
                  </div>
                </td>
                <td class="px-4 py-3 font-mono text-xs text-amber-300">{{ rank.code }}</td>
                <td class="px-4 py-3 font-medium">{{ rank.name }}</td>
                <td class="px-4 py-3">{{ rank.threshold_xp.toLocaleString() }}</td>
                <td class="px-4 py-3">{{ rank.sort_order }}</td>
                <td class="px-4 py-3">
                  <span
                    :class="[
                      'inline-flex rounded-full px-2.5 py-1 text-xs font-medium',
                      rank.is_active
                        ? 'bg-emerald-500/10 text-emerald-300'
                        : 'bg-zinc-800 text-zinc-400',
                    ]"
                  >
                    {{ rank.is_active ? 'active' : 'inactive' }}
                  </span>
                </td>
                <td class="max-w-sm px-4 py-3">
                  <pre v-if="rank.benefits" class="whitespace-pre-wrap rounded-md bg-zinc-950 p-2 font-mono text-xs text-zinc-300">{{ formatBenefits(rank.benefits) }}</pre>
                  <span v-else class="text-zinc-500">-</span>
                </td>
                <td class="px-4 py-3 text-zinc-400">
                  {{ rank.updated_at ? new Date(rank.updated_at).toLocaleString() : '-' }}
                </td>
                <td class="px-4 py-3">
                  <div class="flex items-center gap-2">
                    <button
                      type="button"
                      class="rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-200 hover:bg-zinc-800"
                      :disabled="isSubmitting || deletingRankId === rank.id"
                      @click="startEditing(rank)"
                    >
                      Edit
                    </button>
                    <button
                      type="button"
                      class="rounded-md border border-rose-500/30 bg-rose-500/10 px-3 py-1.5 text-xs font-medium text-rose-300 hover:bg-rose-500/20 disabled:cursor-not-allowed disabled:opacity-50"
                      :disabled="isSubmitting || deletingRankId === rank.id"
                      @click="deleteRank(rank)"
                    >
                      {{ deletingRankId === rank.id ? 'Deleting...' : 'Delete' }}
                    </button>
                  </div>
                </td>
              </template>
            </tr>
          </tbody>
        </table>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-800 p-4">
          <label class="flex items-center gap-2 text-sm text-zinc-300">
            Per page
            <select
              v-model.number="perPage"
              class="rounded-md border border-zinc-700 bg-zinc-950 px-2 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
              :disabled="isLoading || isSubmitting"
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
              :disabled="isLoading || isSubmitting || !prevCursor"
              @click="goToPrevPage"
            >
              Previous
            </button>

            <button
              type="button"
              class="rounded-md border border-zinc-700 px-3 py-2 text-sm text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-50"
              :disabled="isLoading || isSubmitting || !nextCursor"
              @click="goToNextPage"
            >
              Next
            </button>
          </div>
        </div>
      </div>
    </section>
  </LoyaltySectionLayout>
</template>
