<script setup lang="ts">
import GamesSectionLayout from '~/components/admin/GamesSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type Publisher = {
  id: number
  name: string
}

type Game = {
  id: number
  name: string
  publisher?: Publisher
}

type GameResponse = {
  data: Game
}

const route = useRoute()
const gameId = computed(() => String(route.params.id ?? ''))

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const requestHeaders = computed(() => (authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined))

const game = ref<Game | null>(null)

const loadGameMeta = async () => {
  if (!gameId.value || !requestHeaders.value) {
    return
  }

  try {
    const response = await $fetch<GameResponse>(`/api/admin/games/${gameId.value}`, {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
    })

    game.value = (response as GameResponse).data ?? (response as unknown as Game)
  } catch (error) {
    console.error(error)
  }
}

const gameMenu = computed(() => [
  { label: 'General', to: `/games/${gameId.value}` },
  { label: 'Currencies', to: `/games/${gameId.value}/currencies` },
])

const isMenuActive = (to: string) => {
  if (to === `/games/${gameId.value}`) {
    return route.path === to
  }

  return route.path.startsWith(to)
}

watch(
  () => [gameId.value, authHeader.value.Authorization],
  async () => {
    await loadGameMeta()
  },
  { immediate: true },
)
</script>

<template>
  <GamesSectionLayout>
    <section class="space-y-6">
      <header class="flex items-center justify-between gap-4 rounded-xl border border-zinc-800 bg-zinc-900 p-6">
        <div>
          <h2 class="text-lg font-semibold text-white">{{ game?.name ?? `Game #${gameId}` }}</h2>
          <p class="mt-1 text-xs text-zinc-400">{{ game?.publisher?.name ?? 'Publisher: -' }}</p>
        </div>

        <NuxtLink
          to="/games"
          class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
        >
          Back to games
        </NuxtLink>
      </header>

      <nav class="flex flex-wrap gap-2 rounded-xl border border-zinc-800 bg-zinc-900 p-3">
        <NuxtLink
          v-for="item in gameMenu"
          :key="item.to"
          :to="item.to"
          :class="[
            'rounded-md px-3 py-2 text-sm font-medium transition-colors',
            isMenuActive(item.to)
              ? 'bg-amber-500 text-white'
              : 'text-zinc-300 hover:bg-zinc-800 hover:text-white',
          ]"
        >
          {{ item.label }}
        </NuxtLink>
      </nav>

      <NuxtPage />
    </section>
  </GamesSectionLayout>
</template>
