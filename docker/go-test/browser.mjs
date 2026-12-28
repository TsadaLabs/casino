import { chromium } from 'playwright-core'
import { setTimeout as delay } from 'node:timers/promises'
import assert from 'node:assert/strict'

const api = process.env.RELEASE_API
const frontend = process.env.RELEASE_PLAYER
const admin = process.env.RELEASE_ADMIN
assert.ok(api && admin && frontend)

async function checkLogout(page, role, token) {
  await page.getByText('Current session', { exact: true }).waitFor({ timeout: 8000 })
  const reply = page.waitForResponse(r => r.url().endsWith('/api/' + role + '/logout') && r.request().method() === 'POST', { timeout: 8000 })
  await page.getByRole('button', { name: 'Logout', exact: true }).click()
  assert.equal((await reply).status(), 204)
  const me = await fetch(api + '/api/' + role + '/me', { headers: { Authorization: 'Bearer ' + token } })
  assert.equal(me.status, 401)
}

async function mockGame(page) {
  const launches = []
  const fixture = {
    frames: 0, launches, walletCodes: new Map(), fail: false, redirect: false,
    game: {
      id: 1, slug: 'routing-fixture', name: 'Test game',
      currencies: [{ id: 1, code: 'USD', name: 'Dollar' }, { id: 2, code: 'EUR', name: 'Euro' }],
    },
  }
  await page.route('**/*', async route => {
    const request = route.request()
    const url = new URL(request.url())
    const headers = { 'access-control-allow-origin': frontend, 'access-control-allow-headers': 'authorization,content-type' }
    if (url.origin === 'https://player.example.test') {
      fixture.frames++
      return route.fulfill({ contentType: 'text/html', body: '<p>Game ready</p><span>' + url.pathname + '</span>' })
    }
    if (url.origin === api && url.pathname === '/api/public/games/routing-fixture') {
      return route.fulfill({ headers, json: { data: fixture.game } })
    }
    if (fixture.walletGate && url.origin === api && request.method() === 'GET') {
      if (url.pathname === '/api/player/me') {
        const response = await route.fetch()
        const json = await response.json()
        delete json.data.user.wallets
        return route.fulfill({ response, json })
      }
      if (url.pathname === '/api/player/wallets') await fixture.walletGate
    }
    if (url.origin === api && ['/api/public/sessions', '/api/player/sessions'].includes(url.pathname)) {
      if (request.method() === 'OPTIONS') return route.fulfill({ headers, status: 204 })
      const body = request.postDataJSON()
      launches.push({ ...body, path: url.pathname })
      if (fixture.fail) return route.fulfill({ headers, status: 502, json: { message: 'Fixture unavailable' } })
      return route.fulfill({ headers, json: { data: {
        wallet_currency: fixture.walletCodes.get(body.wallet_currency_id),
        redirect_url: 'https://player.example.test/' + body.session_type, presentation: fixture.redirect ? 'redirect' : 'iframe',
      } } })
    }
    return [frontend, api].includes(url.origin) ? route.continue() : route.abort()
  })
  return fixture
}

// Exercise real browser history and the production nginx routes with a synthetic player.
async function checkGameHistory(browser) {
  const page = await browser.newPage({ viewport: { width: 390, height: 844 } })
  page.setDefaultTimeout(8000)
  const details = frontend + '/games/routing-fixture'
  const play = details + '/play'
  const fixture = await mockGame(page)
  const { launches } = fixture
  const demo = page.getByRole('button', { name: 'Demo', exact: true })
  const toggle = page.getByRole('switch', { name: 'Fullscreen' })
  const ready = page.frameLocator('iframe').getByText('Game ready')
  await page.goto(play)
  await page.waitForURL(details)
  await demo.waitFor()
  assert.equal(launches.length, 0)
  assert.equal(await toggle.isChecked(), true)
  await toggle.uncheck()
  await page.reload()
  await demo.waitFor()
  assert.equal(await toggle.isChecked(), false)
  await page.getByLabel('Currency').selectOption('2')
  await demo.click()
  await page.waitForURL(play)
  await ready.waitFor()
  assert.equal(launches[0].session_type, 'demo')
  assert.equal(launches[0].currency_id, 2)
  async function checkFullscreen() {
    await ready.waitFor()
    assert.equal(await page.locator('header:visible, nav:visible, button:visible').count(), 0)
    assert.deepEqual(await page.locator('iframe').boundingBox(), { x: 0, y: 0, ...page.viewportSize() })
  }
  await page.getByRole('button', { name: 'Expand game' }).click()
  await checkFullscreen()
  await page.setViewportSize({ width: 844, height: 390 })
  await checkFullscreen()
  assert.equal(fixture.frames, 1)
  await page.goBack()
  await demo.waitFor()
  assert.equal(page.url(), details)
  assert.equal(await page.getByLabel('Currency').inputValue(), '2')
  await page.goForward()
  await page.waitForURL(details)
  assert.equal(launches.length, 1)
  await demo.click()
  await ready.waitFor()
  await page.getByRole('button', { name: 'Close game and return to details' }).click()
  await demo.waitFor()
  assert.equal(page.url(), details)
  await toggle.check()
  await demo.click()
  await checkFullscreen()
  await page.reload()
  await page.waitForURL(details)
  await demo.waitFor()
  assert.equal(await toggle.isChecked(), true)
  assert.equal(launches.length, 3)
  assert.equal(fixture.frames, 3)
  await page.close()
  console.log('PASS game history, fullscreen preference, rotation, Back, Forward, close and reload')
}

async function checkCurrencyWallets(dashboard) {
  const wallets = async () => {
    const response = await fetch(api + '/api/player/wallets', {
      headers: { Authorization: 'Bearer ' + process.env.TEST_PLAYER_TOKEN },
    })
    assert.equal(response.status, 200)
    return (await response.json()).data.filter(wallet => wallet.currency.code === 'NGN')
  }
  await dashboard.goto(admin + '/settings/currencies', { waitUntil: 'networkidle' })
  await dashboard.getByLabel('Code', { exact: true }).fill('NGN')
  await dashboard.getByLabel('Name', { exact: true }).fill('Nigerian Naira')
  await dashboard.getByLabel('Precision', { exact: true }).fill('2')
  assert.equal(await dashboard.getByLabel('Default wallet').isDisabled(), true)
  await dashboard.getByRole('button', { name: 'Create Currency' }).click()
  const row = dashboard.getByRole('row').filter({ hasText: 'NGN' })
  const create = row.getByRole('button', { name: 'Create wallets' })
  await create.click()
  const confirmation = dashboard.getByRole('group', { name: 'Confirm wallet creation settings' })
  await confirmation.getByRole('button', { name: 'Cancel' }).click()
  assert.deepEqual(await wallets(), [])
  await create.click()
  await confirmation.getByRole('button', { name: 'Confirm creation' }).click()
  await row.getByRole('button', { name: 'Stop creating' }).click()
  const created = await wallets()
  assert.equal(created.length, 1)
  assert.equal(created[0].balance_minor, 0)
  await confirmation.getByRole('button', { name: 'Confirm stop' }).click()
  await create.waitFor()
  assert.deepEqual(await wallets(), created)
  console.log('PASS game currency, separate wallet creation, cancellation and retention')
}

async function checkDesktopGame(browser) {
  const page = await browser.newPage({ viewport: { width: 1366, height: 840 } })
  page.setDefaultTimeout(8000)
  const fixture = await mockGame(page)
  const { launches } = fixture
  const url = frontend + '/games/routing-fixture'
  const frame = page.frameLocator('iframe')
  const button = name => page.getByRole('button', { name, exact: true })
  await page.goto(url)
  await frame.getByText('/demo').waitFor()
  assert.equal(launches[0].path, '/api/public/sessions')
  assert.equal(await button('Demo').getAttribute('aria-pressed'), 'true')
  await button('Real Play').click()
  await page.waitForURL(frontend + '/login')
  assert.equal(launches.length, 1)

  // Use the same isolated account as the account smoke test. The session requests stay mocked.
  await page.evaluate(token => localStorage.setItem('tsada.token', token), process.env.TEST_PLAYER_TOKEN)
  await page.goto(url + '/play')
  await page.waitForURL(url)
  await button('Start Demo').waitFor()
  assert.equal(launches.length, 1)
  await page.reload()
  await frame.getByText('/real').waitFor()
  assert.equal(launches[1].path, '/api/player/sessions')
  assert.equal(await button('Real Play').getAttribute('aria-pressed'), 'true')
  assert.equal(await page.getByLabel('Currency').isDisabled(), true)
  await button('Demo').click()
  await frame.getByText('/demo').waitFor()
  await page.getByLabel('Currency').selectOption('2')
  await frame.getByText('/demo').waitFor()
  assert.equal(launches.at(-1).currency_id, 2)
  await button('Real Play').click()
  await frame.getByText('/real').waitFor()
  assert.equal(await button('Real Play').getAttribute('aria-pressed'), 'true')
  assert.equal(await page.getByLabel('Currency').isDisabled(), true)
  assert.equal(launches.at(-1).currency_id, 2)
  assert.equal(launches.at(-1).path, '/api/player/sessions')
  assert.equal(page.url(), url)
  await page.setViewportSize({ width: 940, height: 680 })
  await button('Demo').click()
  await frame.getByText('/demo').waitFor()
  assert.deepEqual(launches.map(x => x.session_type), ['demo', 'real', 'demo', 'demo', 'real', 'demo'])
  assert.equal(fixture.frames, 6)

  fixture.game.currencies.push({ id: 99, code: 'NGN', name: 'Nigerian Naira' })
  fixture.game.rgs = { has_demo: false, test_wallet: true }
  let releaseWallet
  fixture.walletGate = new Promise(resolve => { releaseWallet = resolve })
  await page.reload()
  const play = button('Play')
  async function selectHeaderWallet(code) {
    await page.getByRole('banner').getByRole('button', { name: /0\.00/ }).click()
    const saved = page.waitForResponse(r => r.request().method() === 'PUT' && r.url().endsWith('/select'))
    await page.getByRole('button', { name: new RegExp('^' + code + ' ') }).click()
    const response = await saved
    assert.equal(response.status(), 200)
    await page.getByRole('button', { name: new RegExp('^' + code + ' ') }).waitFor({ state: 'hidden' })
    const id = (await response.json()).data.currency_id
    fixture.walletCodes.set(id, code)
    return id
  }
  const gameCurrency = page.getByLabel('Game currency')
  await page.getByText('Real Play requires an available wallet.').waitFor()
  assert.equal(await play.count(), 0)
  assert.equal(launches.length, 6)
  releaseWallet()
  fixture.walletGate = undefined
  await frame.getByText('/real').waitFor()
  assert.equal(launches.length, 7)
  assert.ok(launches.at(-1).wallet_currency_id)
  assert.equal(await gameCurrency.isDisabled(), true)
  await button('End session').click()
  await gameCurrency.waitFor()
  assert.equal(await play.count(), 0)
  assert.deepEqual(await page.getByRole('group', { name: 'Play mode' }).getByRole('button').allInnerTexts(), ['Demo', 'Real Play'])
  assert.equal(await page.getByLabel('Test wallet').count(), 0)
  assert.deepEqual(await gameCurrency.locator('option').allTextContents(), ['USD', 'EUR', 'NGN'])
  await gameCurrency.selectOption('99')
  const otherWalletId = await selectHeaderWallet('USDC')
  const walletId = await selectHeaderWallet('USDT')
  assert.notEqual(walletId, otherWalletId)
  assert.equal(await gameCurrency.inputValue(), '99')
  assert.equal(launches.length, 7)
  await button('Real Play').click()
  await frame.getByText('/real').waitFor()
  assert.equal(launches.at(-1).currency_id, 99)
  assert.equal(launches.at(-1).wallet_currency_id, walletId)
  assert.equal(await page.locator('iframe').getAttribute('title'), 'Test game · Real Play · NGN')
  await selectHeaderWallet('USDC')
  await page.getByText('This session still uses USDT.', { exact: false }).waitFor()
  assert.equal(await gameCurrency.inputValue(), '99')
  assert.equal(await gameCurrency.isDisabled(), true)
  assert.equal(await button('Real Play').getAttribute('aria-pressed'), 'true')
  assert.equal(await button('Demo').isDisabled(), true)
  assert.equal(launches.length, 8)
  fixture.game.rgs = { has_demo: true, test_wallet: false }
  fixture.fail = true
  await page.reload()
  await page.getByText('Fixture unavailable').waitFor()
  assert.equal(await button('Real Play').isDisabled(), true)
  fixture.fail = false
  await button('Retry Demo').click()
  await frame.getByText('/demo').waitFor()
  fixture.redirect = true
  await page.reload()
  await button('Continue to Demo').waitFor()
  assert.equal(page.url(), url)
  assert.deepEqual(launches.slice(8).map(x => x.session_type), ['demo', 'demo', 'demo'])

  fixture.redirect = false
  fixture.game.rgs = { has_demo: true, test_wallet: true }
  await page.reload()
  await frame.getByText('/real').waitFor()
  assert.equal(await play.count(), 0)
  assert.equal(launches.at(-1).wallet_currency_id, otherWalletId)
  assert.equal(await button('Real Play').getAttribute('title'), 'Uses your wallet')
  assert.equal(await button('Real Play').getAttribute('aria-pressed'), 'true')
  assert.equal(await button('Demo').isEnabled(), true)
  assert.equal(launches.length, 12)
  await page.setViewportSize({ width: 390, height: 844 })
  await page.reload()
  await play.waitFor()
  assert.equal(launches.length, 12)
  assert.equal(await page.getByLabel('Test wallet').count(), 0)
  await gameCurrency.selectOption('99')
  assert.equal(await selectHeaderWallet('USDT'), walletId)
  await play.click()
  await frame.getByText('/real').waitFor()
  assert.equal(launches.at(-1).currency_id, 99)
  assert.equal(launches.at(-1).wallet_currency_id, walletId)
  assert.equal(await page.locator('iframe').getAttribute('title'), 'Test game · Real Play · NGN')
  await page.close()
  console.log('PASS guest Demo, signed-in desktop Real Play, explicit mobile launch, currency, provider limits and retry')
}

let browser
try {
  for (let i = 0; i < 80; i++) {
    if (await fetch(frontend + '/favicon.ico').catch(() => null)) break
    await delay(250)
  }

  const pageResponse = await fetch(frontend)
  assert.equal(pageResponse.status, 200)
  const html = await pageResponse.text()
  assert.match(html, /Search games/)
  assert.doesNotMatch(html, /Catalog routing fixture|__NUXT__|Online Casino Software Demo|TRACKING_INTERNAL_TOKEN/)
  assert.equal(pageResponse.headers.get('cache-control'), 'no-cache')
  const script = html.match(/src="(\/assets\/[^"]+\.js)"/)[1]
  const asset = await fetch(frontend + script, { headers: { 'Accept-Encoding': 'gzip' } })
  assert.match(asset.headers.get('cache-control'), /immutable/)
  assert.equal(asset.headers.get('content-encoding'), 'gzip')
  for (const path of ['/assets/missing.js', '/demo.html', '/sitemap.xml', '/.vite/manifest.json', '/api/player/me']) {
    assert.equal((await fetch(frontend + path)).status, 404)
  }
  for (const [path, heading] of [['categories', 'Categories'], ['publishers', 'Publishers'], ['promotions', 'Promotions']]) {
    const output = await fetch(frontend + '/' + path)
    assert.equal(output.status, 200)
    assert.ok((await output.text()).includes('>' + heading + '</h1>'))
  }
  browser = await chromium.launch({ executablePath: '/usr/bin/chromium', args: ['--disable-dev-shm-usage'] })
  await checkGameHistory(browser)
  const unavailable = await browser.newPage()
  await unavailable.route('**/*', route => {
    const url = new URL(route.request().url())
    return url.origin === frontend ? route.continue() : route.abort()
  })
  await unavailable.goto(frontend)
  await unavailable.getByRole('button', { name: 'Try again' }).waitFor({ timeout: 8000 })
  assert.equal(await unavailable.locator('#home-search').count(), 0)
  await unavailable.close()

  const restricted = await browser.newPage()
  const blockedPaths = []
  await restricted.route('**/*', route => {
    const req = route.request()
    const url = new URL(req.url())
    if (url.origin === api) {
      blockedPaths.push(url.pathname)
      return route.continue({ headers: { ...req.headers(), 'CF-IPCountry': 'CY' } })
    }
    return url.origin === frontend ? route.continue() : route.abort()
  })
  await restricted.goto(frontend)
  await restricted.getByText('Service unavailable in Cyprus').waitFor({ timeout: 8000 })
  assert.ok(blockedPaths.every(path => path === '/api/public/country-access'))
  assert.equal(await restricted.locator('#home-search').count(), 0)
  await restricted.close()

  const page = await browser.newPage({ viewport: { width: 390, height: 844 } })
  const errors = []
  page.on('pageerror', error => errors.push(error.name))
  const loaded = []
  const publicRequests = []
  page.on('request', req => {
    const url = new URL(req.url())
    loaded.push(url.pathname)
    if (url.pathname.startsWith('/api/public/')) publicRequests.push(url.pathname + url.search)
  })
  await page.route('**/*', route => {
    const origin = new URL(route.request().url()).origin
    return [frontend, api].includes(origin) ? route.continue() : route.abort()
  })
  await page.goto(frontend, { waitUntil: 'domcontentloaded' })
  const game = page.getByRole('link', { name: 'Play Catalog routing fixture' }).first()
  await game.waitFor({ timeout: 8000 })
  const timing = await page.evaluate(() => {
    const navigation = performance.getEntriesByType('navigation')[0]
    return { firstByteMs: Math.round(navigation.responseStart), gameVisibleByMs: Math.round(performance.now()) }
  })
  console.log('Local Chromium fixture', timing)
  assert.equal(loaded.filter(p => p === '/api/public/home').length, 1)
  assert.equal(loaded.filter(p => p === '/api/public/bootstrap').length, 1)
  assert.ok(publicRequests.includes('/api/public/bootstrap?scope=lobby'))
  assert.ok(!loaded.some(p => /WalletModal|usePlayerRealtime|PlayerBalance/.test(p)))
  assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
  const nav = page.getByRole('navigation', { name: 'Mobile bottom navigation' })
  const homeButton = nav.getByRole('link', { name: 'Home' })
  const promotions = nav.getByRole('link', { name: 'Promotions' })
  const menu = nav.getByRole('button', { name: 'Menu' })
  const homeBox = await homeButton.boundingBox()
  const promoBox = await promotions.boundingBox()
  assert.ok(homeBox.x + homeBox.width < promoBox.x)
  assert.ok(homeBox.y + homeBox.height < page.viewportSize().height)
  assert.ok(await nav.evaluate(el => !el.contains(document.elementFromPoint(innerWidth / 3, innerHeight - 32))))
  await menu.click()
  await nav.getByRole('link', { name: 'Publishers' }).waitFor({ timeout: 3000 })
  await page.keyboard.press('Escape')
  assert.equal(await menu.getAttribute('aria-expanded'), 'false')
  await promotions.click()
  await page.waitForURL('**/promotions')
  const categories = nav.getByRole('link', { name: 'Categories' })
  for (let i = 0; i < 2; i++) {
    await categories.click()
    await page.getByRole('main').getByText('Synthetic catalog', { exact: true }).waitFor({ timeout: 8000 })
    await promotions.click()
    await page.waitForURL('**/promotions')
  }
  assert.equal(publicRequests.filter(p => p === '/api/public/categories?per_page=12').length, 1)
  assert.equal(publicRequests.filter(p => p === '/api/public/bonuses?per_page=100').length, 1)
  // Simulate the demo intro and carousel above the search field.
  const intro = await page.addStyleTag({ content: '#home-search { margin-top: 100vh }' })
  await nav.getByRole('button', { name: 'Search games' }).click()
  await page.waitForSelector('#home-search:focus', { timeout: 3000 })
  await page.waitForFunction(() => {
    const field = document.activeElement.getBoundingClientRect()
    return field.top > 0 && field.bottom < innerHeight - 60
  }, null, { timeout: 3000 })
  await intro.evaluate(el => el.remove())
  await page.setViewportSize({ width: 1024, height: 844 })
  assert.equal(await nav.isVisible(), false)
  await page.setViewportSize({ width: 390, height: 844 })
  await page.locator('#home-search').fill('routing')
  await page.getByText('Search Results', { exact: true }).waitFor({ timeout: 8000 })
  await game.click({ timeout: 8000 })
  await page.waitForURL('**/games/routing-fixture')
  await page.getByRole('heading', { name: 'Catalog routing fixture' }).waitFor({ timeout: 8000 })
  await page.setViewportSize({ width: 412, height: 823 })
  publicRequests.length = 0
  await page.reload({ waitUntil: 'networkidle' })
  await page.getByText('Catalog routing fixture', { exact: true }).first().waitFor({ timeout: 8000 })
  assert.deepEqual(publicRequests, [
    '/api/public/country-access', '/api/public/bootstrap?scope=site', '/api/public/games/routing-fixture',
  ])
  const footer = page.waitForResponse(r => r.url().includes('/api/public/footer?locale=en'), { timeout: 5000 })
  await page.evaluate(() => scrollTo(0, document.body.scrollHeight))
  assert.equal((await footer).status(), 200)
  await homeButton.click()
  await game.waitFor({ timeout: 8000 })
  assert.ok(publicRequests.includes('/api/public/bootstrap?scope=lobby'))
  assert.equal(publicRequests.filter(p => p === '/api/public/home').length, 1)
  console.log('PASS three direct game reads, deferred footer, lobby navigation and cached listings')
  for (const [path, text] of [['/categories', 'Synthetic catalog'], ['/publishers', 'Synthetic'], ['/categories/synthetic', 'Synthetic catalog'], ['/publishers/studio', 'Synthetic']]) {
    await page.goto(frontend + path)
    await page.getByRole('main').getByText(text, { exact: true }).first().waitFor({ timeout: 8000 })
  }
  assert.equal((await fetch(frontend + '/account/favorites')).status, 200)
  await page.goto(frontend + '/account/bets')
  await page.waitForURL('**/login?**', { timeout: 8000 })
  assert.equal(new URL(page.url()).searchParams.get('redirect'), '/account/bets')
  await page.locator('#auth-identifier').waitFor({ timeout: 8000 })
  assert.deepEqual(errors, [])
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
    await checkCurrencyWallets(dashboard)
    const headers = { Authorization: 'Bearer ' + token, Accept: 'application/json' }
    await dashboard.goto(admin + '/settings/appearance', { waitUntil: 'networkidle' })
    assert.equal(await dashboard.getByLabel('Default theme').inputValue(), 'auto')
    const palettes = dashboard.getByRole('group', { name: 'Edit palette' })
    await palettes.getByRole('button', { name: 'Light' }).click()
    const accent = dashboard.getByLabel('Primary button', { exact: true })
    await accent.fill('#xyz')
    const saveThemes = dashboard.getByRole('button', { name: 'Save themes' })
    assert.equal(await saveThemes.isDisabled(), true)
    await dashboard.getByRole('button', { name: 'Reset light palette' }).click()
    assert.equal(await accent.inputValue(), '#047857')
    await accent.fill('#5b21b6')
    await palettes.getByRole('button', { name: 'Dark' }).click()
    assert.equal(await accent.inputValue(), '#10b981')
    await saveThemes.click()
    await dashboard.getByText('Player themes saved.').waitFor({ timeout: 8000 })
    await dashboard.reload({ waitUntil: 'networkidle' })
    await palettes.getByRole('button', { name: 'Light' }).click()
    assert.equal(await accent.inputValue(), '#5b21b6')
    const guest = await browser.newPage({ colorScheme: 'light', viewport: { width: 375, height: 812 } })
    await guest.goto(frontend)
    await guest.locator('#home-search').waitFor({ timeout: 8000 })
    assert.equal(await guest.locator('html').getAttribute('data-theme'), 'light')
    assert.equal(await guest.locator('body').evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(241, 245, 249)')
    const register = guest.locator('header a[href="/register"]')
    assert.deepEqual(await register.evaluate(el => [getComputedStyle(el).backgroundColor, getComputedStyle(el).color]), ['rgb(91, 33, 182)', 'rgb(255, 255, 255)'])
    await guest.emulateMedia({ colorScheme: 'dark' })
    await guest.locator('html[data-theme=dark]').waitFor({ timeout: 8000 })
    assert.equal(await guest.locator('body').evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(2, 6, 23)')
    await guest.close()
    console.log('PASS admin palette validation, reset, save and automatic guest theme')
    await dashboard.goto(admin + '/settings/maintenance', { waitUntil: 'networkidle' })
    const notice = await browser.newPage({ viewport: { width: 375, height: 812 } })
    const saveMode = async mode => {
      await dashboard.locator('input[name=mode][value=' + mode + ']').check()
      const saved = dashboard.waitForResponse(r => r.url().endsWith('/api/admin/settings/maintenance') && r.request().method() === 'PUT')
      await dashboard.getByRole('button', { name: 'Save site status' }).click()
      assert.equal((await saved).status(), 200)
      await dashboard.getByText('Site status saved.').waitFor()
    }
    await dashboard.locator('input[value=coming_soon]').check()
    await dashboard.getByLabel('Headline', { exact: true }).fill('Opening shortly')
    await dashboard.getByLabel('Message', { exact: true }).fill('<b>See you soon</b>')
    await saveMode('coming_soon')
    await notice.goto(frontend + '/games/routing-fixture')
    await notice.getByText('<b>See you soon</b>', { exact: true }).waitFor({ timeout: 8000 })
    assert.equal(await notice.locator('iframe, #home-search, main b').count(), 0)
    assert.equal((await fetch(api + '/api/public/sessions', { method: 'POST' })).status, 503)
    assert.equal((await fetch(api + '/api/player/auth/start', { method: 'POST' })).status, 503)
    assert.equal((await fetch(api + '/api/public/home')).status, 503)
    await saveMode('maintenance')
    await notice.goto(frontend)
    await notice.getByRole('button', { name: 'Try again' }).waitFor({ timeout: 8000 })
    await saveMode('open')
    await notice.getByRole('button', { name: 'Try again' }).click()
    await notice.locator('#home-search').waitFor({ timeout: 8000 })
    await notice.close()
    console.log('PASS admin switches player access, safe notice on deep links and lobby recovery')
    const settings = api + '/api/admin/settings/general'
    const before = await fetch(settings, { headers })
    assert.equal(before.status, 200)
    const changed = await fetch(settings, { method: 'PUT', headers: { ...headers, 'Content-Type': 'application/json' }, body: JSON.stringify({ horizontal_logo_url: '/Release.png' }) })
    assert.equal(changed.status, 200)
    assert.equal((await changed.json()).data.horizontal_logo_url, '/Release.png')
    await dashboard.goto(admin + '/providers', { waitUntil: 'networkidle' })
    const providers = dashboard.getByRole('main')
    await providers.getByText('0 of 8 enabled', { exact: true }).waitFor({ timeout: 10000 })
    const rgs = providers.getByRole('link', { name: 'Tsada RGS catalog', exact: true })
    assert.equal(await rgs.getAttribute('href'), '/providers/tsada-rgs')
    const cards = providers.getByRole('listitem').getByRole('link')
    assert.equal(await cards.count(), 8)
    assert.equal(await cards.getByText('Disabled', { exact: true }).count(), 8)
    for (const [group, names] of Object.entries({
      Games: ['Slotegrator'], 'Game catalog': ['GamingDBX'], Payments: ['CPAY', 'Dummy'],
      Authentication: ['Facebook OAuth', 'Google OAuth'], Email: ['Resend'], Tracking: ['Google Tag'],
    })) {
      const section = providers.getByRole('heading', { name: group, exact: true }).locator('..')
      const links = section.getByRole('list').getByRole('link')
      assert.equal(await links.count(), names.length)
      for (const name of names) {
        const card = links.filter({ has: dashboard.getByText(name, { exact: true }) })
        assert.match(await card.getAttribute('href'), /^\/providers\/\d+$/)
        assert.ok(await card.locator('img').evaluateAll(images => images.length > 0 && images.every(img => img.naturalWidth > 0)))
      }
    }
    console.log('PASS admin shows all eight disabled provider cards by type')
    await rgs.click()
    await dashboard.getByRole('heading', { name: 'Sandbox connection required' }).waitFor({ timeout: 8000 })
    await dashboard.getByRole('link', { name: '← Providers', exact: true }).click()
    await cards.filter({ hasText: 'GamingDBX' }).click()
    const saveProvider = dashboard.getByRole('button', { name: 'Save provider' })
    const testProvider = dashboard.getByRole('button', { name: 'Test connection' })
    const keyField = dashboard.getByLabel('API key', { exact: true })
    await keyField.waitFor({ timeout: 10000 })
    assert.ok(await testProvider.isDisabled())
    await dashboard.getByLabel('Timeout (seconds)').fill('121')
    await saveProvider.click()
    await dashboard.getByText('Timeout must be between 1 and 120 seconds.').waitFor({ timeout: 8000 })
    await dashboard.getByLabel('Timeout (seconds)').fill('14')
    await keyField.fill('synthetic-browser-fixture')
    await saveProvider.click()
    await dashboard.getByText('API key saved', { exact: true }).waitFor({ timeout: 8000 })
    assert.equal(await keyField.inputValue(), '')
    await dashboard.reload({ waitUntil: 'networkidle' })
    await dashboard.getByText('API key saved', { exact: true }).waitFor({ timeout: 8000 })
    assert.equal(await keyField.inputValue(), '')
    assert.equal(await dashboard.getByLabel('Timeout (seconds)').inputValue(), '14')
    assert.ok(await testProvider.isEnabled())
    await saveProvider.click()
    await dashboard.getByText('Provider updated successfully.').waitFor({ timeout: 8000 })
    console.log('PASS GamingDBX validation, saved credential, reload and blank-key update')
    for (const [name, field, identity] of [
      ['Slotegrator', 'Merchant Key', 'Merchant ID'],
      ['CPAY', 'Private Key', 'Public Key'],
      ['Google OAuth', 'Client Secret', 'Client ID'],
      ['Facebook OAuth', 'Client Secret', 'Client ID'],
      ['Resend', 'API Key', null],
    ]) {
      await dashboard.goto(admin + '/providers', { waitUntil: 'networkidle' })
      await cards.filter({ has: dashboard.getByText(name, { exact: true }) }).click()
      if (identity) await dashboard.getByLabel(identity, { exact: true }).fill('test-id')
      const secret = dashboard.getByLabel(field, { exact: true })
      await secret.fill('synthetic-browser-credential-fixture')
      await saveProvider.click()
      await dashboard.getByText('Credentials saved', { exact: true }).waitFor({ timeout: 8000 })
      assert.equal(await secret.inputValue(), '')
      await dashboard.reload({ waitUntil: 'networkidle' })
      await dashboard.getByText('Credentials saved', { exact: true }).waitFor({ timeout: 8000 })
      assert.equal(await secret.inputValue(), '')
      console.log('PASS ' + name + ' credential saved and hidden after reload')
    }
    await dashboard.goto(admin + '/settings/updates', { waitUntil: 'networkidle' })
    await dashboard.getByText('Dashboard updates are disabled on this installation.').waitFor({ timeout: 10000 })
    assert.equal(await dashboard.getByText('Check for updates').count(), 0)
    console.log('PASS admin browser login, settings update and disabled updater')
    // Exercise channel selection without giving the browser test control of a host daemon.
    const changes = []
    const state = {
      current: 'v0.3.0-rc.2', owner: true, phase: 'current', channel: 'stable',
      can_change_channel: true, available: false, compatible: false, history: [],
    }
    await dashboard.route(api + '/api/admin/settings/updates**', async route => {
      const req = route.request()
      if (req.method() === 'POST') {
        changes.push([new URL(req.url()).pathname, req.postDataJSON()])
        state.channel = req.postDataJSON().channel
        state.available = state.compatible = state.channel === 'preview'
        state.release = state.available ? { version: 'v0.3.0-rc.3', verified: true } : null
      }
      await route.fulfill({ json: { data: state }, headers: { 'Access-Control-Allow-Origin': admin } })
    })
    await dashboard.reload({ waitUntil: 'networkidle' })
    const channel = dashboard.getByLabel('Update channel', { exact: true })
    assert.equal(await channel.inputValue(), 'stable')
    await channel.selectOption('preview')
    await dashboard.getByText('v0.3.0-rc.2 → v0.3.0-rc.3').waitFor({ timeout: 8000 })
    assert.equal(await channel.inputValue(), 'preview')
    await channel.selectOption('stable')
    await dashboard.getByText('No newer release found on Stable.').waitFor({ timeout: 8000 })
    assert.deepEqual(changes, ['preview', 'stable'].map(value => ['/api/admin/settings/updates/set_channel', { channel: value }]))
    console.log('PASS dashboard channel selection and preview visibility with simulated host')

    const second = await fetch(api + '/api/admin/login', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email: 'admin@example.test', password: process.env.TEST_ADMIN_PASSWORD, device_name: 'Other browser' }),
    })
    assert.equal(second.status, 200)
    const other = (await second.json()).data.token
    await dashboard.goto(admin + '/settings/security', { waitUntil: 'networkidle' })
    await dashboard.getByText('Other browser', { exact: true }).waitFor({ timeout: 8000 })
    await dashboard.getByRole('button', { name: 'End other sessions' }).click()
    await dashboard.getByText('Other browser', { exact: true }).waitFor({ state: 'detached', timeout: 8000 })
    assert.equal((await fetch(api + '/api/admin/me', { headers: { Authorization: 'Bearer ' + other } })).status, 401)
    await checkLogout(dashboard, 'admin', token)
    await dashboard.close()
  }
  // Authenticated player visits affect the dashboard's initial presence count.
  await checkDesktopGame(browser)
  {
    const player = await browser.newPage()
    const paymentUrl = api + '/api/public/bootstrap?scope=payments'
    let paymentReads = 0
    player.on('request', req => { if (req.url() === paymentUrl) paymentReads++ })
    await player.route('**/*', route => [frontend, api].includes(new URL(route.request().url()).origin) ? route.continue() : route.abort())
    await player.goto(frontend)
    await player.evaluate(token => localStorage.setItem('tsada.token', token), process.env.TEST_PLAYER_TOKEN)
    await player.goto(frontend + '/account', { waitUntil: 'networkidle' })
    const themes = player.getByRole('radiogroup', { name: 'Theme' })
    const radio = name => themes.getByRole('radio', { name })
    assert.equal(await radio('Auto').isChecked(), true)
    await player.emulateMedia({ colorScheme: 'light' })
    await themes.getByText('Dark', { exact: true }).click()
    await player.locator('html[data-theme=dark]').waitFor({ timeout: 8000 })
    await player.reload({ waitUntil: 'networkidle' })
    assert.equal(await radio('Dark').isChecked(), true)
    assert.equal(await player.locator('html').getAttribute('data-theme'), 'dark')
    await player.setViewportSize({ width: 360, height: 780 })
    await themes.getByText('Light', { exact: true }).click()
    await player.emulateMedia({ colorScheme: 'dark' })
    assert.equal(await player.locator('html').getAttribute('data-theme'), 'light')
    assert.equal(await themes.evaluate(el => el.scrollWidth <= el.clientWidth), true)
    await themes.getByText('Auto', { exact: true }).click()
    await player.locator('html[data-theme=dark]').waitFor({ timeout: 8000 })
    await player.setViewportSize({ width: 1280, height: 800 })
    console.log('PASS profile theme switching, persistence and return to Auto')
    assert.equal(paymentReads, 0)
    const providers = player.waitForResponse(r => r.url() === paymentUrl, { timeout: 8000 })
    await player.getByRole('button', { name: 'Wallet', exact: true }).click({ timeout: 8000 })
    assert.equal((await providers).status(), 200)
    assert.equal(paymentReads, 1)
    await player.getByText('Choose payment method').waitFor({ timeout: 8000 })
    await player.getByRole('button', { name: 'Close Wallet' }).last().click()
    await checkLogout(player, 'player', process.env.TEST_PLAYER_TOKEN)
    console.log('PASS player and admin session lists, remote revocation and server logout in Chromium')
  }
  console.log('PASS static pages, cache policy, country restriction, mobile search, deep links and preflight')
} finally {
  await browser?.close()
}
