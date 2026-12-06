export default defineNuxtRouteMiddleware((to) => {
  if (import.meta.server) {
    return
  }

  const { initializeFromStorage, isAuthenticated } = useAdminAuth()
  const publicGuestRoutes = new Set(['/login', '/register'])

  initializeFromStorage()

  if (!isAuthenticated.value && !publicGuestRoutes.has(to.path)) {
    return navigateTo('/login')
  }

  if (isAuthenticated.value && publicGuestRoutes.has(to.path)) {
    return navigateTo('/')
  }
})
