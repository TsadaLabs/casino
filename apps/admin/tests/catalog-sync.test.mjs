import assert from 'node:assert/strict'
import { test } from 'node:test'
import { computed, ref } from 'vue'
import { useCatalogSync } from '../app/composables/useCatalogSync.ts'

function session() {
  const provider = { id: 2, slug: 'gamingdbx', is_active: false, credential_configured: false }
  const history = []
  const actions = []
  globalThis.ref = ref
  globalThis.computed = computed
  globalThis.useAdminAuth = () => ({ authHeader: ref({ Authorization: 'Bearer synthetic' }) })
  globalThis.useRuntimeConfig = () => ({ public: { apiBaseUrl: 'https://api.example.test' } })
  globalThis.$fetch = async (path, options) => {
    assert.equal(options.headers.Authorization, 'Bearer synthetic')
    assert.equal(options.retry, 0)
    if (path === '/api/admin/providers') return { data: [{ ...provider }] }
    assert.ok(path.startsWith('/api/admin/providers/gamingdbx/'))
    if (options.method !== 'POST') return { data: structuredClone(history) }
    if (path.endsWith('/test')) return { data: { has_snapshot_cursor: true, studios_count: 3, games_count: 12 } }
    if (path.endsWith('/cancel')) {
      history[0].status = 'cancelled'
      return {}
    }
    actions.push(options.body.mode)
    history.unshift({ id: history.length + 1, mode: options.body.mode, status: 'queued' })
    return {}
  }
  return { ui: useCatalogSync(), provider, history, actions }
}

test('preview, import and refresh the catalog with only GamingDBX enabled', async (t) => {
  const { ui, provider, history, actions } = session()
  t.after(ui.stop)
  await ui.refresh()
  assert.equal(ui.ready.value, false)
  Object.assign(provider, { is_active: true, credential_configured: true })
  await ui.refresh()
  assert.equal(ui.ready.value, true)
  await ui.perform('preview')
  assert.equal(ui.preview.value.games_count, 12)
  assert.deepEqual(actions, [])
  await ui.perform('full')
  assert.equal(ui.active.value, true)
  assert.equal(ui.preview.value, undefined)
  history[0].status = 'completed'
  history[0].meta = { full_import_done: true, catalog_studios: 3, catalog_games: 12, catalog_categories: 2, with_covers: 9 }
  await ui.refresh()
  assert.equal(ui.active.value, false)
  assert.deepEqual(ui.metrics.value.map(m => m.value), [12, 3, 2, 9])
  await ui.perform('incremental')
  assert.deepEqual(actions, ['full', 'incremental'])
  await ui.perform('cancel')
  assert.equal(ui.active.value, false)
  assert.equal(ui.summary.value.catalog_games, 12)
})

test('a legacy import still needs a full catalog refresh', async (t) => {
  const { ui, history } = session()
  t.after(ui.stop)
  history.push({ status: 'completed', meta: { catalog_games: 12, full_import_done: false } })
  await ui.refresh()
  assert.equal(ui.summary.value, undefined)
})
