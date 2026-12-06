<script setup lang="ts">
import AutomationsSectionLayout from '~/components/admin/AutomationsSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type AdminEvent = {
  id: number
  event_id: string
  event_type: string
  user_id: number | null
  timestamp: string | null
  event_details: Record<string, unknown> | null
  incident_id: string | null
  error_code: string | null
  provider_name: string | null
  source: string | null
}

type EventCollectionResponse = {
  data: AdminEvent[]
  meta?: {
    next_cursor?: string | null
    prev_cursor?: string | null
  }
  links?: {
    next?: string | null
    prev?: string | null
  }
}

type EventTypeCollectionResponse = {
  data: Array<{
    event_type: string
  }>
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const events = ref<AdminEvent[]>([])
const knownEventTypes = ref<string[]>([])
const isLoading = ref(false)
const errorMessage = ref('')

const search = ref('')
const eventType = ref('')
const userId = ref('')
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

const loadEvents = async (cursor: string | null = null) => {
  isLoading.value = true
  errorMessage.value = ''

  const searchTerm = search.value.trim()
  const eventTypeTerm = eventType.value.trim()
  const userIdTerm = userId.value.trim()

  try {
    const headers = authHeader.value.Authorization
      ? { Authorization: authHeader.value.Authorization }
      : undefined

    const response = await $fetch<EventCollectionResponse>('/api/admin/events', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers,
      query: {
        per_page: perPage.value,
        cursor: cursor ?? undefined,
        search: searchTerm !== '' ? searchTerm : undefined,
        event_type: eventTypeTerm !== '' ? eventTypeTerm : undefined,
        user_id: userIdTerm !== '' ? Number(userIdTerm) : undefined,
        from: from.value !== '' ? `${from.value} 00:00:00` : undefined,
        to: to.value !== '' ? `${to.value} 23:59:59` : undefined,
      },
    })

    events.value = response.data ?? []
    nextCursor.value = response.meta?.next_cursor ?? extractCursorFromLink(response.links?.next)
    prevCursor.value = response.meta?.prev_cursor ?? extractCursorFromLink(response.links?.prev)
  } catch (error) {
    errorMessage.value = 'Failed to load events. Please make sure you are logged in as admin.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const loadKnownEventTypes = async () => {
  try {
    const headers = authHeader.value.Authorization
      ? { Authorization: authHeader.value.Authorization }
      : undefined

    const response = await $fetch<EventTypeCollectionResponse>('/api/admin/events/types', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers,
    })

    knownEventTypes.value = (response.data ?? []).map(item => item.event_type)
  } catch (error) {
    console.error(error)
  }
}

const applyFilters = async () => {
  await loadEvents(null)
}

const resetFilters = async () => {
  search.value = ''
  eventType.value = ''
  userId.value = ''
  from.value = ''
  to.value = ''
  await loadEvents(null)
}

const goToNextPage = async () => {
  if (!nextCursor.value) {
    return
  }

  await loadEvents(nextCursor.value)
}

const goToPrevPage = async () => {
  if (!prevCursor.value) {
    return
  }

  await loadEvents(prevCursor.value)
}

const stringifyDetails = (details: Record<string, unknown> | null): string => {
  if (!details) {
    return '{}'
  }

  return JSON.stringify(details, null, 2)
}

watch(perPage, async () => {
  await loadEvents(null)
})

onMounted(async () => {
  await loadKnownEventTypes()
  await loadEvents()
})
</script>

<template>
  <AutomationsSectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex flex-wrap items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Events</h2>

        <div class="flex flex-wrap items-center gap-2">
          <input
            v-model="search"
            type="search"
            placeholder="Search by event ID/type/incident/source"
            class="w-72 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >

          <input
            v-model="eventType"
            type="text"
            placeholder="event_type"
            list="known-event-types"
            class="w-56 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >
          <datalist id="known-event-types">
            <option v-for="type in knownEventTypes" :key="type" :value="type" />
          </datalist>

          <input
            v-model="userId"
            type="number"
            min="1"
            placeholder="user_id"
            class="w-36 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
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
        Loading events...
      </div>

      <div v-else-if="errorMessage" class="p-6">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>
      </div>

      <div v-else-if="events.length === 0" class="p-6 text-sm text-zinc-400">
        No events found.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">Timestamp</th>
              <th class="px-4 py-3 font-medium">Event Type</th>
              <th class="px-4 py-3 font-medium">Event ID</th>
              <th class="px-4 py-3 font-medium">User ID</th>
              <th class="px-4 py-3 font-medium">Source</th>
              <th class="px-4 py-3 font-medium">Error Code</th>
              <th class="px-4 py-3 font-medium">Incident</th>
              <th class="px-4 py-3 font-medium">Details</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="event in events" :key="event.event_id" class="hover:bg-zinc-800/40 align-top">
              <td class="whitespace-nowrap px-4 py-3 text-zinc-300">{{ event.timestamp ?? '-' }}</td>
              <td class="px-4 py-3 font-medium text-amber-300">{{ event.event_type }}</td>
              <td class="px-4 py-3 font-mono text-xs text-zinc-300">{{ event.event_id }}</td>
              <td class="px-4 py-3">{{ event.user_id ?? '-' }}</td>
              <td class="px-4 py-3">{{ event.source ?? '-' }}</td>
              <td class="px-4 py-3">{{ event.error_code ?? '-' }}</td>
              <td class="px-4 py-3 font-mono text-xs">{{ event.incident_id ?? '-' }}</td>
              <td class="px-4 py-3">
                <details class="max-w-[520px]">
                  <summary class="cursor-pointer text-zinc-300 hover:text-white">View JSON</summary>
                  <pre class="mt-2 overflow-auto rounded border border-zinc-700 bg-zinc-950 p-3 text-xs leading-5 text-zinc-200">{{ stringifyDetails(event.event_details) }}</pre>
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
