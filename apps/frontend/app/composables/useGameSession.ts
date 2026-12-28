import { ofetch } from 'ofetch'
import { onBeforeUnmount, ref } from 'vue'
import { config } from '~/config'
import { useCountryBlocking } from './useCountryBlocking'
import { usePlayerAuth } from './usePlayerAuth'
import { sessionRate } from '~/utils/gameCurrency'
import { gameOrigin, type GameLaunch, type GameSessionResponse } from '~/utils/gameExit'

type SessionRequest = Pick<GameLaunch, 'gameId' | 'currencyId' | 'walletCurrencyId' | 'sessionType' | 'entryPoint' | 'rgs'>

export function useGameSession() {
  const { authHeader, isAuthenticated } = usePlayerAuth()
  const { blockFromError } = useCountryBlocking()
  const session = ref<{ url: string, origin: string | null, redirect: boolean, rate: string, walletCurrencyId?: number, walletCode?: string }>()
  const error = ref('')
  const pending = ref(false)
  let current: AbortController | undefined

  function clear() {
    current?.abort()
    current = undefined
    session.value = undefined
    pending.value = false
    error.value = ''
  }

  onBeforeUnmount(clear)

  async function start({ gameId, currencyId, walletCurrencyId, sessionType, entryPoint, rgs }: SessionRequest) {
    clear()
    const guest = !isAuthenticated.value
    if (guest && sessionType === 'real') {
      error.value = 'Log in to play with your wallet.'
      return
    }
    const request = new AbortController()
    current = request
    pending.value = true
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
          wallet_currency_id: rgs && sessionType === 'real' ? walletCurrencyId : undefined,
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
      // One-time launch URLs can redirect to a separate trusted player origin.
      session.value = {
        url, redirect: data.presentation === 'redirect', origin: gameOrigin(data.player_origin ?? launchOrigin),
        walletCurrencyId, walletCode: rgs && sessionType === 'real' ? data.wallet_currency : undefined,
        rate: sessionRate(data.game_currency, data.wallet_currency, data.game_per_wallet),
      }
    } catch (cause: any) {
      if (request.signal.aborted || blockFromError(cause)) return
      error.value = cause?.data?.errors?.wallet_currency_id?.[0] ?? cause?.data?.message ?? 'Failed to create game session.'
    } finally {
      if (current === request) pending.value = false
    }
  }

  return { session, pending, error, start, clear }
}
