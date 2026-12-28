<script setup lang="ts">
import { usePlayerAuth } from '~/composables/usePlayerAuth'
import AccountSectionLayout from '~/components/casino/AccountSectionLayout.vue'

const { isAuthenticated } = usePlayerAuth()
</script>

<template>
  <main class="mx-auto w-full max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <AccountSectionLayout v-if="isAuthenticated">
      <RouterView />
    </AccountSectionLayout>
    <p v-else class="text-slate-300">
      Your session has ended. <RouterLink class="font-semibold text-emerald-300" to="/login">Log in</RouterLink>
    </p>
  </main>
</template>
