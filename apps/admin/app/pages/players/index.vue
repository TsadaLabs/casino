<script setup lang="ts">
definePageMeta({
  layout: 'dashboard',
})

type Player = {
  id: number
  country?: {
    id: number
    code: string
    name: string
  } | null
  email: string
  role: string
  tags?: Array<{
    id: number
    code: string
    name: string
  }>
  created_at: string | null
  updated_at: string | null
}

type PlayerCollectionResponse = {
  data: Player[]
}

type AdminTag = {
  id: number
  code: string
  name: string
}

type TagCollectionResponse = {
  data: AdminTag[]
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const players = ref<Player[]>([])
const availableTags = ref<AdminTag[]>([])
const isLoading = ref(false)
const errorMessage = ref('')
const selectedTagId = ref('')

const headers = computed(() => authHeader.value.Authorization
  ? { Authorization: authHeader.value.Authorization }
  : undefined)

const countryFlag = (countryCode: string | null | undefined): string => {
  if (!countryCode) {
    return ''
  }

  const normalized = countryCode.trim().toUpperCase()

  if (!/^[A-Z]{2}$/.test(normalized)) {
    return ''
  }

  const codePoints = normalized
    .split('')
    .map((character) => 0x1F1E6 + (character.charCodeAt(0) - 65))

  return String.fromCodePoint(...codePoints)
}

const loadPlayers = async () => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<PlayerCollectionResponse>('/api/admin/players', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      query: {
        per_page: 100,
        tag_id: selectedTagId.value !== '' ? Number(selectedTagId.value) : undefined,
      },
    })

    players.value = response.data ?? []
  } catch (error) {
    errorMessage.value = 'Failed to load players. Please make sure you are logged in as admin.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const loadTags = async () => {
  try {
    const response = await $fetch<TagCollectionResponse>('/api/admin/tags', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      query: {
        per_page: 100,
        is_active: 1,
      },
    })

    availableTags.value = response.data ?? []
  } catch (error) {
    console.error(error)
  }
}

const applyTagFilter = async () => {
  await loadPlayers()
}

const resetTagFilter = async () => {
  selectedTagId.value = ''
  await loadPlayers()
}

onMounted(async () => {
  await loadTags()
  await loadPlayers()
})
</script>

<template>
  <section class="space-y-6">
    <div>
      <h1 class="text-2xl font-bold tracking-tight text-white">Players</h1>
      <p class="mt-1 text-sm text-zinc-400">List of players from admin API</p>
    </div>

    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Players</h2>

        <div class="flex flex-wrap items-center gap-2">
          <select
            v-model="selectedTagId"
            class="min-w-56 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >
            <option value="">All tags</option>
            <option v-for="tag in availableTags" :key="tag.id" :value="String(tag.id)">
              {{ tag.code }} - {{ tag.name }}
            </option>
          </select>

          <button
            type="button"
            class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
            :disabled="isLoading"
            @click="applyTagFilter"
          >
            Apply
          </button>

          <button
            type="button"
            class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
            :disabled="isLoading"
            @click="resetTagFilter"
          >
            Reset
          </button>

          <button
            type="button"
            class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
            :disabled="isLoading"
            @click="loadPlayers"
          >
            Refresh
          </button>
        </div>
      </header>

      <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
        Loading players...
      </div>

      <div v-else-if="errorMessage" class="p-6">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>
      </div>

      <div v-else-if="players.length === 0" class="p-6 text-sm text-zinc-400">
        No players found.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">ID</th>
              <th class="px-4 py-3 font-medium">Country</th>
              <th class="px-4 py-3 font-medium">Email</th>
              <th class="px-4 py-3 font-medium">Tags</th>
              <th class="px-4 py-3 font-medium">Role</th>
              <th class="px-4 py-3 font-medium">Created At</th>
              <th class="px-4 py-3 font-medium">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="player in players" :key="player.id" class="hover:bg-zinc-800/40">
              <td class="px-4 py-3">{{ player.id }}</td>
              <td class="px-4 py-3">
                <div v-if="player.country" class="flex items-center gap-2">
                  <span class="text-base leading-none">{{ countryFlag(player.country.code) || '🏳' }}</span>
                  <span class="text-zinc-200">{{ player.country.code }}</span>
                </div>
                <span v-else class="text-zinc-500">-</span>
              </td>
              <td class="px-4 py-3 font-medium">
                <NuxtLink :to="`/players/${player.id}`" class="text-amber-400 hover:text-amber-300">
                  {{ player.email }}
                </NuxtLink>
              </td>
              <td class="px-4 py-3">
                <div v-if="(player.tags ?? []).length === 0" class="text-zinc-500">-</div>
                <div v-else class="flex flex-wrap gap-1">
                  <span
                    v-for="tag in player.tags"
                    :key="tag.id"
                    class="inline-flex rounded-full border border-amber-500/30 bg-amber-500/10 px-2 py-0.5 font-mono text-[11px] text-amber-200"
                  >
                    {{ tag.code }}
                  </span>
                </div>
              </td>
              <td class="px-4 py-3">{{ player.role }}</td>
              <td class="px-4 py-3">{{ player.created_at ? new Date(player.created_at).toLocaleString() : '-' }}</td>
              <td class="px-4 py-3">
                <NuxtLink
                  :to="`/players/${player.id}`"
                  class="inline-flex rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-200 hover:bg-zinc-800"
                >
                  View
                </NuxtLink>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </section>
</template>
