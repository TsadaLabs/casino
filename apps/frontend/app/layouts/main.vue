<script setup lang="ts">
import { IconMaximize, IconX } from '@tabler/icons-vue'
import AppFooter from '~/components/casino/AppFooter.vue'
import AppHeader from '~/components/casino/AppHeader.vue'
import MobileBottomBar from '~/components/casino/MobileBottomBar.vue'
import { useCasinoState } from '~/composables/useCasinoState'
import { provideGameView } from '~/composables/useGameView'

const { casinoName, horizontalLogoUrl } = useCasinoState()
const game = provideGameView()
</script>

<template>
  <div class="min-h-screen bg-slate-950 text-slate-100" :class="{ 'game-view': game, expanded: game?.expanded }">
    <div class="page-body pb-[calc(5rem+env(safe-area-inset-bottom,0px))] md:pb-0">
      <AppHeader v-show="!game?.expanded" :name="casinoName" :horizontal-logo-url="horizontalLogoUrl" :game-currency="game?.currency">
        <div v-if="game" class="hidden items-center md:flex">
          <button type="button" class="game-action" aria-label="Expand game" title="Expand game" @click="game.expand">
            <IconMaximize :size="20" aria-hidden="true" />
          </button>
          <button type="button" class="game-action" aria-label="Close game and return to details" title="Close game and return to details" @click="game.close">
            <IconX :size="22" aria-hidden="true" />
          </button>
        </div>
      </AppHeader>
      <slot />
      <AppFooter v-if="!game" />
    </div>
    <MobileBottomBar v-show="!game?.expanded" />
  </div>
</template>

<style scoped>
.game-view {
  min-height: 0;
  height: 100vh;
  height: 100dvh;
  padding-top: env(safe-area-inset-top, 0px);
}

.game-view .page-body {
  display: flex;
  flex-direction: column;
  height: 100%;
  padding-bottom: calc(4.5rem + env(safe-area-inset-bottom, 0px));
}

@media (min-width: 768px) {
  .game-view .page-body { padding-bottom: max(0.75rem, env(safe-area-inset-bottom, 0px)); }
}

.game-view.expanded .page-body { padding-bottom: env(safe-area-inset-bottom, 0px); }

.game-action {
  @apply grid size-11 place-items-center rounded-lg text-slate-300 hover:bg-slate-800 hover:text-white;
}
</style>
