import assert from 'node:assert/strict'
import { test } from 'node:test'
import { ref } from 'vue'
import { usePlayerAuth } from '../app/composables/usePlayerAuth.ts'

function session(fetch, savedToken = 'old') {
  const storage = new Map([['tsada.player', JSON.stringify({ id: 1, wallets: [{ id: 42 }] })]])
  if (savedToken) storage.set('tsada.token', savedToken)
  globalThis.localStorage = {
    getItem: key => storage.get(key) ?? null,
    setItem: (key, value) => storage.set(key, value),
    removeItem: key => storage.delete(key),
  }
  globalThis.useRuntimeConfig = () => ({ public: { apiBaseUrl: 'https://api.example.test' } })
  globalThis.useCountryBlocking = () => ({ blockFromError: () => false })
  globalThis.useState = (_, init) => ref(init())
  globalThis.$fetch = fetch
  return { auth: usePlayerAuth(), storage }
}

test('a cached player without a token is a guest and makes no request', async () => {
  let calls = 0
  const { auth, storage } = session(() => { calls++ }, null)
  await auth.restoreSession()
  assert.equal(auth.isAuthenticated.value, false)
  assert.equal(calls, 0)
  assert.equal(storage.size, 0)
})

test('only the verified profile becomes visible, without cached wallet data', async () => {
  const pending = Promise.withResolvers()
  let request
  const { auth, storage } = session((url, options) => {
    request = { url, options }
    return pending.promise
  })
  const ready = auth.restoreSession()
  assert.equal(request.url, '/api/player/me')
  assert.equal(request.options.headers.Authorization, 'Bearer old')
  assert.equal(auth.isAuthenticated.value, false)
  assert.equal(auth.token.value, null)
  assert.equal(auth.player.value, null)
  pending.resolve({ data: { user: { id: 2 } } })
  await ready
  assert.equal(auth.isAuthenticated.value, true)
  assert.deepEqual(auth.player.value, { id: 2 })
  assert.equal(storage.has('tsada.player'), false)
})

test('401 on startup removes both legacy storage keys', async () => {
  const { auth, storage } = session(async () => { throw { response: { status: 401 } } })
  await auth.restoreSession()
  assert.equal(auth.isAuthenticated.value, false)
  assert.equal(storage.size, 0)
})

test('401 on revalidation signs out an active player', async () => {
  const { auth, storage } = session(async () => ({ data: { user: { id: 2 } } }))
  await auth.restoreSession()
  globalThis.$fetch = async () => { throw { response: { status: 401 } } }
  await auth.refreshPlayer()
  assert.equal(auth.player.value, null)
  assert.equal(auth.token.value, null)
  assert.equal(storage.size, 0)
})

test('a temporary error preserves the token but does not restore the cached player', async () => {
  for (const error of [new TypeError('offline'), { response: { status: 503 } }]) {
    const { auth, storage } = session(async () => { throw error })
    await auth.restoreSession()
    assert.equal(auth.isAuthenticated.value, false)
    assert.equal(auth.token.value, null)
    assert.equal(storage.get('tsada.token'), 'old')
  }
})

test('late responses cannot override or revoke a replacement login', async () => {
  for (const status of [200, 401]) {
    const pending = Promise.withResolvers()
    const { auth, storage } = session(() => pending.promise)
    const ready = auth.restoreSession()
    globalThis.$fetch = async () => ({ data: { user: { id: 3 }, token: 'new' } })
    await auth.exchangeOAuthCode('example')
    if (status === 401) pending.reject({ response: { status } })
    else pending.resolve({ data: { user: { id: 2 } } })
    await ready
    assert.equal(auth.player.value.id, 3)
    assert.equal(auth.token.value, 'new')
    assert.equal(storage.get('tsada.token'), 'new')
  }
})

test('logout revokes the captured session without clearing a later login', async () => {
  const { auth, storage } = session(async () => ({ data: { user: { id: 2 } } }))
  await auth.restoreSession()
  const pending = Promise.withResolvers()
  let outgoing
  globalThis.$fetch = (url, options) => {
    outgoing = { url, options }
    return pending.promise
  }
  const logout = auth.logout()
  assert.equal(auth.token.value, null)
  assert.equal(storage.has('tsada.token'), false)
  assert.equal(outgoing.url, '/api/player/logout')
  assert.equal(outgoing.options.method, 'POST')
  assert.equal(outgoing.options.headers.Authorization, 'Bearer old')
  assert.equal(outgoing.options.retry, 0)
  globalThis.$fetch = async () => ({ data: { user: { id: 3 }, token: 'new' } })
  await auth.exchangeOAuthCode('example')
  pending.reject({ response: { status: 503 } })
  await logout
  assert.equal(auth.token.value, 'new')
  assert.equal(storage.get('tsada.token'), 'new')
})
