<script setup lang="ts">
import AutomationsSectionLayout from '~/components/admin/AutomationsSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type AdminRuleSnippet = {
  id: number
  code: string
  name: string
}

type AdminUserSnippet = {
  id: number
  email: string | null
}

type AdminEventSnippet = {
  id: number
  event_id: string | null
  event_type: string | null
  timestamp: string | null
}

type AdminRuleExecution = {
  id: number
  rule_id: number
  user_id: number | null
  event_id: number | null
  status: string
  matched_at: string | null
  context_json: Record<string, unknown> | null
  error_message: string | null
  dedupe_key: string | null
  rule: AdminRuleSnippet | null
  user: AdminUserSnippet | null
  event: AdminEventSnippet | null
}

type RuleExecutionCollectionResponse = {
  data: AdminRuleExecution[]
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

const executions = ref<AdminRuleExecution[]>([])
const isLoading = ref(false)
const errorMessage = ref('')

const search = ref('')
const status = ref('')
const ruleId = ref('')
const userId = ref('')
const eventId = ref('')
const from = ref('')
const to = ref('')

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

const loadExecutions = async (cursor: string | null = null) => {
  isLoading.value = true
  errorMessage.value = ''

  const searchTerm = search.value.trim()
  const statusTerm = status.value.trim()
  const ruleIdTerm = ruleId.value.trim()
  const userIdTerm = userId.value.trim()
  const eventIdTerm = eventId.value.trim()

  try {
    const headers = authHeader.value.Authorization
      ? { Authorization: authHeader.value.Authorization }
      : undefined

    const response = await $fetch<RuleExecutionCollectionResponse>('/api/admin/rule-executions', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers,
      query: {
        per_page: perPage.value,
        cursor: cursor ?? undefined,
        search: searchTerm !== '' ? searchTerm : undefined,
        status: statusTerm !== '' ? statusTerm : undefined,
        rule_id: ruleIdTerm !== '' ? Number(ruleIdTerm) : undefined,
        user_id: userIdTerm !== '' ? Number(userIdTerm) : undefined,
        event_id: eventIdTerm !== '' ? Number(eventIdTerm) : undefined,
        from: from.value !== '' ? `${from.value} 00:00:00` : undefined,
        to: to.value !== '' ? `${to.value} 23:59:59` : undefined,
      },
    })

    executions.value = response.data ?? []
    nextCursor.value = response.meta?.next_cursor ?? extractCursorFromLink(response.links?.next)
    prevCursor.value = response.meta?.prev_cursor ?? extractCursorFromLink(response.links?.prev)
  } catch (error) {
    errorMessage.value = 'Failed to load rule executions. Please make sure you are logged in as admin.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const applyFilters = async () => {
  await loadExecutions(null)
}

const resetFilters = async () => {
  search.value = ''
  status.value = ''
  ruleId.value = ''
  userId.value = ''
  eventId.value = ''
  from.value = ''
  to.value = ''
  await loadExecutions(null)
}

const goToNextPage = async () => {
  if (!nextCursor.value) {
    return
  }

  await loadExecutions(nextCursor.value)
}

const goToPrevPage = async () => {
  if (!prevCursor.value) {
    return
  }

  await loadExecutions(prevCursor.value)
}

const formatJson = (value: Record<string, unknown> | null): string => {
  if (!value) {
    return '{}'
  }

  return JSON.stringify(value, null, 2)
}

watch(perPage, async () => {
  await loadExecutions(null)
})

onMounted(async () => {
  await loadExecutions()
})
</script>

<template>
  <AutomationsSectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex flex-wrap items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Rule Executions</h2>

        <div class="flex flex-wrap items-center gap-2">
          <input
            v-model="search"
            type="search"
            placeholder="Search by dedupe key/error"
            class="w-72 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >

          <input
            v-model="status"
            type="text"
            placeholder="status"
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
            v-model="userId"
            type="number"
            min="1"
            placeholder="user_id"
            class="w-32 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >

          <input
            v-model="eventId"
            type="number"
            min="1"
            placeholder="event_id"
            class="w-32 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >

          <input
            v-model="from"
            type="date"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >

          <input
            v-model="to"
            type="date"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >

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
        Loading rule executions...
      </div>

      <div v-else-if="errorMessage" class="p-6">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>
      </div>

      <div v-else-if="executions.length === 0" class="p-6 text-sm text-zinc-400">
        No rule executions found.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">Status</th>
              <th class="px-4 py-3 font-medium">Matched At</th>
              <th class="px-4 py-3 font-medium">Rule</th>
              <th class="px-4 py-3 font-medium">User</th>
              <th class="px-4 py-3 font-medium">Event</th>
              <th class="px-4 py-3 font-medium">Dedupe Key</th>
              <th class="px-4 py-3 font-medium">Error</th>
              <th class="px-4 py-3 font-medium">Context</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="execution in executions" :key="execution.id" class="hover:bg-zinc-800/40 align-top">
              <td class="px-4 py-3 text-amber-300">{{ execution.status }}</td>
              <td class="whitespace-nowrap px-4 py-3 text-zinc-300">{{ execution.matched_at ?? '-' }}</td>
              <td class="px-4 py-3">
                <div class="font-medium">{{ execution.rule?.name ?? '-' }}</div>
                <div class="font-mono text-xs text-zinc-400">{{ execution.rule?.code ?? '-' }}</div>
              </td>
              <td class="px-4 py-3">
                <div>{{ execution.user?.id ?? execution.user_id ?? '-' }}</div>
                <div class="text-xs text-zinc-400">{{ execution.user?.email ?? '-' }}</div>
              </td>
              <td class="px-4 py-3">
                <div class="text-zinc-200">{{ execution.event?.event_type ?? '-' }}</div>
                <div class="font-mono text-xs text-zinc-400">{{ execution.event?.event_id ?? '-' }}</div>
              </td>
              <td class="px-4 py-3 font-mono text-xs text-zinc-300">{{ execution.dedupe_key ?? '-' }}</td>
              <td class="px-4 py-3 text-rose-300">{{ execution.error_message ?? '-' }}</td>
              <td class="px-4 py-3">
                <details class="max-w-[520px]">
                  <summary class="cursor-pointer text-zinc-300 hover:text-white">View JSON</summary>
                  <pre class="mt-2 overflow-auto rounded border border-zinc-700 bg-zinc-950 p-3 text-xs leading-5 text-zinc-200">{{ formatJson(execution.context_json) }}</pre>
                </details>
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
