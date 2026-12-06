<script setup lang="ts">
import { computed } from 'vue'

definePageMeta({
  layout: 'dashboard',
})

type PlayerTagRow = {
  id: number
  user_id: number
  tag_id: number
  source_type: string | null
  source_id: number | null
  rule_execution_id: number | null
  assigned_at: string | null
  tag: {
    id: number
    code: string
    name: string
    is_active?: boolean
  } | null
}

type AvailableTag = {
  id: number
  code: string
  name: string
  is_active: boolean
}

type PlayerTagsResponse = {
  data: PlayerTagRow[]
}

type AvailableTagsResponse = {
  data: AvailableTag[]
}

type ActionResponse = {
  message?: string
  meta?: {
    applied?: boolean
    reason?: string | null
  }
}

const route = useRoute()
const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const playerId = computed(() => String(route.params.player ?? ''))

const activeTags = ref<PlayerTagRow[]>([])
const availableTags = ref<AvailableTag[]>([])
const selectedTagId = ref('')

const isLoading = ref(false)
const isSubmitting = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const headers = computed(() => authHeader.value.Authorization
  ? { Authorization: authHeader.value.Authorization }
  : undefined)

const assignableTags = computed(() => {
  const assigned = new Set(activeTags.value.map(row => row.tag_id))

  return availableTags.value.filter(tag => !assigned.has(tag.id))
})

const loadData = async () => {
  if (!playerId.value) {
    errorMessage.value = 'Player id is missing.'
    return
  }

  isLoading.value = true
  errorMessage.value = ''

  try {
    const [playerTagsResponse, allTagsResponse] = await Promise.all([
      $fetch<PlayerTagsResponse>(`/api/admin/players/${playerId.value}/tags`, {
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        headers: headers.value,
      }),
      $fetch<AvailableTagsResponse>('/api/admin/tags', {
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        headers: headers.value,
        query: {
          is_active: 1,
          per_page: 100,
        },
      }),
    ])

    activeTags.value = playerTagsResponse.data ?? []
    availableTags.value = allTagsResponse.data ?? []

    if (selectedTagId.value !== '' && !assignableTags.value.some(tag => String(tag.id) === selectedTagId.value)) {
      selectedTagId.value = ''
    }
  } catch (error) {
    errorMessage.value = 'Failed to load player tags.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const assignTag = async () => {
  if (!playerId.value || selectedTagId.value === '') {
    return
  }

  isSubmitting.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const response = await $fetch<ActionResponse>(`/api/admin/players/${playerId.value}/tags`, {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      body: {
        tag_id: Number(selectedTagId.value),
      },
    })

    successMessage.value = response.message ?? 'Tag assignment completed.'
    await loadData()
  } catch (error) {
    errorMessage.value = 'Failed to assign tag.'
    console.error(error)
  } finally {
    isSubmitting.value = false
  }
}

const removeTag = async (tagId: number) => {
  if (!playerId.value) {
    return
  }

  isSubmitting.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const response = await $fetch<ActionResponse>(`/api/admin/players/${playerId.value}/tags/${tagId}`, {
      method: 'DELETE',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    successMessage.value = response.message ?? 'Tag removal completed.'
    await loadData()
  } catch (error) {
    errorMessage.value = 'Failed to remove tag.'
    console.error(error)
  } finally {
    isSubmitting.value = false
  }
}

onMounted(async () => {
  await loadData()
})
</script>

<template>
  <section class="rounded-xl border border-zinc-800 bg-zinc-900">
    <header class="flex flex-wrap items-center justify-between gap-4 border-b border-zinc-800 p-6">
      <h2 class="text-lg font-semibold text-white">Tags</h2>

      <div class="flex flex-wrap items-center gap-2">
        <select
          v-model="selectedTagId"
          class="min-w-64 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
          :disabled="isLoading || isSubmitting"
        >
          <option value="">Select tag to assign</option>
          <option
            v-for="tag in assignableTags"
            :key="tag.id"
            :value="String(tag.id)"
          >
            {{ tag.code }} - {{ tag.name }}
          </option>
        </select>

        <button
          type="button"
          class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-50"
          :disabled="isLoading || isSubmitting || selectedTagId === ''"
          @click="assignTag"
        >
          Assign
        </button>

        <button
          type="button"
          class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
          :disabled="isLoading || isSubmitting"
          @click="loadData"
        >
          Refresh
        </button>
      </div>
    </header>

    <div v-if="errorMessage" class="p-6 pb-0">
      <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
        {{ errorMessage }}
      </p>
    </div>

    <div v-if="successMessage" class="p-6 pb-0">
      <p class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
        {{ successMessage }}
      </p>
    </div>

    <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
      Loading player tags...
    </div>

    <div v-else-if="activeTags.length === 0" class="p-6 text-sm text-zinc-400">
      No active tags.
    </div>

    <div v-else class="overflow-x-auto">
      <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
        <thead class="bg-zinc-950/40 text-zinc-300">
          <tr>
            <th class="px-4 py-3 font-medium">Tag</th>
            <th class="px-4 py-3 font-medium">Name</th>
            <th class="px-4 py-3 font-medium">Assigned At</th>
            <th class="px-4 py-3 font-medium">Source</th>
            <th class="px-4 py-3 font-medium">Rule Execution</th>
            <th class="px-4 py-3 font-medium">Action</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-zinc-800 text-zinc-100">
          <tr v-for="row in activeTags" :key="row.id" class="hover:bg-zinc-800/40 align-top">
            <td class="px-4 py-3 font-mono text-xs text-amber-300">{{ row.tag?.code ?? '-' }}</td>
            <td class="px-4 py-3">{{ row.tag?.name ?? '-' }}</td>
            <td class="px-4 py-3">{{ row.assigned_at ? new Date(row.assigned_at).toLocaleString() : '-' }}</td>
            <td class="px-4 py-3">{{ row.source_type ?? '-' }} {{ row.source_id ?? '' }}</td>
            <td class="px-4 py-3">{{ row.rule_execution_id ?? '-' }}</td>
            <td class="px-4 py-3">
              <button
                type="button"
                class="rounded-md border border-rose-500/30 bg-rose-500/10 px-3 py-1.5 text-xs font-medium text-rose-300 hover:bg-rose-500/20 disabled:cursor-not-allowed disabled:opacity-50"
                :disabled="isSubmitting"
                @click="removeTag(row.tag_id)"
              >
                Remove
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
