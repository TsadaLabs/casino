<script setup lang="ts">
import AppFooter from '~/components/casino/AppFooter.vue'
import AppHeader from '~/components/casino/AppHeader.vue'
import MobileBottomBar from '~/components/casino/MobileBottomBar.vue'
import { useCasinoState } from '~/composables/useCasinoState'

const { casinoName, horizontalLogoUrl } = useCasinoState()
</script>

<template>
  <div class="min-h-screen bg-slate-950 text-slate-100">
    <div class="pb-[calc(5rem+env(safe-area-inset-bottom,0px))] md:pb-0">
      <AppHeader :name="casinoName" :horizontal-logo-url="horizontalLogoUrl" />
      <slot />
      <AppFooter />
    </div>
    <MobileBottomBar />
  </div>
</template>
