export type GameLaunch = {
  gameId: number
  name: string
  currencyId: number
  walletCurrencyId?: number
  currency: string
  sessionType: 'demo' | 'real'
  entryPoint: string
  rgs: boolean
  fullscreen: boolean
  cover: string | null
}

export type GameSessionResponse = {
  data: { redirect_url: string, presentation?: 'iframe' | 'redirect', player_origin?: string, game_per_wallet?: string, wallet_currency?: string, game_currency?: string }
}

export function gameOrigin(value: string): string | null {
  try {
    const url = new URL(value)
    if (url.username || url.password) return null
    if (url.protocol === 'https:') return url.origin
    if (url.protocol === 'http:' && ['localhost', '127.0.0.1', '[::1]'].includes(url.hostname)) return url.origin
  } catch {
    return null
  }
  return null
}

export function isGameExit(event: MessageEvent, player: Window | null, origin: string | null): boolean {
  return !!player && !!origin && event.source === player && event.origin === origin && event.data?.type === 'igsp:close'
}
