<script setup lang="ts">
import { computed, onMounted } from 'vue'
import AccountProfileSummaryCard from '~/components/casino/account/AccountProfileSummaryCard.vue'
import AccountSectionNav from '~/components/casino/account/AccountSectionNav.vue'

const route = useRoute()
const { player, logout, refreshPlayer } = usePlayerAuth()
const { clearWallets } = usePlayerWallets()

const accountMenuItems = [
  { label: 'Info', to: '/account' },
  { label: 'Bonuses', to: '/account/bonuses' },
  { label: 'Payments', to: '/account/payments' },
  { label: 'Bets', to: '/account/bets' },
]

const playerDisplayName = computed(() => {
  const username = player.value?.username?.trim()
  if (username) {
    return username
  }

  const name = player.value?.name?.trim()
  if (name) {
    return name
  }

  const email = player.value?.email?.trim()
  return email ? email.split('@')[0] : 'Player'
})

const currentRank = computed(() => player.value?.rank?.current_rank ?? null)
const rankAvatarPath = computed(() => currentRank.value?.avatar_path ?? '/ranks/bronze.png')
const rankName = computed(() => currentRank.value?.name ?? 'Bronze')

const handleLogout = () => {
  clearWallets()
  logout()
  return navigateTo('/')
}

onMounted(async () => {
  await refreshPlayer()
})
</script>

<template>
  <section class="sm:rounded-2xl sm:border sm:border-slate-800 sm:bg-slate-900/70 sm:p-6">
    <AccountProfileSummaryCard
      :rank-avatar-path="rankAvatarPath"
      :rank-name="rankName"
      :player-display-name="playerDisplayName"
      :email="player?.email ?? null"
      @logout="handleLogout"
    />

    <AccountSectionNav :items="accountMenuItems" :current-path="route.path" />

    <div class="mt-6">
      <slot />
    </div>
  </section>
</template>
