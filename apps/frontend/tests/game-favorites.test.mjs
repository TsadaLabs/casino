import assert from 'node:assert/strict'
import { test } from 'node:test'
import { effectScope, ref } from 'vue'
import { setImmediate as settled } from 'node:timers/promises'
import { usePlayerAuth } from '../app/composables/usePlayerAuth.ts'
import { useGameFavorites } from '../app/composables/useGameFavorites.ts'
import { afterLogin, clearFavoriteGame, rememberFavoriteGame } from '../app/utils/favoriteReturn.ts'

const game = { id: 9, name: 'Sample', slug: 'sample', image_url: null }
const auth = usePlayerAuth()

function view(t, request, { guest = false, account = false, limit } = {}) {
  globalThis.localStorage = { getItem: () => null, removeItem() {} }
  if (!guest) {
    auth.player.value = { id: 1 }
    auth.token.value = 'first'
  }
  const scope = effectScope()
  t.after(() => {
    scope.stop()
    auth.clearLocalSession()
  })
  return scope.run(() => useGameFavorites({ gameId: account || limit ? undefined : () => game.id, limit, fetch: request }))
}

test('guest has no favorites requests and login only returns to a validated game once', async t => {
  let requests = 0
  const state = view(t, () => { requests++ }, { guest: true })
  await state.change(game, true)
  assert.equal(requests, 0)
  const store = new Map()
  globalThis.sessionStorage = {
    getItem: key => store.get(key),
    setItem: (key, value) => store.set(key, value),
    removeItem: key => store.delete(key),
  }
  rememberFavoriteGame(game.slug)
  assert.deepEqual(afterLogin(), { name: 'game', params: { slug: game.slug } })
  assert.equal(afterLogin(), '/')
  rememberFavoriteGame('//external.test')
  assert.equal(afterLogin(), '/')
  rememberFavoriteGame(game.slug)
  clearFavoriteGame()
  assert.equal(afterLogin(), '/')
  store.set('tsada.favoriteReturn', '{"slug":"sample","expires":1}')
  assert.equal(afterLogin(), '/')
})

test('duplicate taps make one request and a lost response is reconciled by reading membership', async t => {
  let saves = 0
  const state = view(t, async (url, options) => {
    assert.equal(options.headers.Authorization, 'Bearer first')
    if (options.method === 'GET') return { data: saves ? [9] : [] }
    assert.equal(url, '/api/player/favorites/9?surface=game_details')
    saves++
    throw new Error('lost response')
  })
  await settled()
  await Promise.all([state.change(game, true), state.change(game, true)])
  assert.equal(saves, 1)
  assert.equal(state.saved.value, true)
  assert.equal(state.error.value, '')
  await state.change(game, false)
  assert.equal(state.saved.value, true)
  assert.ok(state.error.value)
})

test('a late response cannot restore a previous account or expire a new one', async t => {
  const first = Promise.withResolvers()
  const state = view(t, async (_, options) => {
    if (options.headers.Authorization === 'Bearer first') return first.promise
    return { data: [9] }
  })
  auth.clearLocalSession()
  auth.player.value = { id: 2 }
  auth.token.value = 'second'
  await settled()
  first.reject({ response: { status: 401 } })
  await settled()
  assert.equal(auth.token.value, 'second')
  assert.equal(state.saved.value, true)
  auth.clearLocalSession()
  assert.equal(state.saved.value, false)
})

test('private list supports removal, undo and session expiry', async t => {
  let games = [game]
  let expired = false
  const state = view(t, async (_, { method }) => {
    if (expired) throw { response: { status: 401 } }
    if (method === 'GET') return { data: [...games], meta: {} }
    games = method === 'PUT' ? [game] : []
    return { data: { saved: !!games.length } }
  }, { account: true })
  await settled()
  assert.equal(state.page.value.data.length, 1)
  await state.change(game, false)
  assert.equal(state.page.value.data.length, 0)
  assert.equal(state.removed.value.id, game.id)
  await state.change(state.removed.value, true)
  assert.equal(state.page.value.data.length, 1)
  assert.equal(state.removed.value, undefined)
  expired = true
  await state.refresh()
  assert.equal(state.page.value, undefined)
  assert.equal(auth.isAuthenticated.value, false)
})

test('lobby requests only its configured page and drops private results on logout', async t => {
  const limit = ref(10)
  const calls = []
  const state = view(t, async (url, { cache }) => {
    calls.push([url, cache])
    return { data: [game], meta: { next_cursor: 'more' } }
  }, { limit: () => limit.value })
  await settled()
  assert.deepEqual(state.page.value.data, [game])
  limit.value = 1
  assert.equal(state.page.value, undefined)
  await settled()
  assert.deepEqual(calls, [
    ['/api/player/favorites?per_page=10', 'no-store'],
    ['/api/player/favorites?per_page=1', 'no-store'],
  ])
  auth.clearLocalSession()
  assert.equal(state.page.value, undefined)
  await state.refresh()
  assert.equal(calls.length, 2)
})

test('failed lobby favorites can recover to an empty or populated list', async t => {
  let games
  const state = view(t, async () => {
    if (!games) throw new Error('offline')
    return { data: games, meta: {} }
  }, { limit: () => 10 })
  await settled()
  assert.ok(state.error.value)
  assert.equal(state.page.value, undefined)
  games = []
  await state.refresh()
  assert.equal(state.error.value, '')
  assert.deepEqual(state.page.value.data, [])
  games = [game]
  await state.refresh()
  assert.deepEqual(state.page.value.data, [game])
})
