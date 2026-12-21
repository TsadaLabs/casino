<script setup lang="ts">
import AppFooter from '~/components/admin/AppFooter.vue'
import AppHeader from '~/components/admin/AppHeader.vue'
import AppSidebar from '~/components/admin/AppSidebar.vue'

const route = useRoute()
const { user, isAuthenticated, logout } = useAdminAuth()

const menuItems = [
  { label: 'Dashboard', to: '/' },
  { label: 'Players', to: '/players' },
  { label: 'Transactions', to: '/transactions' },
  { label: 'Withdrawals', to: '/withdrawals' },
  { label: 'Games', to: '/games' },
  { label: 'Automations', to: '/automations/events' },
  { label: 'Loyalty', to: '/loyalty/ranks' },
  { label: 'Bets', to: '/bets' },
  { label: 'Bonuses', to: '/bonuses' },
  { label: 'Banners', to: '/banners' },
  { label: 'Providers', to: '/providers' },
  { label: 'Settings', to: '/settings' },
]

const activeLabel = computed(() => {
  if (route.path === '/') {
    return 'Dashboard'
  }

  if (route.path.startsWith('/settings')) {
    return 'Settings'
  }

  if (route.path.startsWith('/players')) {
    return 'Players'
  }

  if (route.path.startsWith('/transactions')) {
    return 'Transactions'
  }

  if (route.path.startsWith('/withdrawals')) {
    return 'Withdrawals'
  }

  if (route.path.startsWith('/providers')) {
    return 'Providers'
  }

  if (route.path.startsWith('/games')) {
    return 'Games'
  }

  if (route.path.startsWith('/bonuses')) {
    return 'Bonuses'
  }

  if (route.path.startsWith('/banners')) {
    return 'Banners'
  }

  if (route.path.startsWith('/bets')) {
    return 'Bets'
  }

  if (route.path.startsWith('/automations')) {
    return 'Automations'
  }

  if (route.path.startsWith('/loyalty')) {
    return 'Loyalty'
  }

  return ''
})

const handleLogout = async () => {
  const pending = logout()
  await navigateTo('/login')
  await pending
}
</script>

<template>
  <ClientOnly>
    <div v-if="isAuthenticated" class="flex h-screen flex-col bg-zinc-950 text-zinc-100">
      <AppHeader
        :user-name="user?.email"
        :user-email="user?.email"
        @logout="handleLogout"
      />

      <div class="flex flex-1 overflow-hidden">
        <AppSidebar :menu-items="menuItems" :active-label="activeLabel" />

        <main class="flex-1 overflow-y-auto bg-zinc-950 p-6 sm:p-8">
          <slot />
        </main>
      </div>

      <AppFooter />
    </div>
  </ClientOnly>
</template>
