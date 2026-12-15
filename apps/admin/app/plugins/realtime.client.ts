import { watch } from 'vue'

export default defineNuxtPlugin(async () => {
  const auth = useAdminAuth()
  const realtime = useAdminRealtime()

  await auth.validateSession()

  watch(auth.token, (token) => {
    if (token) {
      realtime.connectAuthenticated(token)
    } else {
      realtime.disconnect()
    }
  }, { immediate: true })
})
