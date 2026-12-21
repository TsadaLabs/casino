import assert from 'node:assert/strict'
import { test } from 'node:test'
import { computed, ref } from 'vue'
import { useCasinoUpdates } from '../app/composables/useCasinoUpdates.ts'

function session(fetch) {
  const token = ref('synthetic')
  globalThis.computed = computed
  globalThis.useAdminAuth = () => ({ token, authHeader: computed(() => ({ Authorization: 'Bearer ' + token.value })) })
  globalThis.useRuntimeConfig = () => ({ public: { apiBaseUrl: 'https://api.example.test' } })
  globalThis.useState = (_, init) => ref(init())
  globalThis.$fetch = fetch
  return { ...useCasinoUpdates(), token }
}

test('the dashboard checks, prepares and confirms the same release without retrying POST', async () => {
  const commands = []
  const states = ['checking', 'idle', 'preparing', 'ready', 'downloading']
  const ui = session(async (url, options) => {
    assert.equal(options.headers.Authorization, 'Bearer synthetic')
    assert.equal(options.retry, 0)
    commands.push([url.split('/').pop(), options.method, options.body])
    return { data: { phase: states.shift() } }
  })
  await ui.request('check')
  assert.equal(ui.busy.value, true)
  await ui.request()
  await ui.request('prepare', { id: 'release' })
  assert.equal(ui.busy.value, true)
  await ui.request()
  assert.equal(ui.busy.value, false)
  await ui.request('install', { plan: 'plan', password: 'synthetic' })
  assert.equal(ui.deploying.value, true)
  assert.deepEqual(commands.map(([action, method]) => [action, method]), [
    ['check', 'POST'], ['updates', 'GET'], ['prepare', 'POST'], ['updates', 'GET'], ['install', 'POST'],
  ])
})

test('an old poll cannot overwrite an accepted installation or survive logout', async () => {
  const poll = Promise.withResolvers()
  const ui = session(async (_, options) => options.method === 'POST' ? { data: { phase: 'downloading' } } : poll.promise)
  const pending = ui.request()
  await ui.request('install')
  poll.resolve({ data: { phase: 'ready' } })
  await pending
  assert.equal(ui.deploying.value, true)
  const last = ui.request()
  ui.token.value = null
  ui.report.value = null
  await last
  assert.equal(ui.report.value, null)
})

test('repeated clicks only submit one install request and a rejected password is shown', async () => {
  let calls = 0
  const ui = session(async () => {
    calls++
    throw { data: { message: 'Incorrect password' } }
  })
  await Promise.all([ui.request('install'), ui.request('install')])
  assert.equal(calls, 1)
  assert.equal(ui.error.value, 'Incorrect password')
  assert.equal(ui.busy.value, false)
})

test('changing the channel only requests a new check and never installs a release', async () => {
  const calls = []
  const ui = session(async (url, options) => {
    calls.push([url, options.method, options.body, options.retry])
    return { data: { phase: 'checking', channel: 'preview' } }
  })
  await ui.request('set_channel', { channel: 'preview' })
  assert.deepEqual(calls, [['/api/admin/settings/updates/set_channel', 'POST', { channel: 'preview' }, 0]])
  assert.equal(ui.report.value.channel, 'preview')
  assert.equal(ui.busy.value, true)
})
