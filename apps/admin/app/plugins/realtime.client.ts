import { watch } from 'vue'

export default defineNuxtPlugin(() => {
  const auth = useAdminAuth()
  const realtime = useAdminRealtime()

  auth.initializeFromStorage()

  const syncConnection = () => {
    const token = auth.token.value

    if (typeof token === 'string' && token.length > 0) {
      realtime.connectAuthenticated(token)
      return
    }

    realtime.disconnect()
  }

  syncConnection()

  watch(auth.token, () => {
    syncConnection()
  })
})
