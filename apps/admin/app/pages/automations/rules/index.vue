<script setup lang="ts">
import AutomationsSectionLayout from '~/components/admin/AutomationsSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type AdminRule = {
  id: number
  name: string
  code: string
  entity_type: string
  trigger_type: string
  event_type: string | null
  conditions_json: Record<string, unknown> | null
  is_active: boolean
  priority: number
  cooldown_seconds: number
  outcome_type: string | null
  outcome_payload_json: Record<string, unknown> | null
}

type RuleCollectionResponse = {
  data: AdminRule[]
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

const rules = ref<AdminRule[]>([])
const isLoading = ref(false)
const deletingRuleId = ref<number | null>(null)
const errorMessage = ref('')

const search = ref('')
const eventType = ref('')
const triggerType = ref('')
const outcomeType = ref('')
const entityType = ref('')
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

const loadRules = async (cursor: string | null = null) => {
  isLoading.value = true
  errorMessage.value = ''

  const searchTerm = search.value.trim()
  const eventTypeTerm = eventType.value.trim()
  const triggerTypeTerm = triggerType.value.trim()
  const outcomeTypeTerm = outcomeType.value.trim()
  const entityTypeTerm = entityType.value.trim()

  try {
    const headers = authHeader.value.Authorization
      ? { Authorization: authHeader.value.Authorization }
      : undefined

    const response = await $fetch<RuleCollectionResponse>('/api/admin/rules', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers,
      query: {
        per_page: perPage.value,
        cursor: cursor ?? undefined,
        search: searchTerm !== '' ? searchTerm : undefined,
        event_type: eventTypeTerm !== '' ? eventTypeTerm : undefined,
        trigger_type: triggerTypeTerm !== '' ? triggerTypeTerm : undefined,
        outcome_type: outcomeTypeTerm !== '' ? outcomeTypeTerm : undefined,
        entity_type: entityTypeTerm !== '' ? entityTypeTerm : undefined,
        is_active: isActive.value !== 'all' ? Number(isActive.value) : undefined,
      },
    })

    rules.value = response.data ?? []
    nextCursor.value = response.meta?.next_cursor ?? extractCursorFromLink(response.links?.next)
    prevCursor.value = response.meta?.prev_cursor ?? extractCursorFromLink(response.links?.prev)
  } catch (error) {
    errorMessage.value = 'Failed to load rules. Please make sure you are logged in as admin.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const applyFilters = async () => {
  await loadRules(null)
}

const resetFilters = async () => {
  search.value = ''
  eventType.value = ''
  triggerType.value = ''
  outcomeType.value = ''
  entityType.value = ''
  isActive.value = 'all'
  await loadRules(null)
}

const goToNextPage = async () => {
  if (!nextCursor.value) {
    return
  }

  await loadRules(nextCursor.value)
}

const goToPrevPage = async () => {
  if (!prevCursor.value) {
    return
  }

  await loadRules(prevCursor.value)
}

const formatJson = (value: Record<string, unknown> | null): string => {
  if (!value) {
    return '{}'
  }

  return JSON.stringify(value, null, 2)
}

const deleteRule = async (rule: AdminRule) => {
  const isConfirmed = window.confirm(`Delete rule ${rule.name} (${rule.code})?`)
  if (!isConfirmed) {
    return
  }

  deletingRuleId.value = rule.id
  errorMessage.value = ''

  try {
    const headers = authHeader.value.Authorization
      ? { Authorization: authHeader.value.Authorization }
      : undefined

    await $fetch(`/api/admin/rules/${rule.id}`, {
      method: 'DELETE',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers,
    })

    await loadRules(null)
  } catch (error) {
    errorMessage.value = 'Failed to delete rule.'
    console.error(error)
  } finally {
    deletingRuleId.value = null
  }
}

watch(perPage, async () => {
  await loadRules(null)
})

onMounted(async () => {
  await loadRules()
})
</script>

<template>
  <AutomationsSectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex flex-wrap items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Rules</h2>

        <div class="flex flex-wrap items-center gap-2">
          <NuxtLink
            to="/automations/rules/new"
            class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-sm font-medium text-emerald-300 hover:bg-emerald-500/20"
          >
            Create Rule
          </NuxtLink>

          <input
            v-model="search"
            type="search"
            placeholder="Search by name/code/event_type"
            class="w-72 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >

          <input
            v-model="eventType"
            type="text"
            placeholder="event_type"
            class="w-48 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >

          <input
            v-model="triggerType"
            type="text"
            placeholder="trigger_type"
            class="w-40 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >

          <input
            v-model="outcomeType"
            type="text"
            placeholder="outcome_type"
            class="w-40 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >

          <input
            v-model="entityType"
            type="text"
            placeholder="entity_type"
            class="w-40 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >

          <select
            v-model="isActive"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >
            <option value="all">active: all</option>
            <option value="1">active: true</option>
            <option value="0">active: false</option>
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
        Loading rules...
      </div>

      <div v-else-if="errorMessage" class="p-6">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>
      </div>

      <div v-else-if="rules.length === 0" class="p-6 text-sm text-zinc-400">
        No rules found.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">Name</th>
              <th class="px-4 py-3 font-medium">Code</th>
              <th class="px-4 py-3 font-medium">Event Type</th>
              <th class="px-4 py-3 font-medium">Trigger</th>
              <th class="px-4 py-3 font-medium">Outcome</th>
              <th class="px-4 py-3 font-medium">Entity</th>
              <th class="px-4 py-3 font-medium">Active</th>
              <th class="px-4 py-3 font-medium">Priority</th>
              <th class="px-4 py-3 font-medium">Cooldown</th>
              <th class="px-4 py-3 font-medium">Conditions</th>
              <th class="px-4 py-3 font-medium">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="rule in rules" :key="rule.id" class="hover:bg-zinc-800/40 align-top">
              <td class="whitespace-nowrap px-4 py-3">{{ rule.name }}</td>
              <td class="px-4 py-3 font-mono text-xs text-zinc-300">{{ rule.code }}</td>
              <td class="px-4 py-3 text-amber-300">{{ rule.event_type ?? '-' }}</td>
              <td class="px-4 py-3">{{ rule.trigger_type }}</td>
              <td class="px-4 py-3">{{ rule.outcome_type ?? '-' }}</td>
              <td class="px-4 py-3">{{ rule.entity_type }}</td>
              <td class="px-4 py-3">{{ rule.is_active ? 'yes' : 'no' }}</td>
              <td class="px-4 py-3">{{ rule.priority }}</td>
              <td class="px-4 py-3">{{ rule.cooldown_seconds }}</td>
              <td class="px-4 py-3">
                <details class="max-w-[520px]">
                  <summary class="cursor-pointer text-zinc-300 hover:text-white">View JSON</summary>
                  <pre class="mt-2 overflow-auto rounded border border-zinc-700 bg-zinc-950 p-3 text-xs leading-5 text-zinc-200">{{ formatJson(rule.conditions_json) }}</pre>
                </details>
              </td>
              <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                  <NuxtLink
                    :to="`/automations/rules/${rule.id}`"
                    class="inline-flex rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-200 hover:bg-zinc-800"
                  >
                    Edit
                  </NuxtLink>

                  <button
                    type="button"
                    class="inline-flex rounded-md border border-rose-500/30 bg-rose-500/10 px-3 py-1.5 text-xs font-medium text-rose-300 hover:bg-rose-500/20 disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="isLoading || deletingRuleId === rule.id"
                    @click="deleteRule(rule)"
                  >
                    {{ deletingRuleId === rule.id ? 'Deleting...' : 'Delete' }}
                  </button>
                </div>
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
