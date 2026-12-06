<script setup lang="ts">
import AutomationsSectionLayout from '~/components/admin/AutomationsSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type AdminTag = {
  id: number
  code: string
  name: string
  description: string | null
  is_active: boolean
  created_at: string | null
  updated_at: string | null
}

type TagCollectionResponse = {
  data: AdminTag[]
  meta?: {
    next_cursor?: string | null
    prev_cursor?: string | null
  }
  links?: {
    next?: string | null
    prev?: string | null
  }
}

type TagActionResponse = {
  message?: string
  meta?: {
    created?: boolean
    deleted?: boolean
  }
  data?: AdminTag
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const tags = ref<AdminTag[]>([])
const isLoading = ref(false)
const isSubmitting = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const search = ref('')
const isActive = ref<'all' | '1' | '0'>('all')

const newCode = ref('')
const newName = ref('')
const newDescription = ref('')
const newIsActive = ref(true)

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

const loadTags = async (cursor: string | null = null) => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const headers = authHeader.value.Authorization
      ? { Authorization: authHeader.value.Authorization }
      : undefined

    const response = await $fetch<TagCollectionResponse>('/api/admin/tags', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers,
      query: {
        per_page: perPage.value,
        cursor: cursor ?? undefined,
        search: search.value.trim() !== '' ? search.value.trim() : undefined,
        is_active: isActive.value !== 'all' ? Number(isActive.value) : undefined,
      },
    })

    tags.value = response.data ?? []
    nextCursor.value = response.meta?.next_cursor ?? extractCursorFromLink(response.links?.next)
    prevCursor.value = response.meta?.prev_cursor ?? extractCursorFromLink(response.links?.prev)
  } catch (error) {
    errorMessage.value = 'Failed to load tags.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const applyFilters = async () => {
  await loadTags(null)
}

const createTag = async () => {
  if (newCode.value.trim() === '' || newName.value.trim() === '') {
    errorMessage.value = 'Code and name are required.'
    return
  }

  isSubmitting.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const headers = authHeader.value.Authorization
      ? { Authorization: authHeader.value.Authorization }
      : undefined

    const response = await $fetch<TagActionResponse>('/api/admin/tags', {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers,
      body: {
        code: newCode.value.trim(),
        name: newName.value.trim(),
        description: newDescription.value.trim() !== '' ? newDescription.value.trim() : null,
        is_active: newIsActive.value,
      },
    })

    successMessage.value = response.message ?? 'Tag created.'
    newCode.value = ''
    newName.value = ''
    newDescription.value = ''
    newIsActive.value = true
    await loadTags(null)
  } catch (error) {
    errorMessage.value = 'Failed to create tag.'
    console.error(error)
  } finally {
    isSubmitting.value = false
  }
}

const deleteTag = async (tag: AdminTag) => {
  const shouldDelete = confirm(`Delete tag ${tag.code}?`)
  if (!shouldDelete) {
    return
  }

  isSubmitting.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const headers = authHeader.value.Authorization
      ? { Authorization: authHeader.value.Authorization }
      : undefined

    const response = await $fetch<TagActionResponse>(`/api/admin/tags/${tag.id}`, {
      method: 'DELETE',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers,
    })

    successMessage.value = response.message ?? 'Tag deleted.'
    await loadTags(null)
  } catch (error: unknown) {
    const message = typeof error === 'object' && error !== null && 'data' in error
      ? String((error as { data?: { message?: string } }).data?.message ?? 'Failed to delete tag.')
      : 'Failed to delete tag.'

    errorMessage.value = message
    console.error(error)
  } finally {
    isSubmitting.value = false
  }
}

const resetFilters = async () => {
  search.value = ''
  isActive.value = 'all'
  await loadTags(null)
}

const goToNextPage = async () => {
  if (!nextCursor.value) {
    return
  }

  await loadTags(nextCursor.value)
}

const goToPrevPage = async () => {
  if (!prevCursor.value) {
    return
  }

  await loadTags(prevCursor.value)
}

watch(perPage, async () => {
  await loadTags(null)
})

onMounted(async () => {
  await loadTags()
})
</script>

<template>
  <AutomationsSectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex flex-wrap items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Tags Registry</h2>

        <div class="flex flex-wrap items-center gap-2">
          <input
            v-model="search"
            type="search"
            placeholder="Search by code/name/description"
            class="w-72 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading || isSubmitting"
            @keyup.enter="applyFilters"
          >

          <select
            v-model="isActive"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading || isSubmitting"
          >
            <option value="all">status: all</option>
            <option value="1">active</option>
            <option value="0">inactive</option>
          </select>

          <button
            type="button"
            class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
            :disabled="isLoading || isSubmitting"
            @click="applyFilters"
          >
            Apply
          </button>

          <button
            type="button"
            class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
            :disabled="isLoading || isSubmitting"
            @click="resetFilters"
          >
            Reset
          </button>
        </div>
      </header>

      <div class="border-b border-zinc-800 p-6">
        <h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-400">Create Tag</h3>

        <div class="mt-3 flex flex-wrap items-center gap-2">
          <input
            v-model="newCode"
            type="text"
            placeholder="code (snake_case)"
            class="w-52 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isSubmitting"
          >

          <input
            v-model="newName"
            type="text"
            placeholder="name"
            class="w-52 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isSubmitting"
          >

          <input
            v-model="newDescription"
            type="text"
            placeholder="description"
            class="w-72 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isSubmitting"
          >

          <label class="inline-flex items-center gap-2 rounded-md border border-zinc-700 px-3 py-2 text-sm text-zinc-300">
            <input
              v-model="newIsActive"
              type="checkbox"
              :disabled="isSubmitting"
            >
            Active
          </label>

          <button
            type="button"
            class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-sm font-medium text-emerald-300 hover:bg-emerald-500/20 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="isSubmitting"
            @click="createTag"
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
        Loading tags...
      </div>

      <div v-else-if="errorMessage" class="p-6">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>
      </div>

      <div v-else-if="tags.length === 0" class="p-6 text-sm text-zinc-400">
        No tags found.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">Code</th>
              <th class="px-4 py-3 font-medium">Name</th>
              <th class="px-4 py-3 font-medium">Description</th>
              <th class="px-4 py-3 font-medium">Status</th>
              <th class="px-4 py-3 font-medium">Updated</th>
              <th class="px-4 py-3 font-medium">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="tag in tags" :key="tag.id" class="hover:bg-zinc-800/40 align-top">
              <td class="px-4 py-3 font-mono text-xs text-amber-300">{{ tag.code }}</td>
              <td class="px-4 py-3 font-medium">{{ tag.name }}</td>
              <td class="px-4 py-3 text-zinc-300">{{ tag.description ?? '-' }}</td>
              <td class="px-4 py-3">{{ tag.is_active ? 'active' : 'inactive' }}</td>
              <td class="px-4 py-3 text-zinc-300">{{ tag.updated_at ? new Date(tag.updated_at).toLocaleString() : '-' }}</td>
              <td class="px-4 py-3">
                <button
                  type="button"
                  class="rounded-md border border-rose-500/30 bg-rose-500/10 px-3 py-1.5 text-xs font-medium text-rose-300 hover:bg-rose-500/20 disabled:cursor-not-allowed disabled:opacity-50"
                  :disabled="isSubmitting"
                  @click="deleteTag(tag)"
                >
                  Delete
                </button>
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
  </AutomationsSectionLayout>
</template>
