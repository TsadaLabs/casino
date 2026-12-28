<script setup lang="ts">
import { onMounted } from 'vue'
import { useRouter } from 'vue-router'
import GamePlayer from '~/components/casino/GamePlayer.vue'
import { useGameSession } from '~/composables/useGameSession'
import type { GameLaunch } from '~/utils/gameExit'

const props = defineProps<{ launch: GameLaunch }>()
const router = useRouter()
const { session, error, start } = useGameSession()

onMounted(async () => {
  await start(props.launch)
  // Replace the launch screen so Back still leads to the game details.
  if (session.value?.redirect) window.location.replace(session.value.url)
})
</script>

<template>
  <GamePlayer :rate="session?.rate"
    :name="launch.name" :mode="launch.sessionType === 'demo' ? 'Demo' : launch.rgs ? 'Test funds' : 'Real Play'"
    :currency="launch.currency" :initial-expanded="launch.fullscreen" :cover="launch.cover"
    :url="session?.redirect ? undefined : session?.url" :origin="session?.origin ?? null" :error="error"
    @close="router.back()" @lobby="router.replace('/')"
  />
</template>
