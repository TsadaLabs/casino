import { chromium } from 'playwright-core'
import { setTimeout as delay } from 'node:timers/promises'
import assert from 'node:assert/strict'

const api = process.env.RELEASE_API
const frontend = process.env.RELEASE_PLAYER
const admin = process.env.RELEASE_ADMIN
assert.ok(api && admin && frontend)

let browser
try {
  for (let i = 0; i < 80; i++) {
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
  {
    const dashboard = await browser.newPage()
    await dashboard.route('**/*', route => [admin, api].includes(new URL(route.request().url()).origin) ? route.continue() : route.abort())
    await dashboard.goto(admin + '/login', { waitUntil: 'networkidle' })
    await dashboard.locator('#email').fill('admin@example.test')
    await dashboard.locator('#password').fill(process.env.TEST_ADMIN_PASSWORD)
    const online = new Promise((resolve, reject) => {
      const timeout = setTimeout(() => reject(new Error('Missing private dashboard presence event')), 20000)
      dashboard.on('websocket', ws => ws.on('framereceived', ({ payload }) => {
        const message = JSON.parse(String(payload))
        if (message.event === 'players.online' && message.channel === 'private-dashboard.presence') {
          clearTimeout(timeout)
          resolve(JSON.parse(message.data))
        }
      }))
    })
    const login = dashboard.waitForResponse(r => r.url().endsWith('/api/admin/login') && r.request().method() === 'POST')
    await dashboard.locator('button[type=submit]').click()
    const reply = await login
    assert.equal(reply.status(), 200)
    assert.equal(new URL(reply.url()).origin, api)
    const token = (await reply.json()).data.token
    assert.ok(token)
    assert.deepEqual(await online, { count: 0 })
    console.log("PASS private Go WebSocket in Chromium")
    const headers = { Authorization: 'Bearer ' + token, Accept: 'application/json' }
    const settings = api + '/api/admin/settings/general'
    const before = await fetch(settings, { headers })
    assert.equal(before.status, 200)
    const changed = await fetch(settings, { method: 'PUT', headers: { ...headers, 'Content-Type': 'application/json' }, body: JSON.stringify({ horizontal_logo_url: '/Release.png' }) })
    assert.equal(changed.status, 200)
    assert.equal((await changed.json()).data.horizontal_logo_url, '/Release.png')
    await dashboard.goto(admin + '/providers', { waitUntil: 'networkidle' })
    const rows = dashboard.locator('tbody tr')
    await rows.first().waitFor({ timeout: 10000 })
    assert.deepEqual((await rows.locator('a').allTextContents()).map(s => s.trim()).sort(),
      ['CPAY', 'Dummy', 'Facebook OAuth', 'GamingDBX', 'Google OAuth', 'Google Tag', 'Resend', 'Slotegrator'])
    assert.equal(await rows.getByText('Disabled', { exact: true }).count(), 8)
    console.log('PASS admin shows all eight disabled providers')
    await dashboard.goto(admin + '/settings/updates', { waitUntil: 'networkidle' })
    await dashboard.getByText('Dashboard updates are disabled on this installation.').waitFor({ timeout: 10000 })
    assert.equal(await dashboard.getByText('Check for updates').count(), 0)
    console.log('PASS admin browser login, settings update and disabled updater')
  }
  console.log('PASS Nuxt SSR, blocked country and Chromium cross-origin search with preflight')
} finally {
  await browser?.close()
}
