<script setup lang="ts">
import { usePlayerAuth } from '~/composables/usePlayerAuth'
import { usePlayerWallets } from '~/composables/usePlayerWallets'
import { ref, computed, onMounted, defineAsyncComponent } from 'vue'
import AccountMenu from '~/components/casino/AccountMenu.vue'
import { useDemoMode } from '~/composables/useDemoMode'
import { bootstrap } from '~/composables/useBootstrap'

const WalletModal = defineAsyncComponent(() => import('./WalletModal.vue'))
const PlayerBalance = defineAsyncComponent(() => import('./PlayerBalance.vue'))

const props = withDefaults(defineProps<{
  gameCurrency?: string
  name?: string
  horizontalLogoUrl?: string | null
}>(), {
  name: 'TSADACASINO',
  horizontalLogoUrl: null,
})

const { player, isAuthenticated } = usePlayerAuth()
const { wallets, hydrateWallets, fetchWallets } = usePlayerWallets()
const { isDemoModeEnabled } = useDemoMode()
const isHydrated = ref(false)
const isWalletModalOpen = ref(false)

const fallbackRankAvatars: Record<string, string> = {
  bronze: '/ranks/bronze.png',
  silver: '/ranks/silver.png',
  gold: '/ranks/gold.png',
  platinum: '/ranks/platinum.png',
}

const currentRank = computed(() => player.value?.rank?.current_rank ?? null)
const accountAvatarPath = computed(() => {
  const avatarPath = currentRank.value?.avatar_path
  if (avatarPath) {
    return avatarPath
  }

  const rankCode = currentRank.value?.code?.toLowerCase()
  return rankCode && fallbackRankAvatars[rankCode] ? fallbackRankAvatars[rankCode] : fallbackRankAvatars.bronze
})
const accountRankName = computed(() => currentRank.value?.name ?? 'Bronze')

const openWalletModal = () => {
  isWalletModalOpen.value = true
}

const closeWalletModal = () => {
  isWalletModalOpen.value = false
}

const handleWalletSubmitted = async () => {
  await fetchWallets()
}

onMounted(async () => {
  isHydrated.value = true

  if (!isAuthenticated.value || wallets.value.length > 0) {
    return
  }

  if (player.value?.wallets && player.value.wallets.length > 0) {
    hydrateWallets(player.value.wallets)
    return
  }

  await fetchWallets()
})
</script>

<template>
  <header
    class="sticky top-0 z-20 shrink-0 bg-slate-950/95 backdrop-blur"
    :class="gameCurrency ? 'game-header' : 'border-b border-slate-800/80'"
  >
    <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-3 sm:px-6 lg:px-8">
      <div class="flex min-w-0 items-center gap-2">
        <RouterLink to="/" class="brand flex min-w-0 items-center text-lg font-bold tracking-wide text-emerald-400">
          <span v-if="bootstrap.pending.value" class="h-7 w-28 rounded bg-slate-800" aria-label="Home" />
          <img
            v-else-if="props.horizontalLogoUrl"
            :src="props.horizontalLogoUrl"
            :alt="props.name"
            class="h-8 w-auto max-w-40 object-contain object-left sm:h-9 sm:max-w-52"
          >
          <span v-else class="truncate">{{ props.name }}</span>
        </RouterLink>
        <span
          v-if="isDemoModeEnabled && !gameCurrency"
          class="rounded-full border border-emerald-400/40 bg-emerald-500/10 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-[0.12em] text-emerald-300"
        >
          Demo Mode
        </span>
      </div>

      <div class="flex shrink-0 items-center gap-2">
        <slot />
        <template v-if="isHydrated && isAuthenticated">
          <div class="flex items-stretch rounded-lg border border-slate-700 bg-slate-950/70">
            <span v-if="gameCurrency" class="self-center pl-3 text-sm font-semibold text-emerald-300">{{ gameCurrency }}</span>
            <PlayerBalance v-else embedded />
            <button
              type="button"
              class="flex w-10 items-center justify-center px-3 py-1.5 text-emerald-300 transition hover:bg-slate-800/70 hover:text-emerald-200"
              aria-label="Wallet"
              title="Wallet"
              @click="openWalletModal"
            >
              <svg viewBox="0 0 24 24" class="h-5 w-5" fill="currentColor" aria-hidden="true">
                <path d="M7.5 4.5A2.5 2.5 0 0 1 10 2h6a2.5 2.5 0 0 1 2.5 2.5V5h-10a4 4 0 0 0-4 4v.25A2.5 2.5 0 0 1 7.5 6.75V4.5Z" />
                <path fill-rule="evenodd" d="M4.5 8.5A2.5 2.5 0 0 1 7 6h10.5A2.5 2.5 0 0 1 20 8.5V10h-3.25a3 3 0 0 0 0 6H20v.5a2.5 2.5 0 0 1-2.5 2.5H7a2.5 2.5 0 0 1-2.5-2.5v-8Zm12.25 3A1.5 1.5 0 0 0 15.25 13v.01a1.5 1.5 0 0 0 1.5 1.49H20v-3h-3.25Z" clip-rule="evenodd" />
              </svg>
            </button>
          </div>
          <AccountMenu
            :avatar-path="accountAvatarPath"
            :rank-name="accountRankName"
          />
        </template>
        <template v-else>
          <RouterLink
            to="/login"
            class="auth-link rounded-lg border border-slate-700 px-3 py-2 text-xs font-semibold text-slate-100 transition hover:border-slate-500 hover:bg-slate-900 sm:px-4 sm:text-sm"
          >
            Login
          </RouterLink>
          <RouterLink
            to="/register"
            class="auth-link rounded-lg bg-emerald-500 px-3 py-2 text-xs font-semibold text-slate-950 transition hover:bg-action-hover sm:px-4 sm:text-sm"
          >
            Register
          </RouterLink>
        </template>
      </div>
    </div>

    <WalletModal
      v-if="isWalletModalOpen"
      :open="isWalletModalOpen"
      initial-tab="deposit"
      @close="closeWalletModal"
      @submitted="handleWalletSubmitted"
    />
  </header>
</template>

<style scoped>
.game-header > div {
  @apply gap-2 px-3 py-2 sm:px-6 lg:px-8;
}

.game-header .auth-link {
  @apply inline-flex min-h-11 items-center rounded-xl px-4 text-sm;
}

@media (max-width: 359px) {
  header > div { @apply px-3; }
  .brand { @apply text-sm tracking-normal; }

  .game-header .auth-link {
    @apply px-3;
  }
}
</style>
