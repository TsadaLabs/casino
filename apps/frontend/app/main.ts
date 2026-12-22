import { createApp, watch } from 'vue'
import { createWebHistory } from 'vue-router'
import { ofetch } from 'ofetch'
import App from './app.vue'
import { playerRouter } from './router'
import { config } from './config'
import { bootstrap, useBootstrap } from './composables/useBootstrap'
import { home } from './composables/useCasinoState'
import { usePlayerAuth } from './composables/usePlayerAuth'
import { usePlayerWallets } from './composables/usePlayerWallets'
import { useCountryBlocking } from './composables/useCountryBlocking'
import { demoHead, demoTitle, isTsadaDemo } from '../shared/tsadaDemo'
import './assets/css/main.css'

type CountryAccess = {
  is_allowed: boolean
  country_code?: string
  incident_id?: string
  error_description?: string
  branding?: { name?: string; square_logo_url?: string }
}

async function checkAccess() {
  const { block, blockFromError } = useCountryBlocking()
  try {
    const { data } = await ofetch<{ data: CountryAccess }>('/api/public/country-access', {
      baseURL: config.apiBaseUrl, retry: 0, cache: 'no-store', timeout: 8000,
    })
    if (data.is_allowed === true) return true
    if (data.is_allowed !== false) throw new Error('Missing country decision')
    block({
      incidentId: data.incident_id, countryCode: data.country_code,
      message: data.error_description, brandName: data.branding?.name,
      squareLogoUrl: data.branding?.square_logo_url,
    })
  } catch (error) {
    if (!blockFromError(error)) throw error
  }
  return false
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

async function start() {
  const demo = isTsadaDemo(location.hostname)
  const app = createApp(App).provide('showDemo', demo)
  if (!await checkAccess()) {
    app.mount(root)
    root.inert = false
    return
  }

  const { restoreSession } = usePlayerAuth()
  const isCallback = /^\/auth\/oauth\/callback\/?$/i.test(location.pathname)
  void home.start()
  void bootstrap.start().then(() => {
    const { googleTagId } = useBootstrap()
    const id = googleTagId.value
    if (id && !isCallback) {
      void import('./utils/trackingBootstrap').then(m => m.startGoogleTag(id))
    }
  })
  if (config.trackingEnabled && !isCallback) {
    const url = new URL(location.href)
    void import('./utils/trackingBootstrap').then(m => m.recordVisit(url)).catch(() => {})
  }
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
}

start().catch(() => {
  root.inert = false
  root.innerHTML = '<main class="p-6" role="alert">Service unavailable. <button class="underline">Try again</button></main>'
  root.querySelector('button')!.onclick = () => location.reload()
})
