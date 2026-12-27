<script setup lang="ts">
import { ofetch } from 'ofetch'
import { config } from '~/config'
import { usePlayerAuth } from '~/composables/usePlayerAuth'
import { useCountryBlocking } from '~/composables/useCountryBlocking'
import { usePublicData } from '~/composables/usePublicData'
import { useSeoMeta } from '~/composables/useSeoMeta'
import { gameImageSrcset, resolveGameImageUrl } from '~/utils/gameImage'
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { usePlayerWallets } from '~/composables/usePlayerWallets'
import { gameOrigin, isGameExit, type GameSessionResponse } from '~/utils/gameExit'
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

const route = useRoute()
const router = useRouter()
const { fetchWallets } = usePlayerWallets()
const gameFrame = ref<HTMLIFrameElement | null>(null)
const playerOrigin = ref<string | null>(null)
const { isAuthenticated, authHeader } = usePlayerAuth()
const { blockFromError } = useCountryBlocking()
const selectedCurrencyId = ref<number | null>(null)
const isHydrated = ref(false)
const isCreatingSession = ref(false)
const sessionError = ref('')
const sessionRedirectUrl = ref<string | null>(null)
const showIframe = ref(false)

onMounted(() => {
  isHydrated.value = true
  window.addEventListener('message', onGameMessage)
})
onUnmounted(() => window.removeEventListener('message', onGameMessage))

const slug = computed(() => String(route.params.slug ?? ''))

const { data: gameData, pending, error } = usePublicData<GameShowResponse>(() => `/api/public/games/${encodeURIComponent(slug.value)}`)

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
  title: () => gameSeoTitle.value,
  ogTitle: () => gameSeoTitle.value,
})

const availableCurrencies = computed(() => {
  return gameData.value?.data?.currencies ?? []
})

watch(availableCurrencies, (currencies) => {
  if (currencies.length === 0) {
    selectedCurrencyId.value = null

    return
  }

  const hasSelected = currencies.some(currency => currency.id === selectedCurrencyId.value)

  if (!hasSelected) {
    selectedCurrencyId.value = currencies[0]?.id ?? null
  }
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
const canPlay = computed(() => {
  return isHydrated.value && isAuthenticated.value && selectedCurrencyId.value !== null
})

const canDemo = computed(() => selectedCurrencyId.value !== null)

const resetSessionView = () => {
  showIframe.value = false
  sessionRedirectUrl.value = null
  playerOrigin.value = null
}

function exitToLobby() {
  if (!showIframe.value) return
  resetSessionView()
  if (isAuthenticated.value) void fetchWallets().catch(() => undefined)
  void router.replace('/')
}

function onGameMessage(event: MessageEvent) {
  if (isGameExit(event, gameFrame.value?.contentWindow ?? null, playerOrigin.value)) exitToLobby()
}

const startSession = async (sessionType: 'real' | 'demo') => {
  if (!gameData.value?.data?.id || !selectedCurrencyId.value) {
    sessionError.value = 'Please select a currency.'
    return
  }

  if (sessionType === 'real' && !isAuthenticated.value) {
    sessionError.value = 'Please login to play with real balance.'
    return
  }

  isCreatingSession.value = true
  sessionError.value = ''

  try {
    const device = rgs.value ? (window.matchMedia('(pointer: coarse)').matches ? 'mobile' : 'desktop') : undefined
    const isGuestDemo = sessionType === 'demo' && !isAuthenticated.value

    const response = isGuestDemo
      ? await ofetch<GameSessionResponse>('/api/public/sessions', {
        method: 'POST',
        baseURL: config.apiBaseUrl,
        body: {
          game_id: gameData.value.data.id,
          currency_id: selectedCurrencyId.value,
          session_type: sessionType,
          device,
        },
      })
      : await ofetch<GameSessionResponse>('/api/player/sessions', {
        method: 'POST',
        baseURL: config.apiBaseUrl,
        headers: authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined,
        body: {
          game_id: gameData.value.data.id,
          currency_id: selectedCurrencyId.value,
          session_type: sessionType,
          device,
        },
      })

    const redirectUrl = response?.data?.redirect_url

    if (!redirectUrl) {
      sessionError.value = 'Session started, but no redirect URL was returned.'
      return
    }

    const launchOrigin = gameOrigin(redirectUrl)
    if (!launchOrigin) {
      sessionError.value = 'Invalid game launch URL.'
      return
    }
    if (response.data.presentation === 'redirect') {
      window.location.assign(redirectUrl)
      return
    }

    // One-time launch URLs can redirect to a separate trusted player origin.
    playerOrigin.value = gameOrigin(response.data.player_origin ?? launchOrigin)
    sessionRedirectUrl.value = redirectUrl
    showIframe.value = true
  } catch (error: any) {
    if (blockFromError(error)) {
      return
    }

    sessionError.value = error?.data?.message ?? 'Failed to create game session.'
    console.error(error)
  } finally {
    isCreatingSession.value = false
  }
}

watch(slug, () => {
  resetSessionView()
  sessionError.value = ''
})
</script>

<template>
  <main class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8">
    <section
      v-if="showIframe"
      class="rounded-xl border border-slate-800 bg-slate-900"
    >
      <div class="h-[calc(100vh-11rem)] w-full bg-slate-950">
        <iframe
          v-if="sessionRedirectUrl"
          ref="gameFrame"
          :src="sessionRedirectUrl"
          class="h-full w-full border-0"
          title="Game iframe"
          loading="eager"
          :allow="playerOrigin ? 'fullscreen ' + playerOrigin : 'fullscreen'"
          referrerpolicy="no-referrer"
        />

        <div v-else class="flex h-full items-center justify-center text-sm text-slate-400">
          Redirect URL is missing.
        </div>
      </div>

      <footer class="flex items-center justify-between gap-3 border-t border-slate-800 px-4 py-3">
        <button type="button" class="rounded-md px-2 py-2 text-sm font-semibold text-slate-100 hover:bg-slate-800" @click="exitToLobby">
          ← Lobby
        </button>
        <button
          type="button"
          class="rounded-md border border-slate-700 bg-slate-800 px-3 py-2 text-xs font-medium text-slate-200 transition hover:border-slate-600 hover:bg-slate-700"
          @click="resetSessionView"
        >
          Back to game
        </button>
      </footer>
    </section>

    <template v-else>
    <div v-if="error" class="rounded-lg border border-red-500/40 bg-red-950/30 p-3 text-sm text-red-200">
      Game not found
    </div>

    <div v-else-if="pending" class="text-sm text-slate-400">Loading game...</div>

    <div v-else>
      <section class="rounded-xl border border-slate-800 bg-slate-900 p-5">
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2 lg:items-start">
          <div class="mx-auto w-full max-w-md aspect-[2/3] overflow-hidden rounded-lg bg-gradient-to-br from-slate-700 to-slate-800">
            <img
              v-if="gameImageUrl"
              :src="gameImageUrl"
              :srcset="gameImageResponsiveSrcset"
              sizes="(max-width: 1023px) 100vw, 50vw"
              :alt="gameData?.data.name"
              class="h-full w-full object-cover"
              loading="eager"
              fetchpriority="high"
              decoding="async"
            >
          </div>

          <div>
            <h1 class="text-2xl font-bold leading-tight text-white sm:text-3xl">
              {{ gameData?.data?.name ?? 'Game' }}
            </h1>
            <p class="mt-2 text-sm text-slate-400">
              {{ gameData?.data?.publisher?.name ?? 'Unknown' }}
            </p>

            <ul v-if="gameFacts.length" class="mt-3 flex flex-wrap gap-2 text-xs text-slate-200">
              <li v-for="fact in gameFacts" :key="fact" class="rounded-md bg-slate-800 px-2 py-1 first-letter:uppercase">{{ fact }}</li>
            </ul>

            <div class="mt-4">
              <label for="currency" class="mb-1 block text-sm text-slate-300">Currency</label>
              <select
                id="currency"
                v-model="selectedCurrencyId"
                :disabled="availableCurrencies.length === 0"
                class="w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-slate-100 outline-none transition focus:border-emerald-400 disabled:cursor-not-allowed disabled:opacity-60"
              >
                <option v-if="availableCurrencies.length === 0" :value="null">No currencies available</option>
                <option
                  v-for="currency in availableCurrencies"
                  :key="currency.id"
                  :value="currency.id"
                >
                  {{ currency.code }} - {{ currency.name }}
                </option>
              </select>
            </div>
          </div>
        </div>
      </section>

      <div class="mt-4 flex w-full flex-col gap-3 sm:flex-row">
        <button
          v-if="walletMode && isHydrated && isAuthenticated"
          type="button"
          :disabled="!canPlay || isCreatingSession"
          class="w-full rounded-lg bg-emerald-500 px-5 py-3 text-sm font-semibold text-slate-950 transition hover:bg-emerald-400"
          :class="{ 'cursor-not-allowed opacity-60 hover:bg-emerald-500': !canPlay || isCreatingSession }"
          @click="startSession('real')"
        >
          {{ isCreatingSession ? 'Starting...' : rgs ? 'Play with test funds' : 'Play' }}
        </button>
        <RouterLink
          v-else-if="walletMode"
          to="/register"
          class="w-full rounded-lg bg-emerald-500 px-5 py-3 text-center text-sm font-semibold text-slate-950 transition hover:bg-emerald-400"
        >
          Register
        </RouterLink>
        <button
          v-if="!rgs || rgs.has_demo"
          type="button"
          :disabled="!canDemo || isCreatingSession"
          class="w-full rounded-lg border border-slate-700 bg-slate-800 px-5 py-3 text-sm font-semibold text-slate-200 transition hover:border-slate-600 hover:bg-slate-700"
          :class="{ 'cursor-not-allowed opacity-60 hover:bg-slate-800 hover:border-slate-700': !canDemo || isCreatingSession }"
          @click="startSession('demo')"
        >
          Demo
        </button>
      </div>

      <p v-if="rgs && !rgs.has_demo && !walletMode" class="mt-3 text-sm text-slate-400">This game is temporarily unavailable.</p>
      <p v-if="sessionError" class="mt-3 rounded-lg border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
        {{ sessionError }}
      </p>
    </div>
    </template>
  </main>
</template>
