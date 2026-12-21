import assert from 'node:assert/strict'
import { test } from 'node:test'
import { ref } from 'vue'
import { useAdminAuth } from '../app/composables/useAdminAuth.ts'

const admin = { id: 2, email: 'current@example.test', role: 'admin' }

function session(fetch, savedToken = 'saved') {
  const storage = new Map([['tsada.admin.user', JSON.stringify({ ...admin, id: 1 })]])
  if (savedToken) storage.set('tsada.admin.token', savedToken)
  globalThis.localStorage = {
    getItem: key => storage.get(key) ?? null,
    setItem: (key, value) => storage.set(key, value),
    removeItem: key => storage.delete(key),
  }
  globalThis.useRuntimeConfig = () => ({ public: { apiBaseUrl: 'https://api.example.test' } })
  globalThis.useState = (_, init) => ref(init())
  globalThis.$fetch = fetch
  return { auth: useAdminAuth(), storage }
}

test('a saved profile without a token is discarded without contacting the API', async () => {
  let calls = 0
  const { auth, storage } = session(() => { calls++ }, null)
  await auth.validateSession()
  assert.equal(calls, 0)
  assert.equal(auth.isAuthenticated.value, false)
  assert.equal(storage.size, 0)
})

test('only a verified response can supply the admin identity and realtime token', async () => {
  const pending = Promise.withResolvers()
  let request
  const { auth, storage } = session((url, options) => {
    request = { url, options }
    return pending.promise
  })
  const ready = auth.validateSession()
  assert.equal(request.url, '/api/admin/me')
  assert.equal(request.options.headers.Authorization, 'Bearer saved')
  assert.equal(auth.isAuthenticated.value, false)
  assert.equal(auth.token.value, null)
  assert.equal(auth.user.value, null)
  pending.resolve({ data: { user: admin } })
  await ready
  assert.deepEqual(auth.user.value, admin)
  assert.equal(auth.isAuthenticated.value, true)
  assert.equal(storage.has('tsada.admin.user'), false)
  auth.logout()
  assert.equal(storage.size, 0)
})

for (const status of [401, 403]) {
  test(`a ${status} response clears an existing session`, async () => {
    const { auth, storage } = session(async () => ({ data: { user: admin } }))
    await auth.validateSession()
    globalThis.$fetch = async () => { throw { response: { status } } }
    await auth.validateSession()
    assert.equal(auth.user.value, null)
    assert.equal(auth.token.value, null)
    assert.equal(storage.size, 0)
  })
}

test('a temporary outage leaves the token available for a reload without granting access', async () => {
  const { auth, storage } = session(async () => { throw { response: { status: 503 } } })
  await auth.validateSession()
  assert.equal(auth.isAuthenticated.value, false)
  assert.equal(auth.token.value, null)
  assert.equal(storage.get('tsada.admin.token'), 'saved')
})

test('a player profile cannot open the dashboard', async () => {
  const { auth, storage } = session(async () => ({ data: { user: { ...admin, role: 'player' } } }))
  await auth.validateSession()
  assert.equal(auth.isAuthenticated.value, false)
  assert.equal(storage.size, 0)
})

test('a delayed rejection does not revoke a new login', async () => {
  const pending = Promise.withResolvers()
  const { auth, storage } = session(() => pending.promise)
  const ready = auth.validateSession()
  globalThis.$fetch = async () => ({ data: { user: admin, token: 'new' } })
  await auth.login({ email: admin.email, password: 'synthetic' })
  pending.reject({ response: { status: 401 } })
  await ready
  assert.equal(auth.token.value, 'new')
  assert.equal(storage.get('tsada.admin.token'), 'new')
})

test('logout revokes the captured session without clearing a later login', async () => {
  const { auth, storage } = session(async () => ({ data: { user: admin } }))
  await auth.validateSession()
  const pending = Promise.withResolvers()
  let outgoing
  globalThis.$fetch = (url, options) => {
    outgoing = { url, options }
    return pending.promise
  }
  const logout = auth.logout()
  assert.equal(auth.token.value, null)
  assert.equal(storage.has('tsada.admin.token'), false)
  assert.equal(outgoing.url, '/api/admin/logout')
  assert.equal(outgoing.options.method, 'POST')
  assert.equal(outgoing.options.headers.Authorization, 'Bearer saved')
  assert.equal(outgoing.options.retry, 0)
  globalThis.$fetch = async () => ({ data: { user: admin, token: 'new' } })
  await auth.login({ email: admin.email, password: 'synthetic' })
  pending.reject({ response: { status: 503 } })
  await logout
  assert.equal(auth.token.value, 'new')
  assert.equal(storage.get('tsada.admin.token'), 'new')
})
