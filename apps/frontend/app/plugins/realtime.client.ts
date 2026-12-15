import { watch } from 'vue'

export default defineNuxtPlugin(async () => {
  const auth = usePlayerAuth()
  const realtime = usePlayerRealtime()
  const { clearWallets } = usePlayerWallets()

  await auth.restoreSession()

  watch(auth.token, (token, previous) => {
    if (previous) {
      clearWallets()
    }

    if (token) {
      realtime.connectAuthenticated(token)
    } else {
      realtime.connectPublic()
    }
  }, { immediate: true, flush: 'sync' })

  if (import.meta.client) {
    const disconnectOnExit = () => {
      realtime.disconnect()
    }

    window.addEventListener('beforeunload', disconnectOnExit)
    window.addEventListener('pagehide', disconnectOnExit)
  }
})
