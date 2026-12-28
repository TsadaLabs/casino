<script setup lang="ts">
import { IconPlayerPlayFilled } from '@tabler/icons-vue'
import { trackFavorite } from '~/composables/useGameFavorites'
import SaveGame from '~/components/game/SaveGame.vue'
import { usePlayerAuth } from '~/composables/usePlayerAuth'
import { usePublicData } from '~/composables/usePublicData'
import { useSeoMeta } from '~/composables/useSeoMeta'
import { gameImageSrcset, resolveGameImageUrl } from '~/utils/gameImage'
import { ref, computed, defineAsyncComponent, nextTick, onBeforeUnmount, watch } from 'vue'
import { onBeforeRouteUpdate, useRoute, useRouter } from 'vue-router'
import { isTsadaDemo } from '../../../shared/tsadaDemo'
import { preferredGameCurrency } from '~/utils/gameCurrency'
import GameWallet from '~/components/game/GameWallet.vue'
import { usePlayerWallets } from '~/composables/usePlayerWallets'
import type { GameLaunch } from '~/utils/gameExit'
import type { GameImage } from '~/utils/gameImage'

type GameItem = {
  rgs?: {
    has_demo: boolean
    test_wallet: boolean
    rtp?: string | null
    volatility?: string | null
    has_bonus_buy?: boolean | null
    has_freespins?: boolean | null
    has_jackpot?: boolean | null
    max_win_multiplier?: string | null
  } | null
  id: number
  publisher_id: number
  name: string
  slug: string
  image_url: string | null
  images?: GameImage[]
  categories?: Array<{
    id: number
    name: string
    slug: string
    image_url: string | null
    sort_order: number
  }>
  currencies?: Array<{
    id: number
    code: string
    name: string
    symbol: string | null
  }>
  publisher?: {
    id: number
    name: string
    slug: string
    image_url: string | null
  } | null
}

type GameShowResponse = {
  data: GameItem
}

const DesktopPlayer = defineAsyncComponent(() => import('~/components/game/DesktopPlayer.vue'))
// Pick the launch flow once per visit. Rotation and resizing must never start a second session.
const desktop = window.matchMedia('(min-width: 768px) and (min-height: 481px) and (pointer: fine)').matches
const route = useRoute()
const autoStart = route.redirectedFrom?.name !== 'game-play'
const router = useRouter()
const { fetchWallets, selectedWallet } = usePlayerWallets()
const { isAuthenticated, token } = usePlayerAuth()
const walletCurrencyId = ref<number>()
const selectedCurrencyId = ref<number | null>(null)
const launchButtons = ref<HTMLElement>()
const fullscreenKey = 'tsada.game.fullscreen'
const fullscreen = ref(initialFullscreen())

function initialFullscreen() {
  try {
    const saved = localStorage.getItem(fullscreenKey)
    if (saved === 'true' || saved === 'false') return saved === 'true'
  } catch { /* Storage can be unavailable in private browsing. */ }
  return window.matchMedia('(max-width: 767px), (orientation: landscape) and (max-height: 480px)').matches
}

function rememberFullscreen() {
  try {
    localStorage.setItem(fullscreenKey, String(fullscreen.value))
  } catch { /* Keep this page's selection. */ }
}

// The parent is keyed by slug. Leaving the player must not refetch or reset this card.
const slug = String(route.params.slug)
const { data: gameData, pending, error } = usePublicData<GameShowResponse>(`/api/public/games/${encodeURIComponent(slug)}`)

const navigation = router.options.history.state
const fromHome = route.meta.gameSource === '/'
const entryPoint = route.meta.gameSource === '/account/favorites' ? 'favorites'
  : fromHome && typeof navigation.favoritePosition === 'number' ? 'lobby_favorites'
  : fromHome && navigation.fromSearch ? 'search' : 'game_details'

if (entryPoint === 'favorites' || entryPoint === 'lobby_favorites') {
  watch(gameData, game => {
    if (!game) return
    if (entryPoint === 'favorites') {
      trackFavorite({ event_type: 'favorites.game.opened', surface: 'account', game_id: game.data.id })
    } else {
      trackFavorite({
        event_type: 'favorites.game.opened', surface: 'lobby', game_id: game.data.id,
        position: Number(navigation.favoritePosition), visible_games_count: Number(navigation.favoriteCount),
      })
    }
  }, { once: true, flush: 'post' })
}

const gameSeoType = computed(() => {
  const categoryNames = gameData.value?.data?.categories?.map(category => category.name.toLowerCase()) ?? []
  const gameName = gameData.value?.data?.name.toLowerCase() ?? ''
  const haystack = [...categoryNames, gameName].join(' ')

  if (haystack.includes('slot')) {
    return 'Slot'
  }

  if (haystack.includes('live casino') || haystack.includes('live dealer')) {
    return 'Live Casino Game'
  }

  if (haystack.includes('roulette')) {
    return 'Roulette Game'
  }

  if (haystack.includes('blackjack')) {
    return 'Blackjack Game'
  }

  if (haystack.includes('baccarat')) {
    return 'Baccarat Game'
  }

  if (haystack.includes('table game')) {
    return 'Table Game'
  }

  return 'Online Casino Game'
})

const gameImageUrl = computed(() => resolveGameImageUrl(gameData.value?.data))
const gameImageResponsiveSrcset = computed(() => gameImageSrcset(gameData.value?.data))

const gameSeoTitle = computed(() => {
  const gameName = gameData.value?.data?.name?.trim()

  if (!gameName) {
    return 'Online Casino Game | TsadaBet'
  }

  if (gameSeoType.value === 'Online Casino Game') {
    return `${gameName} Online Casino Game | TsadaBet`
  }

  return `${gameName} ${gameSeoType.value} Online | TsadaBet`
})

useSeoMeta({
  title: () => route.name === 'game-play' ? gameData.value?.data.name ?? 'Game' : gameSeoTitle.value,
  ogTitle: () => gameSeoTitle.value,
})

const availableCurrencies = computed(() => {
  return gameData.value?.data?.currencies ?? []
})

watch([availableCurrencies, () => selectedWallet.value?.currency_id], ([currencies, preferred]) => {
  const isRgs = !!gameData.value?.data.rgs
  if (!isRgs || !currencies.some(item => item.id === selectedCurrencyId.value)) {
    selectedCurrencyId.value = preferredGameCurrency(currencies, preferred, isRgs && isTsadaDemo(location.hostname))
  }
  walletCurrencyId.value ??= preferred
}, { immediate: true })

const rgs = computed(() => gameData.value?.data?.rgs)
const gameFacts = computed(() => {
  const card = rgs.value
  if (!card) return []
  return [
    card.rtp && Number.isFinite(Number(card.rtp)) && `${+(Number(card.rtp) * 100).toFixed(2)}% RTP`,
    card.volatility && `${card.volatility.replace('_', ' ')} volatility`,
    card.max_win_multiplier && `Max win ×${card.max_win_multiplier}`,
    card.has_bonus_buy && 'Bonus buy',
    card.has_freespins && 'Free spins',
    card.has_jackpot && 'Jackpot',
  ].filter((fact): fact is string => !!fact)
})
const walletMode = computed(() => !rgs.value || rgs.value.test_wallet)
const demoMode = computed(() => !rgs.value || rgs.value.has_demo)
const currency = computed(() => availableCurrencies.value.find(item => item.id === selectedCurrencyId.value))

// Only a click on this card can authorize the child route. Keep all launch state in memory.
const launch = ref<GameLaunch | null>(null)
const sessionError = ref('')
const playing = computed(() => route.name === 'game-play')

onBeforeRouteUpdate(to => {
  // Cancel Forward to an expired entry without adding a duplicate details entry.
  if (to.name === 'game-play' && !launch.value) return false
})

function endSession() {
  if (!launch.value) return
  const mode = launch.value.sessionType
  launch.value = null
  if (isAuthenticated.value) void fetchWallets().catch(() => undefined)
  if (route.name === 'game') {
    nextTick(() => launchButtons.value?.querySelector<HTMLButtonElement>(`button[value="${mode}"]`)?.focus({ preventScroll: true }))
  }
}

watch(playing, active => { if (!active) endSession() })
onBeforeUnmount(endSession)
watch(token, () => {
  walletCurrencyId.value = undefined
  if (playing.value) router.back()
  else launch.value = null
})

async function startSession(sessionType: GameLaunch['sessionType']) {
  if (launch.value || !gameData.value?.data || !currency.value) return
  if (sessionType === 'real' && (!isAuthenticated.value || !walletMode.value)) return
  if (sessionType === 'demo' && !demoMode.value) return
  if (sessionType === 'real' && rgs.value && !walletCurrencyId.value) return

  launch.value = {
    gameId: gameData.value.data.id, name: gameData.value.data.name,
    currencyId: currency.value.id, currency: currency.value.code,
    walletCurrencyId: sessionType === 'real' && rgs.value ? walletCurrencyId.value : undefined,
    sessionType, entryPoint, rgs: !!rgs.value, fullscreen: fullscreen.value, cover: gameImageUrl.value,
  }
  sessionError.value = ''
  try {
    const failure = await router.push({ name: 'game-play', params: { slug } })
    if (failure) launch.value = null
  } catch {
    launch.value = null
    sessionError.value = 'Could not open the game. Please try again.'
  }
}
</script>

<template>
  <RouterView v-if="playing && launch" :launch="launch" />
  <main v-else class="details mx-auto min-h-dvh w-full px-3 pb-6 pt-3 sm:p-6"
    :class="desktop ? 'max-w-7xl lg:px-8' : 'max-w-6xl lg:py-8'">
    <p v-if="error" role="alert" class="py-6 text-rose-300">Game not found</p>
    <p v-else-if="pending" role="status" class="py-6 text-slate-400">Loading game…</p>
    <section v-else-if="gameData" :class="desktop ? 'desktop-game' : 'grid items-center gap-5 md:grid-cols-[1.4fr_1fr] md:gap-8 lg:gap-12'">
      <DesktopPlayer
        v-if="desktop" :game="gameData.data" :cover="gameImageUrl"
        v-model:wallet-currency="walletCurrencyId" :currencies="availableCurrencies" :preferred-currency="selectedCurrencyId"
        :demo-available="demoMode" :wallet-available="walletMode"
        :entry-point="entryPoint" :auto-start="autoStart"
      />
      <div v-else-if="gameImageUrl" class="cover relative isolate overflow-hidden rounded-xl bg-slate-900">
        <img :src="gameImageUrl" alt="" class="absolute inset-0 -z-10 h-full w-full object-cover opacity-40 blur-xl">
        <img
          :src="gameImageUrl"
          :srcset="gameImageResponsiveSrcset"
          sizes="(orientation: landscape) and (max-height: 480px) 50vw, (max-width: 767px) min(32vw, 144px), 55vw"
          alt=""
          class="mx-auto max-h-[34svh] w-full object-contain md:max-h-[65vh]"
          fetchpriority="high"
        >
      </div>
      <div class="info min-w-0 px-1 md:px-0"
        :class="{ 'mt-6 rounded-2xl bg-slate-900 p-6 md:px-6': desktop, 'md:col-span-2 md:mx-auto md:w-full md:max-w-md': !desktop && !gameImageUrl }">
        <div class="summary relative min-w-0 break-words">
          <h1 class="min-h-7 pr-11 text-xl font-bold leading-tight tracking-tight text-white md:text-2xl lg:text-4xl">{{ gameData.data.name }}</h1>
          <div class="facts mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 pr-11 text-sm text-slate-300">
            <RouterLink v-if="gameData.data.publisher" :to="'/publishers/' + gameData.data.publisher.slug" class="min-w-0 font-medium text-emerald-300 hover:underline">
              {{ gameData.data.publisher.name }}
            </RouterLink>
            <span v-for="fact in gameFacts" :key="fact" class="border-l border-slate-700 pl-3 first:border-0 first:pl-0 first-letter:uppercase">{{ fact }}</span>
          </div>
          <SaveGame :game="gameData.data" :from-search="entryPoint === 'search'" />
        </div>

        <div v-if="!desktop && (walletMode || demoMode)" class="options mt-5 border-t border-slate-800 pt-4">
          <GameWallet v-if="rgs && isAuthenticated && walletMode" v-model="walletCurrencyId" :disabled="!!launch" />
          <div class="flex items-center justify-between gap-3 text-sm">
            <template v-if="availableCurrencies.length > 1">
              <label for="currency" class="text-slate-300">Game currency</label>
              <select id="currency" v-model="selectedCurrencyId" :disabled="!!launch" class="min-h-11 min-w-0 rounded-lg border border-slate-700 bg-slate-900 px-3 text-base">
                <option v-for="item in availableCurrencies" :key="item.id" :value="item.id">{{ item.code }} · {{ item.name }}</option>
              </select>
            </template>
            <template v-else-if="currency">
              <span class="text-slate-400">Game currency</span>
              <span class="text-right font-medium">{{ currency.name }} ({{ currency.code }})</span>
            </template>
            <span v-else class="text-slate-300">No currencies available</span>
          </div>
          <label v-if="currency" class="mt-1 flex min-h-11 cursor-pointer items-center justify-between gap-3 text-sm text-slate-300">
            Fullscreen
            <input v-model="fullscreen" type="checkbox" role="switch" class="fullscreen" :disabled="!!launch" @change="rememberFullscreen">
          </label>
          <div ref="launchButtons" class="launches mt-3 flex flex-wrap gap-3" :aria-busy="!!launch">
            <button
              v-if="walletMode && isAuthenticated"
              value="real"
              class="launch primary flex-auto"
              type="button"
              :disabled="!currency || !!launch || (!!rgs && !walletCurrencyId)"
              @click="startSession('real')"
            >
              <IconPlayerPlayFilled :size="18" aria-hidden="true" />
              {{ launch?.sessionType === 'real' ? 'Starting…' : rgs ? 'Play with test funds' : 'Play' }}
            </button>
            <button
              v-if="demoMode"
              value="demo"
              class="launch flex-auto"
              :class="walletMode && isAuthenticated ? 'secondary' : 'primary'"
              type="button"
              :disabled="!currency || !!launch"
              @click="startSession('demo')"
            >
              <IconPlayerPlayFilled v-if="!walletMode || !isAuthenticated" :size="18" aria-hidden="true" />
              {{ launch?.sessionType === 'demo' ? 'Starting…' : 'Demo' }}
            </button>
            <RouterLink v-if="walletMode && !isAuthenticated" to="/register" class="launch flex-auto" :class="demoMode ? 'secondary' : 'primary'">
              Register
            </RouterLink>
          </div>
        </div>
        <p v-else-if="!desktop" class="mt-4 text-sm text-slate-300">This game is temporarily unavailable.</p>
        <p v-if="sessionError" role="alert" class="mt-3 text-sm text-rose-300">{{ sessionError }}</p>
      </div>
    </section>
  </main>
</template>

<style scoped>
.fullscreen {
  @apply relative h-6 w-11 cursor-pointer appearance-none rounded-full bg-slate-600 transition-colors checked:bg-emerald-400 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-emerald-300;
}

.fullscreen::after {
  content: '';
  @apply absolute left-0.5 top-0.5 size-5 rounded-full bg-white transition-transform;
}

.fullscreen:checked::after { @apply translate-x-5 bg-slate-950; }

.launch {
  @apply inline-flex min-h-12 items-center justify-center gap-2 rounded-xl px-5 text-sm font-bold transition-colors disabled:cursor-not-allowed disabled:opacity-60;
}

.primary { @apply bg-emerald-400 text-slate-950 hover:bg-emerald-300; }
.secondary { @apply bg-slate-800 text-white hover:bg-slate-700; }

@media (max-width: 767px) and (orientation: portrait), (max-width: 767px) and (min-height: 481px) {
  .details section:not(.desktop-game) {
    @apply gap-4 rounded-2xl bg-slate-900 p-4;
    grid-template-columns: auto minmax(0, 1fr);
  }
  .cover { max-width: min(32vw, 9rem); }
  .cover img:first-child { display: none; }
  .cover img:last-child { width: auto; max-height: min(30vw, 8rem); }
  section:not(.desktop-game) .info { display: contents; }
  .info > * { grid-column: 1 / -1; margin-top: 0; }
  .cover + .info .summary { grid-column: 2; }
  .summary .facts { @apply flex-col items-start pr-0; }
  .summary .facts span { @apply border-0 pl-0; }
}

@media (max-width: 359px) {
  .launches { gap: 0.5rem; }
  .launch { padding-inline: 0.75rem; }
}

@media (orientation: landscape) and (max-height: 480px) {
  .details { padding-block: 0.75rem 0; }
  .details section:not(.desktop-game) { grid-template-columns: minmax(0, 1fr) minmax(17rem, 1.15fr); margin: 0; gap: 1rem; }
  .details .info:only-child { grid-column: span 2; }
  .cover img:last-child { max-height: 48svh; }
  .info h1 { font-size: 1.25rem; }
  .options, .launches { margin-top: 0.5rem; }
  .options { padding-top: 0.5rem; }
  .launch { padding-inline: 0.75rem; }
}
</style>
