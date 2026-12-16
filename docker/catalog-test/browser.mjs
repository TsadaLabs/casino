import { chromium } from 'playwright-core'
import { spawn } from 'node:child_process'
import { setTimeout as delay } from 'node:timers/promises'
import assert from 'node:assert/strict'

const api = process.env.SWITCH_API || 'http://catalog-router-test:8088'
const frontend = process.env.RELEASE_PLAYER || 'http://127.0.0.1:3000'
const server = process.env.RELEASE_PLAYER ? null : spawn(process.execPath, ['.output/server/index.mjs'], {
  env: {
    ...process.env,
    NUXT_API_INTERNAL_BASE_URL: api,
    NUXT_PUBLIC_API_BASE_URL: api,
    NITRO_HOST: '127.0.0.1',
    NITRO_PORT: '3000',
  },
  stdio: 'ignore',
})

let browser
try {
  for (let i = 0; i < 80; i++) {
    if (server && server.exitCode !== null) throw new Error('Nuxt server stopped')
    if (await fetch(frontend + '/favicon.ico').catch(() => null)) break
    await delay(250)
  }

  const pageResponse = await fetch(frontend)
  assert.equal(pageResponse.status, 200)
  assert.ok((await pageResponse.text()).includes('Catalog routing fixture'), 'Missing catalog in SSR HTML')
  const blocked = await fetch(frontend, { headers: { 'CF-IPCountry': 'CY' } })
  assert.ok((await blocked.text()).includes('Service unavailable in Cyprus'), 'SSR lost country restriction')

  browser = await chromium.launch({ executablePath: '/usr/bin/chromium', args: ['--disable-dev-shm-usage'] })
  const page = await browser.newPage()
  await page.route('**/*', route => {
    const origin = new URL(route.request().url()).origin
    return [frontend, api].includes(origin) ? route.continue() : route.abort()
  })
  await page.goto(frontend, { waitUntil: 'domcontentloaded' })
  const result = await page.evaluate(async base => {
    const response = await fetch(base + '/api/public/games?search=routing', {
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
    })
    return [response.status, (await response.json()).data.map(game => game.name)]
  }, api)
  assert.deepEqual(result, [200, ['Catalog routing fixture']])
  if (process.env.SWITCH_ADMIN) {
    const [backend, stage] = process.argv.slice(2)
    const admin = process.env.SWITCH_ADMIN
    const dashboard = await browser.newPage()
    await dashboard.route('**/*', route => [admin, api].includes(new URL(route.request().url()).origin) ? route.continue() : route.abort())
    await dashboard.goto(admin + '/login', { waitUntil: 'networkidle' })
    await dashboard.locator('#email').fill('admin@example.test')
    await dashboard.locator('#password').fill(process.env.TEST_ADMIN_PASSWORD)
    const login = dashboard.waitForResponse(r => r.url().endsWith('/api/admin/login') && r.request().method() === 'POST')
    await dashboard.locator('button[type=submit]').click()
    const reply = await login
    assert.equal(reply.status(), 200)
    if (server) assert.equal(reply.headers()['x-test-backend'], backend)
    else assert.equal(new URL(reply.url()).origin, api)
    const token = (await reply.json()).data.token
    assert.ok(token)
    const headers = { Authorization: 'Bearer ' + token, Accept: 'application/json' }
    const settings = api + '/api/admin/settings/general'
    const before = await fetch(settings, { headers })
    assert.equal(before.status, 200)
    if (server) assert.equal(before.headers.get('x-test-backend'), backend)
    const previous = (await before.json()).data.horizontal_logo_url
    if (stage === 'return') {
      assert.equal(previous, '/Reference.png')
    } else {
      assert.notEqual(previous, '/Reference.png')
      const changed = await fetch(settings, { method: 'PUT', headers: { ...headers, 'Content-Type': 'application/json' }, body: JSON.stringify({ horizontal_logo_url: '/' + stage + '.png' }) })
      assert.equal(changed.status, 200)
      assert.equal((await changed.json()).data.horizontal_logo_url, '/' + stage + '.png')
    }
    console.log('PASS admin browser login and independent state', stage)
  }
  console.log('PASS Nuxt SSR, blocked country and Chromium cross-origin search with preflight')
} finally {
  await browser?.close()
  server?.kill()
}
