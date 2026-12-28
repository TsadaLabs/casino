import { createApp, watch } from 'vue'
import { createWebHistory } from 'vue-router'
import { ofetch } from 'ofetch'
import App from './app.vue'
import type { SiteNotice } from './components/casino/SiteNotice.vue'
import { playerRouter } from './router'
import { config } from './config'
import { bootstrap } from './composables/useBootstrap'
import { loadingPublicData } from './composables/usePublicData'
import { recordVisit, startGoogleTag } from './utils/trackingBootstrap'
import { usePlayerAuth } from './composables/usePlayerAuth'
import { usePlayerWallets } from './composables/usePlayerWallets'
import { useCountryBlocking } from './composables/useCountryBlocking'
import { demoHead, demoTitle, isTsadaDemo } from '../shared/tsadaDemo'
import { configureAppearance, selectThemeProfile, type Appearance } from './composables/useAppearance'
import './assets/css/main.css'

type CountryAccess = {
  is_allowed: boolean
  maintenance?: SiteNotice
  appearance?: Appearance
  country_code?: string
  incident_id?: string
  error_description?: string
  branding?: { name?: string; square_logo_url?: string }
}

async function readAccess() {
  const { data } = await ofetch<{ data: CountryAccess }>('/api/public/country-access', {
    baseURL: config.apiBaseUrl, retry: 0, cache: 'no-store', timeout: 8000,
  })
  configureAppearance(data.appearance)
  return data
}

// Recheck long-lived tabs without starting a router or a player session on the notice.
function monitorAccess(page?: SiteNotice) {
  let pending = false
  async function refresh() {
    if (document.hidden || pending) return
    pending = true
    try {
      const data = await readAccess()
      if (data.is_allowed === false || JSON.stringify(data.maintenance) !== JSON.stringify(page)) {
        location.reload()
      }
    } catch {
      // A transient connection error must not reopen a paused lobby.
    } finally {
      pending = false
    }
  }
  window.setInterval(refresh, 60000)
  window.addEventListener('pageshow', event => { if (event.persisted) void refresh() })
}

async function checkAccess() {
  const { block, blockFromError } = useCountryBlocking()
  try {
    const data = await readAccess()
    if (data.is_allowed === true) return data
    if (data.is_allowed !== false) throw new Error('Missing country decision')
    block({
      incidentId: data.incident_id, countryCode: data.country_code,
      message: data.error_description, brandName: data.branding?.name,
      squareLogoUrl: data.branding?.square_logo_url,
    })
  } catch (error) {
    if (!blockFromError(error)) throw error
  }
  return null
}

function startRealtime() {
  const { token } = usePlayerAuth()
  const { clearWallets } = usePlayerWallets()
  let active = true
  let disconnect: (() => void) | undefined
  async function connect() {
    if (!token.value) return
    const session = token.value
    const { connectPlayer } = await import('./composables/usePlayerRealtime')
    if (!active || token.value !== session || disconnect) return
    disconnect = connectPlayer(session)
  }
  watch(token, (_, previous) => {
    if (previous) {
      disconnect?.()
      disconnect = undefined
      clearWallets()
    }
    void connect()
  }, { immediate: true, flush: 'sync' })
  window.addEventListener('pagehide', () => {
    active = false
    disconnect?.()
    disconnect = undefined
  })
  window.addEventListener('pageshow', event => {
    if (event.persisted) {
      active = true
      void connect()
    }
  })
}

const root = document.getElementById('app')!

// Send once after the first page settles, or on an early exit / slow connection.
function deferVisit(landing: URL) {
  let sent = false
  function send() {
    if (sent) return
    sent = true
    clearTimeout(deadline)
    window.removeEventListener('pagehide', send)
    if (!useCountryBlocking().isBlocked.value) void recordVisit(landing).catch(() => {})
  }
  const deadline = setTimeout(send, 2000)
  window.addEventListener('pagehide', send, { once: true })
  const afterPaint = () => requestAnimationFrame(() => setTimeout(send, 0))
  if (loadingPublicData.value) {
    watch(loadingPublicData, afterPaint, { once: true, flush: 'post' })
  } else {
    afterPaint()
  }
}

async function start() {
  const demo = isTsadaDemo(location.hostname)
  const app = createApp(App).provide('showDemo', demo)
  const access = await checkAccess()
  if (!access) {
    app.mount(root)
    root.inert = false
    return
  }

  if (access.maintenance) {
    const { default: Notice } = await import('./components/casino/SiteNotice.vue')
    document.head.querySelectorAll('[data-page]').forEach(tag => tag.remove())
    createApp(Notice, { page: access.maintenance }).mount(root)
    root.inert = false
    monitorAccess(access.maintenance)
    return
  }
  monitorAccess()
  const { restoreSession, player } = usePlayerAuth()
  watch(() => player.value?.id, selectThemeProfile, { immediate: true, flush: 'sync' })
  const isCallback = /^\/auth\/oauth\/callback\/?$/i.test(location.pathname)
  void bootstrap.start().then(() => {
    const id = bootstrap.data.value?.data?.tracking?.google_tag_id?.trim()
    if (id && !isCallback) {
      startGoogleTag(id)
    }
  })
  const visit = config.trackingEnabled && !isCallback ? new URL(location.href) : null
  await restoreSession()
  const router = playerRouter(createWebHistory())
  router.afterEach((to, _from, failure) => {
    if (failure) return
    document.head.querySelectorAll('[data-page]').forEach(tag => tag.remove())
    const showDemo = demo && to.path === '/'
    document.title = showDemo ? demoTitle : String(to.meta.title ?? 'Casino')
    if (showDemo) document.head.insertAdjacentHTML('beforeend', demoHead)
  })
  app.use(router)
  await router.isReady()
  app.mount(root)
  root.inert = false
  startRealtime()
  if (visit) deferVisit(visit)
}

start().catch(() => {
  root.inert = false
  root.innerHTML = '<main class="p-6" role="alert">Service unavailable. <button class="underline">Try again</button></main>'
  root.querySelector('button')!.onclick = () => location.reload()
})
