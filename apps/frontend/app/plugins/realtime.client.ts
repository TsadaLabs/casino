import { watch } from 'vue'

export default defineNuxtPlugin(() => {
  const auth = usePlayerAuth()
  const realtime = usePlayerRealtime()

  auth.initializeFromStorage()

  const syncConnection = () => {
    const token = auth.token.value

    if (typeof token === 'string' && token.length > 0) {
      realtime.connectAuthenticated(token)
      return
    }

    realtime.connectPublic()
  }

  syncConnection()

  watch(auth.token, () => {
    syncConnection()
  })

  if (import.meta.client) {
    const disconnectOnExit = () => {
      realtime.disconnect()
    }

    window.addEventListener('beforeunload', disconnectOnExit)
    window.addEventListener('pagehide', disconnectOnExit)
  }
})
