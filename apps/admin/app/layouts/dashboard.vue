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

const changeSection = (event: Event) => navigateTo((event.target as HTMLSelectElement).value)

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

      <div class="flex flex-1 flex-col overflow-hidden md:flex-row">
        <nav class="border-b border-zinc-800 bg-zinc-900 px-4 py-2 md:hidden">
          <select
            aria-label="Admin section"
            :value="route.path"
            class="w-full rounded-lg border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-amber-400"
            @change="changeSection"
          >
            <option v-if="!menuItems.some(item => item.to === route.path)" :value="route.path" disabled>
              {{ activeLabel || 'Select section' }}
            </option>
            <option v-for="item in menuItems" :key="item.to" :value="item.to">{{ item.label }}</option>
          </select>
        </nav>
        <AppSidebar class="max-md:hidden md:overflow-y-auto md:scheme-dark" :menu-items="menuItems" :active-label="activeLabel" />

        <main class="flex-1 overflow-y-auto bg-zinc-950 p-6 sm:p-8">
          <slot />
        </main>
      </div>

      <AppFooter />
    </div>
  </ClientOnly>
</template>
