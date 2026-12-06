<script setup lang="ts">
type PlayerDetails = {
  id: number
  email: string
  role: string
  created_at: string | null
  updated_at: string | null
}

type PlayerTag = {
  id: number
  assigned_at: string | null
  source_type: string | null
  source_id: number | null
  rule_execution_id: number | null
  tag: {
    id: number
    code: string
    name: string
  } | null
}

type PlayerDetailsResponse = {
  data: PlayerDetails
}

type PlayerTagsResponse = {
  data: PlayerTag[]
}

const route = useRoute()
const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const player = ref<PlayerDetails | null>(null)
const playerTags = ref<PlayerTag[]>([])
const isLoading = ref(false)
const errorMessage = ref('')

const playerId = computed(() => String(route.params.player ?? ''))

const sortedPlayerTags = computed(() => {
  return [...playerTags.value].sort((left, right) => {
    const leftTime = left.assigned_at ? new Date(left.assigned_at).getTime() : 0
    const rightTime = right.assigned_at ? new Date(right.assigned_at).getTime() : 0

    return rightTime - leftTime
  })
})

const loadPlayer = async () => {
  if (!playerId.value) {
    errorMessage.value = 'Player id is missing.'
    return
  }

  isLoading.value = true
  errorMessage.value = ''

  try {
    const [playerResponse, tagsResponse] = await Promise.all([
      $fetch<PlayerDetailsResponse>(`/api/admin/players/${playerId.value}`, {
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        headers: {
          ...authHeader.value,
        },
      }),
      $fetch<PlayerTagsResponse>('/api/admin/user-tags', {
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        headers: {
          ...authHeader.value,
        },
        query: {
          user_id: Number(playerId.value),
          is_active: 1,
          per_page: 100,
        },
      }),
    ])

    player.value = playerResponse.data
    playerTags.value = tagsResponse.data ?? []
  } catch (error) {
    errorMessage.value = 'Failed to load player data.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

onMounted(async () => {
  await loadPlayer()
})
</script>

<template>
  <section class="rounded-xl border border-zinc-800 bg-zinc-900">
    <header class="flex items-center justify-between gap-4 border-b border-zinc-800 p-6">
      <h2 class="text-lg font-semibold text-white">General</h2>

      <button
        type="button"
        class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
        :disabled="isLoading"
        @click="loadPlayer"
      >
        Refresh
      </button>
    </header>

    <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
      Loading player data...
    </div>

    <div v-else-if="errorMessage" class="p-6">
      <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
        {{ errorMessage }}
      </p>
    </div>

    <div v-else-if="!player" class="p-6 text-sm text-zinc-400">
      Player not found.
    </div>

    <div v-else class="grid grid-cols-1 gap-4 p-6 md:grid-cols-2">
      <div class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
        <p class="text-xs uppercase tracking-wide text-zinc-500">ID</p>
        <p class="mt-1 text-base font-medium text-zinc-100">{{ player.id }}</p>
      </div>

      <div class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
        <p class="text-xs uppercase tracking-wide text-zinc-500">Role</p>
        <p class="mt-1 text-base font-medium text-zinc-100">{{ player.role }}</p>
      </div>

      <div class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4 md:col-span-2">
        <p class="text-xs uppercase tracking-wide text-zinc-500">Email</p>
        <p class="mt-1 text-base font-medium text-zinc-100">{{ player.email }}</p>
      </div>

      <div class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4 md:col-span-2">
        <p class="text-xs uppercase tracking-wide text-zinc-500">Tags</p>

        <div v-if="sortedPlayerTags.length === 0" class="mt-2 text-sm text-zinc-400">
          No active tags.
        </div>

        <div v-else class="mt-2 flex flex-wrap gap-2">
          <span
            v-for="row in sortedPlayerTags"
            :key="row.id"
            class="inline-flex items-center gap-2 rounded-full border border-amber-500/30 bg-amber-500/10 px-3 py-1 text-xs text-amber-200"
          >
            <span class="font-mono">{{ row.tag?.code ?? '-' }}</span>
            <span class="text-zinc-300">{{ row.tag?.name ?? '' }}</span>
          </span>
        </div>
      </div>

      <div class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
        <p class="text-xs uppercase tracking-wide text-zinc-500">Created At</p>
        <p class="mt-1 text-base font-medium text-zinc-100">
          {{ player.created_at ? new Date(player.created_at).toLocaleString() : '-' }}
        </p>
      </div>

      <div class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
        <p class="text-xs uppercase tracking-wide text-zinc-500">Updated At</p>
        <p class="mt-1 text-base font-medium text-zinc-100">
          {{ player.updated_at ? new Date(player.updated_at).toLocaleString() : '-' }}
        </p>
      </div>
    </div>
  </section>
</template>
