<script setup lang="ts">
const route = useRoute()

const settingsMenu = [
  { label: 'General', to: '/settings' },
  { label: 'Branding', to: '/settings/branding' },
  { label: 'Appearance', to: '/settings/appearance' },
  { label: 'Maintenance', to: '/settings/maintenance' },
  { label: 'Email', to: '/settings/email' },
  { label: 'Security', to: '/settings/security' },
  { label: 'Updates', to: '/settings/updates' },
  { label: 'Currencies', to: '/settings/currencies' },
  { label: 'Countries', to: '/settings/countries' },
  { label: 'Languages', to: '/settings/languages' },
  { label: 'Exchange Rates', to: '/settings/exchange-rates' },
  { label: 'Withdrawals', to: '/settings/withdrawals' },
  { label: 'Lobby', to: '/settings/lobby' },
  { label: 'Games', to: '/settings/games' },
  { label: 'Footer', to: '/settings/footer' },
]

const isMenuActive = (to: string) => {
  if (to === '/settings') {
    return route.path === '/settings'
  }

  return route.path.startsWith(to)
}
</script>

<template>
  <section class="space-y-6">
    <div>
      <h1 class="text-2xl font-bold tracking-tight text-white">Settings</h1>
      <p class="mt-1 text-sm text-zinc-400">Manage your casino platform settings and preferences.</p>
    </div>

    <nav class="flex flex-wrap gap-2 rounded-xl border border-zinc-800 bg-zinc-900 p-3">
      <NuxtLink
        v-for="item in settingsMenu"
        :key="item.to"
        :to="item.to"
        :class="[
          'rounded-md px-3 py-2 text-sm font-medium transition-colors',
          isMenuActive(item.to)
            ? 'bg-amber-500 text-white'
            : 'text-zinc-300 hover:bg-zinc-800 hover:text-white',
        ]"
      >
        {{ item.label }}
      </NuxtLink>
    </nav>

    <slot />
  </section>
</template>
