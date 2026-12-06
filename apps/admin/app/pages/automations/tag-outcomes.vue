<script setup lang="ts">
import AutomationsSectionLayout from '~/components/admin/AutomationsSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type RuleTagOutcome = {
  id: number
  rule_id: number
  tag_id: number
  operation: string
  is_active: boolean
  rule: {
    id: number
    code: string
    name: string
  } | null
  tag: {
    id: number
    code: string
    name: string
    is_active: boolean
  } | null
  created_at: string | null
  updated_at: string | null
}

type RuleTagOutcomeCollectionResponse = {
  data: RuleTagOutcome[]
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

const outcomes = ref<RuleTagOutcome[]>([])
const isLoading = ref(false)
const errorMessage = ref('')

const search = ref('')
const operation = ref('')
const ruleId = ref('')
const tagId = ref('')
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

const loadOutcomes = async (cursor: string | null = null) => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const headers = authHeader.value.Authorization
      ? { Authorization: authHeader.value.Authorization }
      : undefined

    const response = await $fetch<RuleTagOutcomeCollectionResponse>('/api/admin/rule-tag-outcomes', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers,
      query: {
        per_page: perPage.value,
        cursor: cursor ?? undefined,
        search: search.value.trim() !== '' ? search.value.trim() : undefined,
        operation: operation.value.trim() !== '' ? operation.value.trim() : undefined,
        rule_id: ruleId.value.trim() !== '' ? Number(ruleId.value.trim()) : undefined,
        tag_id: tagId.value.trim() !== '' ? Number(tagId.value.trim()) : undefined,
        is_active: isActive.value !== 'all' ? Number(isActive.value) : undefined,
      },
    })

    outcomes.value = response.data ?? []
    nextCursor.value = response.meta?.next_cursor ?? extractCursorFromLink(response.links?.next)
    prevCursor.value = response.meta?.prev_cursor ?? extractCursorFromLink(response.links?.prev)
  } catch (error) {
    errorMessage.value = 'Failed to load rule tag outcomes.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const applyFilters = async () => {
  await loadOutcomes(null)
}

const resetFilters = async () => {
  search.value = ''
  operation.value = ''
  ruleId.value = ''
  tagId.value = ''
  isActive.value = 'all'
  await loadOutcomes(null)
}

const goToNextPage = async () => {
  if (!nextCursor.value) {
    return
  }

  await loadOutcomes(nextCursor.value)
}

const goToPrevPage = async () => {
  if (!prevCursor.value) {
    return
  }

  await loadOutcomes(prevCursor.value)
}

watch(perPage, async () => {
  await loadOutcomes(null)
})

onMounted(async () => {
  await loadOutcomes()
})
</script>

<template>
  <AutomationsSectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex flex-wrap items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Rule Tag Outcomes</h2>

        <div class="flex flex-wrap items-center gap-2">
          <input
            v-model="search"
            type="search"
            placeholder="Search by rule/tag"
            class="w-64 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >

          <input
            v-model="operation"
            type="text"
            placeholder="operation"
            class="w-36 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >

          <input
            v-model="ruleId"
            type="number"
            min="1"
            placeholder="rule_id"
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

          <select
            v-model="isActive"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >
            <option value="all">status: all</option>
            <option value="1">active</option>
            <option value="0">inactive</option>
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
        Loading outcomes...
      </div>

      <div v-else-if="errorMessage" class="p-6">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>
      </div>

      <div v-else-if="outcomes.length === 0" class="p-6 text-sm text-zinc-400">
        No outcomes found.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">Rule</th>
              <th class="px-4 py-3 font-medium">Tag</th>
              <th class="px-4 py-3 font-medium">Operation</th>
              <th class="px-4 py-3 font-medium">Outcome Status</th>
              <th class="px-4 py-3 font-medium">Tag Status</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="outcome in outcomes" :key="outcome.id" class="hover:bg-zinc-800/40 align-top">
              <td class="px-4 py-3">
                <div class="font-medium">{{ outcome.rule?.name ?? '-' }}</div>
                <div class="font-mono text-xs text-zinc-400">{{ outcome.rule?.code ?? '-' }}</div>
              </td>
              <td class="px-4 py-3">
                <div class="font-medium">{{ outcome.tag?.name ?? '-' }}</div>
                <div class="font-mono text-xs text-amber-300">{{ outcome.tag?.code ?? '-' }}</div>
              </td>
              <td class="px-4 py-3">{{ outcome.operation }}</td>
              <td class="px-4 py-3">{{ outcome.is_active ? 'active' : 'inactive' }}</td>
              <td class="px-4 py-3">{{ outcome.tag?.is_active ? 'active' : 'inactive' }}</td>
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
