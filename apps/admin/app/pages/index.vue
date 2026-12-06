<script setup lang="ts">
import DashboardRecentActivity from '~/components/admin/DashboardRecentActivity.vue'
import DashboardStatCard from '~/components/admin/DashboardStatCard.vue'
import DashboardTopGames from '~/components/admin/DashboardTopGames.vue'
import { useAdminDashboardPresence } from '~/composables/useAdminDashboardPresence'
import { useAdminDashboardRecentEvents } from '~/composables/useAdminDashboardRecentEvents'

definePageMeta({
  layout: 'dashboard',
})

const presence = useAdminDashboardPresence()
const recentEvents = useAdminDashboardRecentEvents()
const recentActivities = recentEvents.activities

const stats = computed(() => [
  {
    title: 'Total Revenue',
    value: '$1,245,678',
    change: '+12.5%',
    trend: 'up' as const,
    icon: '$',
  },
  {
    title: 'Active Presence',
    value: `Players ${presence.stats.value.active_players.toLocaleString()}`,
    change: 'live',
    trend: 'up' as const,
    icon: '👥',
    contextLabel: 'realtime',
    showTrendArrow: false,
  },
  {
    title: 'Games Played',
    value: '89,234',
    change: '+23.1%',
    trend: 'up' as const,
    icon: '🎮',
  },
])

const games = [
  { name: 'Mega Slots', revenue: '$45,678', plays: '12,543' },
  { name: 'Blackjack Pro', revenue: '$38,234', plays: '8,721' },
  { name: 'Roulette Royal', revenue: '$32,567', plays: '6,432' },
  { name: 'Poker Master', revenue: '$28,901', plays: '5,234' },
  { name: 'Lucky Wheel', revenue: '$24,456', plays: '9,876' },
]

onMounted(async () => {
  presence.subscribe()
  await recentEvents.start()
})

onBeforeUnmount(() => {
  presence.unsubscribe()
  recentEvents.stop()
})
</script>

<template>
  <section class="space-y-6">
    <div>
      <h1 class="text-2xl font-bold tracking-tight text-white">Dashboard Overview</h1>
      <p class="mt-1 text-sm text-zinc-400">Welcome back! Here's what's happening today.</p>
    </div>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
      <DashboardStatCard
        v-for="stat in stats"
        :key="stat.title"
        :title="stat.title"
        :value="stat.value"
        :change="stat.change"
        :trend="stat.trend"
        :icon="stat.icon"
        :context-label="stat.contextLabel"
        :show-trend-arrow="stat.showTrendArrow"
      />
    </div>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
      <DashboardRecentActivity :activities="recentActivities" />
      <DashboardTopGames :games="games" />
    </div>
  </section>
</template>
