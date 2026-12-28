<script setup lang="ts">
import { IconChevronDown, IconLock, IconMaximize, IconRefresh } from '@tabler/icons-vue'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import GameFrame from './GameFrame.vue'
import { useGameSession } from '~/composables/useGameSession'
import { usePlayerAuth } from '~/composables/usePlayerAuth'
import { usePlayerWallets } from '~/composables/usePlayerWallets'
import { rememberFavoriteGame } from '~/utils/favoriteReturn'
import type { GameLaunch } from '~/utils/gameExit'

type Mode = GameLaunch['sessionType']
const props = defineProps<{
  game: { id: number, slug: string, name: string, rgs?: object | null }
  cover: string | null
  currencies: Array<{ id: number, code: string, name: string }>
  preferredCurrency: number | null
  demoAvailable: boolean
  walletAvailable: boolean
  walletCurrencyId?: number
  entryPoint: string
  autoStart: boolean
}>()

const router = useRouter()
const { isAuthenticated, token } = usePlayerAuth()
const { fetchWallets } = usePlayerWallets()
const { session, pending, error, start, clear } = useGameSession()
const stage = ref<HTMLElement>()
const supportsFullscreen = document.fullscreenEnabled
const fullscreenError = ref(false)
const mode = ref<Mode>()
const modeLabel = computed(() => mode.value === 'demo' ? 'Demo' : 'Real Play')
// Pin the currency once the player opens. A wallet refresh must not restart a game.
const currencyId = ref(props.preferredCurrency ?? props.currencies[0]?.id)
const currency = computed(() => props.currencies.find(item => item.id === currencyId.value))
const needsWallet = computed(() => !!props.game.rgs && isAuthenticated.value && props.walletAvailable && !props.walletCurrencyId)
let waitingForWallet = false

function refreshWallet() {
  if (mode.value === 'real' && isAuthenticated.value) void fetchWallets().catch(() => undefined)
}

function launch(next: Mode) {
  if (pending.value || !currency.value) return
  if (next === 'demo' ? !props.demoAvailable : !props.walletAvailable) return
  if (next === 'real' && !isAuthenticated.value) {
    rememberFavoriteGame(props.game.slug)
    void router.push('/login')
    return
  }
  if (next === 'real' && props.game.rgs && !props.walletCurrencyId) return
  waitingForWallet = false
  refreshWallet()
  mode.value = next
  fullscreenError.value = false
  void start({
    gameId: props.game.id, currencyId: currency.value.id, sessionType: next,
    walletCurrencyId: props.walletCurrencyId,
    rgs: !!props.game.rgs, entryPoint: props.entryPoint,
  })
}

function changeCurrency(event: Event) {
  if (pending.value || (mode.value === 'real' && session.value)) return
  waitingForWallet = false
  currencyId.value = Number((event.target as HTMLSelectElement).value)
  if (mode.value === 'demo') launch('demo')
  else {
    clear()
    mode.value = undefined
  }
}

function continueToProvider() {
  if (session.value?.redirect) window.location.assign(session.value.url)
}

async function expand() {
  if (!stage.value) return
  fullscreenError.value = false
  try {
    await stage.value.requestFullscreen()
  } catch {
    fullscreenError.value = true
  }
}

onMounted(() => {
  if (!props.autoStart) return
  if (needsWallet.value) waitingForWallet = true
  else if (isAuthenticated.value && props.walletAvailable) launch('real')
  else if (props.demoAvailable) launch('demo')
})
// The header can finish loading after the game. Only resume the initial launch.
watch(() => props.walletCurrencyId, id => {
  if (!waitingForWallet || !id) return
  currencyId.value = props.preferredCurrency ?? props.currencies[0]?.id
  launch('real')
})
watch(token, () => {
  waitingForWallet = false
  clear()
  mode.value = undefined
})
onBeforeUnmount(refreshWallet)
</script>

<template>
  <div class="overflow-hidden rounded-2xl bg-slate-900">
    <div ref="stage" class="stage relative grid w-full place-items-center overflow-hidden bg-slate-950" :aria-busy="pending">
      <GameFrame
        v-if="session && !session.redirect"
        :url="session.url" :origin="session.origin"
        :title="game.name + ' · ' + modeLabel + ' · ' + currency?.code"
        class="absolute inset-0" @lobby="router.replace('/')"
      />
      <template v-else>
        <img v-if="cover" :src="cover" alt="" class="absolute inset-0 size-full object-cover opacity-35">
        <div class="relative flex max-w-lg flex-col items-center gap-4 px-6 text-center">
          <p v-if="pending" role="status" class="flex items-center gap-3 font-semibold">
            <span class="size-5 rounded-full border-2 border-emerald-400 border-t-transparent motion-safe:animate-spin" aria-hidden="true"></span>
            Starting {{ modeLabel }}…
          </p>
          <template v-else-if="error && mode">
            <p role="alert" class="font-medium">{{ error }}</p>
            <button type="button" class="retry" @click="launch(mode)">
              <IconRefresh :size="18" aria-hidden="true" />
              Retry {{ modeLabel }}
            </button>
          </template>
          <button v-else-if="session?.redirect" type="button" class="retry" @click="continueToProvider">
            Continue to {{ modeLabel }}
          </button>
          <p v-else-if="!currency || (!demoAvailable && !walletAvailable)" role="status">This game is temporarily unavailable.</p>
          <p v-else-if="needsWallet" role="status">Real Play requires an available wallet.</p>
          <p v-else-if="game.rgs && walletAvailable && isAuthenticated" role="status">Choose a play mode below.</p>
          <p v-else-if="!demoAvailable" role="status">Demo is unavailable for this game.</p>
          <button v-else type="button" class="retry" @click="launch('demo')">Start Demo</button>
        </div>
      </template>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5 sm:px-4">
      <div class="flex flex-wrap items-center gap-3">
        <template v-if="supportsFullscreen">
          <button type="button" aria-label="Fullscreen" title="Fullscreen" :disabled="!session || session.redirect"
            class="grid size-10 place-items-center rounded-lg text-slate-300 hover:bg-slate-800 hover:text-white disabled:opacity-40"
            @click="expand">
            <IconMaximize :size="21" aria-hidden="true" />
          </button>
          <span class="h-5 w-px bg-slate-700" aria-hidden="true"></span>
        </template>
        <span v-if="game.rgs && currency" class="text-sm text-slate-400">Game currency</span>
        <label v-if="currencies.length > 1" class="relative flex items-center">
          <select aria-label="Game currency" :value="currencyId" :disabled="pending || (mode === 'real' && !!session)"
            class="h-10 cursor-pointer appearance-none rounded-lg bg-slate-900 pl-2 pr-8 text-sm font-semibold hover:bg-slate-800 disabled:cursor-default"
            @change="changeCurrency">
            <option v-for="item in currencies" :key="item.id" :value="item.id">{{ item.code }}</option>
          </select>
          <IconChevronDown class="pointer-events-none absolute right-2 text-slate-400" :size="16" aria-hidden="true" />
        </label>
        <span v-else-if="currency" class="text-sm font-semibold">{{ currency.code }}</span>
        <span v-if="session?.walletCode && session.walletCurrencyId !== walletCurrencyId" role="status" class="text-xs text-amber-300">
          This session still uses {{ session.walletCode }}. End it to switch wallets.
        </span>
        <span v-if="session?.rate" class="text-xs text-slate-300">{{ session.rate }}</span>
        <span v-if="fullscreenError" role="alert" class="text-xs text-slate-300">Fullscreen unavailable</span>
      </div>
      <button v-if="game.rgs && session && mode === 'real'" class="text-sm text-emerald-300"
        type="button" @click="refreshWallet(); clear(); mode = undefined">End session</button>
      <div role="group" aria-label="Play mode" class="flex gap-1 rounded-xl bg-slate-950 p-1">
        <button type="button" class="mode" :aria-pressed="mode === 'demo'"
          :disabled="!demoAvailable || !currency || pending || mode === 'demo'" @click="launch('demo')">Demo</button>
        <button type="button" class="mode" :aria-pressed="mode === 'real'"
          :disabled="!walletAvailable || !currency || pending || (!!game.rgs && isAuthenticated && !walletCurrencyId) || (mode === 'real' && !error)"
          :title="!walletAvailable ? 'Unavailable' : !isAuthenticated ? 'Log in to play' : 'Uses your wallet'"
          @click="launch('real')">
          <IconLock v-if="!isAuthenticated && walletAvailable" :size="15" aria-hidden="true" />
          Real Play
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.stage {
  aspect-ratio: 16 / 9;
  max-height: calc(100dvh - 172px);
}
.stage:fullscreen {
  max-height: none;
  aspect-ratio: auto;
}
.mode {
  @apply inline-flex min-h-10 items-center justify-center gap-1.5 rounded-lg px-5 text-sm font-semibold text-slate-300 transition-colors enabled:hover:bg-slate-800 enabled:hover:text-white;
}
.mode[aria-pressed="true"], .retry {
  @apply bg-emerald-400 text-slate-950;
}
.mode:disabled[aria-pressed="false"] { @apply opacity-50; }
.retry { @apply inline-flex min-h-11 items-center gap-2 rounded-xl px-5 font-semibold hover:bg-emerald-300; }
</style>
