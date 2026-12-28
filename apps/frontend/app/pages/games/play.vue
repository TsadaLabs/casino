<script setup lang="ts">
import { ofetch } from 'ofetch'
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import GamePlayer from '~/components/casino/GamePlayer.vue'
import { config } from '~/config'
import { useCountryBlocking } from '~/composables/useCountryBlocking'
import { usePlayerAuth } from '~/composables/usePlayerAuth'
import { gameOrigin, type GameLaunch, type GameSessionResponse } from '~/utils/gameExit'

const props = defineProps<{ launch: GameLaunch }>()
const router = useRouter()
const { authHeader, isAuthenticated } = usePlayerAuth()
const { blockFromError } = useCountryBlocking()
const request = new AbortController()
const session = ref<{ url: string, origin: string | null }>()
const error = ref('')

onBeforeUnmount(() => request.abort())

onMounted(async () => {
  const { gameId, currencyId, sessionType, entryPoint, rgs } = props.launch
  const guest = !isAuthenticated.value
  if (guest && sessionType === 'real') {
    router.back()
    return
  }

  try {
    const device = rgs ? (window.matchMedia('(pointer: coarse)').matches ? 'mobile' : 'desktop') : undefined
    const { data } = await ofetch<GameSessionResponse>(guest ? '/api/public/sessions' : '/api/player/sessions', {
      method: 'POST',
      baseURL: config.apiBaseUrl,
      signal: request.signal,
      retry: 0,
      headers: guest ? undefined : authHeader.value,
      body: {
        game_id: gameId, currency_id: currencyId, session_type: sessionType, device,
        entry_point: entryPoint,
      },
    })
    if (request.signal.aborted) return
    const url = data?.redirect_url
    const launchOrigin = url && gameOrigin(url)
    if (!launchOrigin) {
      error.value = 'Invalid game launch URL.'
      return
    }
    if (data.presentation === 'redirect') {
      // Replace the launch screen so Back still leads to the game details.
      window.location.replace(url)
      return
    }

    // One-time launch URLs can redirect to a separate trusted player origin.
    session.value = { url, origin: gameOrigin(data.player_origin ?? launchOrigin) }
  } catch (cause: any) {
    if (request.signal.aborted || blockFromError(cause)) return
    error.value = cause?.data?.message ?? 'Failed to create game session.'
  }
})
</script>

<template>
  <GamePlayer
    :name="launch.name" :mode="launch.sessionType === 'demo' ? 'Demo' : launch.rgs ? 'Test funds' : 'Wallet'"
    :currency="launch.currency" :initial-expanded="launch.fullscreen" :cover="launch.cover"
    :url="session?.url" :origin="session?.origin ?? null" :error="error"
    @close="router.back()" @lobby="router.replace('/')"
  />
</template>
