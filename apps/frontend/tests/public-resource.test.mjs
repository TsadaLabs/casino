import assert from 'node:assert/strict'
import { test } from 'node:test'

test('public listings share concurrent reads, expire and retry errors without caching them', async t => {
  globalThis.window = {}
  t.after(() => { delete globalThis.window })
  let now = 100
  t.mock.method(Date, 'now', () => now)
  let calls = 0
  t.mock.method(globalThis, 'fetch', async () => {
    calls++
    if (calls === 2) throw new Error('offline')
    return Response.json({ data: [calls] })
  })
  const { sharedResource, loadingPublicData } = await import('../app/composables/usePublicData.ts')
  const listing = sharedResource('/api/public/categories?per_page=12', 60_000)
  const first = listing.start()
  assert.equal(loadingPublicData.value, true)
  await Promise.all([first, listing.start()])
  assert.equal(loadingPublicData.value, false)
  assert.deepEqual(listing.data.value.data, [1])
  now += 59_999
  await listing.start()
  assert.equal(calls, 1)
  now++
  await listing.start()
  assert.ok(listing.error.value)
  await listing.start()
  assert.equal(calls, 3)
  assert.deepEqual(listing.data.value.data, [3])
})
