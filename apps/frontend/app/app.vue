<script setup lang="ts">
import { defineAsyncComponent } from 'vue'
import { useCountryBlocking } from './composables/useCountryBlocking'
import { usePlayerAuth } from './composables/usePlayerAuth'
import MainLayout from './layouts/main.vue'

const CountryBlockedModal = defineAsyncComponent(() => import('./components/casino/CountryBlockedModal.vue'))
const { logoutWarning } = usePlayerAuth()
const { isBlocked } = useCountryBlocking()
</script>

<template>
  <CountryBlockedModal v-if="isBlocked" />
  <template v-else>
    <div v-if="logoutWarning" role="alert" class="fixed inset-x-4 top-4 z-[100] mx-auto flex max-w-xl items-center gap-4 rounded-lg border border-amber-500 bg-slate-900 p-4 text-sm text-white shadow-lg">
      <span>Signed out locally. The server could not confirm logout. Sign in again and end other sessions.</span>
      <button class="font-medium text-amber-400" type="button" @click="logoutWarning = false">Dismiss</button>
    </div>
    <MainLayout>
      <!-- Keep the selected currency and the pending launch in the parent game page. -->
      <RouterView :key="$route.matched[0]?.name === 'game' ? 'game:' + $route.params.slug : $route.path" />
    </MainLayout>
  </template>
</template>
