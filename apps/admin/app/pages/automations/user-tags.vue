<script setup lang="ts">
import AutomationsSectionLayout from '~/components/admin/AutomationsSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type UserTagRow = {
  id: number
  user_id: number
  tag_id: number
  source_type: string | null
  source_id: number | null
  rule_execution_id: number | null
  assigned_at: string | null
  removed_at: string | null
  removed_source_type: string | null
  removed_source_id: number | null
  removed_rule_execution_id: number | null
  user: {
    id: number
    email: string | null
  } | null
  tag: {
    id: number
    code: string
    name: string
  } | null
}

type UserTagCollectionResponse = {
  data: UserTagRow[]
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

const rows = ref<UserTagRow[]>([])
const isLoading = ref(false)
const errorMessage = ref('')

const search = ref('')
const userId = ref('')
const tagId = ref('')
const sourceType = ref('')
const isActive = ref<'all' | '1' | '0'>('all')

const perPage = ref(20)
const nextCursor = ref<string | null>(null)
const prevCursor = ref<string | null>(null)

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

const loadRows = async (cursor: string | null = null) => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const headers = authHeader.value.Authorization
      ? { Authorization: authHeader.value.Authorization }
      : undefined

    const response = await $fetch<UserTagCollectionResponse>('/api/admin/user-tags', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers,
      query: {
        per_page: perPage.value,
        cursor: cursor ?? undefined,
        search: search.value.trim() !== '' ? search.value.trim() : undefined,
        user_id: userId.value.trim() !== '' ? Number(userId.value.trim()) : undefined,
        tag_id: tagId.value.trim() !== '' ? Number(tagId.value.trim()) : undefined,
        source_type: sourceType.value.trim() !== '' ? sourceType.value.trim() : undefined,
        is_active: isActive.value !== 'all' ? Number(isActive.value) : undefined,
      },
    })

    rows.value = response.data ?? []
    nextCursor.value = response.meta?.next_cursor ?? extractCursorFromLink(response.links?.next)
    prevCursor.value = response.meta?.prev_cursor ?? extractCursorFromLink(response.links?.prev)
  } catch (error) {
    errorMessage.value = 'Failed to load user tags.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const applyFilters = async () => {
  await loadRows(null)
}

const resetFilters = async () => {
  search.value = ''
  userId.value = ''
  tagId.value = ''
  sourceType.value = ''
  isActive.value = 'all'
  await loadRows(null)
}

const goToNextPage = async () => {
  if (!nextCursor.value) {
    return
  }

  await loadRows(nextCursor.value)
}

const goToPrevPage = async () => {
  if (!prevCursor.value) {
    return
  }

  await loadRows(prevCursor.value)
}

watch(perPage, async () => {
  await loadRows(null)
})

onMounted(async () => {
  await loadRows()
})
</script>

<template>
  <AutomationsSectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex flex-wrap items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">User Tag Lifecycle / Audit</h2>

        <div class="flex flex-wrap items-center gap-2">
          <input
            v-model="search"
            type="search"
            placeholder="Search by email/tag/source"
            class="w-64 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >

          <input
            v-model="userId"
            type="number"
            min="1"
            placeholder="user_id"
            class="w-32 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >

          <input
            v-model="tagId"
            type="number"
            min="1"
            placeholder="tag_id"
            class="w-32 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >

          <input
            v-model="sourceType"
            type="text"
            placeholder="source_type"
            class="w-36 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >

          <select
            v-model="isActive"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >
            <option value="all">status: all</option>
            <option value="1">active</option>
            <option value="0">removed</option>
          </select>

          <button
            type="button"
            class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
            :disabled="isLoading"
            @click="applyFilters"
          >
            Apply
          </button>

          <button
            type="button"
            class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
            :disabled="isLoading"
            @click="resetFilters"
          >
            Reset
          </button>
        </div>
      </header>

      <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
        Loading user tags...
      </div>

      <div v-else-if="errorMessage" class="p-6">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>
      </div>

      <div v-else-if="rows.length === 0" class="p-6 text-sm text-zinc-400">
        No user tag records found.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">User</th>
              <th class="px-4 py-3 font-medium">Tag</th>
              <th class="px-4 py-3 font-medium">Assigned</th>
              <th class="px-4 py-3 font-medium">Assigned Source</th>
              <th class="px-4 py-3 font-medium">Removed</th>
              <th class="px-4 py-3 font-medium">Removed Source</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="row in rows" :key="row.id" class="hover:bg-zinc-800/40 align-top">
              <td class="px-4 py-3">
                <div>{{ row.user?.id ?? row.user_id }}</div>
                <div class="text-xs text-zinc-400">{{ row.user?.email ?? '-' }}</div>
              </td>
              <td class="px-4 py-3">
                <div class="font-medium">{{ row.tag?.name ?? '-' }}</div>
                <div class="font-mono text-xs text-amber-300">{{ row.tag?.code ?? '-' }}</div>
              </td>
              <td class="px-4 py-3">
                <div>{{ row.assigned_at ? new Date(row.assigned_at).toLocaleString() : '-' }}</div>
                <div class="text-xs text-zinc-400">execution: {{ row.rule_execution_id ?? '-' }}</div>
              </td>
              <td class="px-4 py-3">
                <div>{{ row.source_type ?? '-' }}</div>
                <div class="text-xs text-zinc-400">source_id: {{ row.source_id ?? '-' }}</div>
              </td>
              <td class="px-4 py-3">
                <div>{{ row.removed_at ? new Date(row.removed_at).toLocaleString() : '-' }}</div>
                <div class="text-xs text-zinc-400">execution: {{ row.removed_rule_execution_id ?? '-' }}</div>
              </td>
              <td class="px-4 py-3">
                <div>{{ row.removed_source_type ?? '-' }}</div>
                <div class="text-xs text-zinc-400">source_id: {{ row.removed_source_id ?? '-' }}</div>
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
  </AutomationsSectionLayout>
</template>
