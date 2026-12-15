export default defineNuxtRouteMiddleware(async (to) => {
  if (import.meta.server) {
    return
  }

  const { validateSession, isAuthenticated } = useAdminAuth()
  const guestRoute = to.path === '/login' || to.path === '/register'

  if (!guestRoute && !useNuxtApp().isHydrating && isAuthenticated.value) {
    await validateSession()
  }

  if (!isAuthenticated.value && !guestRoute) {
    return navigateTo('/login')
  }

  if (isAuthenticated.value && guestRoute) {
    return navigateTo('/')
  }
})
