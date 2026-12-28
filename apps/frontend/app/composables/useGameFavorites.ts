import { onScopeDispose, ref, watch } from 'vue'
import { ofetch } from 'ofetch'
import { config } from '../config.ts'
import { usePlayerAuth } from './usePlayerAuth.ts'
import { useCountryBlocking } from './useCountryBlocking.ts'
import type { GameImage } from '../utils/gameImage.ts'

export type FavoriteGame = {
  id: number
  slug: string
  name: string
  image_url: string | null
  images?: GameImage[]
}

type Page = {
  data: FavoriteGame[]
  meta: { next_cursor: string | null, prev_cursor: string | null }
}

const path = '/api/player/favorites'

// Send only first-party, non-authoritative navigation hints. The server checks membership.
type FavoriteSignal =
  | { event_type: 'favorites.viewed', surface: 'account' }
  | { event_type: 'favorites.viewed' | 'favorites.see_all.clicked', surface: 'lobby', visible_games_count: number }
  | { event_type: 'favorites.game.opened', surface: 'account' | 'search', game_id: number }
  | { event_type: 'favorites.game.opened', surface: 'lobby', game_id: number, position: number, visible_games_count: number }

export function trackFavorite(signal: FavoriteSignal) {
  const auth = usePlayerAuth()
  if (!config.trackingEnabled || !auth.isAuthenticated.value || document.visibilityState !== 'visible'
      || navigator.doNotTrack === '1' || (navigator as Navigator & { globalPrivacyControl?: boolean }).globalPrivacyControl
      || !globalThis.crypto?.randomUUID) return

  void ofetch(path + '/events', {
    baseURL: config.apiBaseUrl, method: 'POST', headers: auth.authHeader.value,
    retry: 0, timeout: 5000,
    body: {
      request_id: crypto.randomUUID(),
      ...signal,
    },
  }).catch(() => {})
}

// A details view reads one membership. The account and lobby read a page instead.
// Keep all private state within this view and the current verified session.
export function useGameFavorites({ gameId, limit, fetch = ofetch }: {
  gameId?: () => number | undefined
  limit?: () => number
  fetch?: typeof ofetch
} = {}) {
  const auth = usePlayerAuth()
  const { blockFromError } = useCountryBlocking()
  const saved = ref(false)
  const page = ref<Page>()
  const removed = ref<FavoriteGame>()
  const pending = ref(false)
  const error = ref('')
  let cursor: string | undefined
  let session = new AbortController()

  async function request<T>(suffix: string, method: 'GET' | 'PUT' | 'DELETE', signal: AbortSignal) {
    // ofetch ignores its timeout when a signal is provided.
    const controller = new AbortController()
    const abort = () => controller.abort()
    const deadline = setTimeout(abort, 8000)
    signal.addEventListener('abort', abort, { once: true })
    try {
      return await fetch<T>(path + suffix, {
        baseURL: config.apiBaseUrl, method, headers: auth.authHeader.value,
        retry: 0, signal: controller.signal, cache: 'no-store',
      })
    } finally {
      clearTimeout(deadline)
      signal.removeEventListener('abort', abort)
    }
  }

  async function membership(id: number, signal: AbortSignal) {
    const result = await request<{ data: number[] }>('/status?game_ids=' + id, 'GET', signal)
    return result.data.includes(id)
  }

  function handleError(caught: any, message: string) {
    if (caught?.response?.status === 401) {
      auth.clearLocalSession()
    } else if (!blockFromError(caught)) {
      error.value = message
    }
  }

  async function refresh(target = cursor) {
    if (!auth.isAuthenticated.value || pending.value) return
    const signal = session.signal
    pending.value = true
    error.value = ''
    try {
      if (gameId) {
        const id = gameId()
        if (!id) return
        const result = await membership(id, signal)
        if (!signal.aborted) {
          saved.value = result
          if (result) removed.value = undefined
        }
      } else {
        const suffix = target ? '?cursor=' + encodeURIComponent(target) : limit ? '?per_page=' + limit() : ''
        const result = await request<Page>(suffix, 'GET', signal)
        if (!signal.aborted) {
          if (!Array.isArray(result.data) || !result.meta) throw new Error('Invalid favorites page')
          page.value = result
          cursor = target
          if (result.data.some(game => game.id === removed.value?.id)) removed.value = undefined
        }
      }
    } catch (caught) {
      if (!signal.aborted) handleError(caught, 'Could not load favorites.')
    } finally {
      if (!signal.aborted) pending.value = false
    }
  }

  async function change(game: FavoriteGame, save: boolean) {
    if (!auth.isAuthenticated.value || pending.value) return
    const signal = session.signal
    const surface = gameId ? 'game_details' : 'favorites'
    error.value = ''
    pending.value = true
    try {
      const result = await request<{ data: { saved: boolean } }>(
        '/' + game.id + '?surface=' + surface, save ? 'PUT' : 'DELETE', signal,
      )
      if (result.data.saved !== save) throw new Error('Unexpected favorite state')
    } catch (caught: any) {
      if (signal.aborted) return
      if (caught?.response?.status >= 400 && caught.response.status < 500) {
        pending.value = false
        handleError(caught, caught.response.status === 404 ? 'Game unavailable.' : 'Could not update favorites.')
        return
      }
      // The server may have committed before the response was lost.
      try {
        if (await membership(game.id, signal) !== save) throw caught
      } catch (checkError) {
        if (!signal.aborted) {
          pending.value = false
          handleError(checkError, 'Could not confirm the change. Refresh favorites.')
        }
        return
      }
    }
    if (signal.aborted) return
    saved.value = save
    removed.value = save ? undefined : game
    pending.value = false
    if (!gameId) {
      if (save) cursor = undefined
      else if (page.value) {
        page.value.data = page.value.data.filter(item => item.id !== game.id)
        if (!page.value.data.length) cursor = undefined
      }
      await refresh()
    }
  }

  function reset() {
    session.abort()
    session = new AbortController()
    saved.value = false
    pending.value = false
    removed.value = undefined
    page.value = undefined
    cursor = undefined
    error.value = ''
    void refresh()
  }
  watch([auth.token, () => auth.player.value?.id, () => gameId?.(), () => limit?.()], reset, { immediate: true, flush: 'sync' })
  const onFocus = () => { void refresh() }
  if (typeof window !== 'undefined') window.addEventListener('focus', onFocus)
  onScopeDispose(() => {
    session.abort()
    if (typeof window !== 'undefined') window.removeEventListener('focus', onFocus)
  })
  return { saved, page, removed, pending, error, change, refresh }
}
