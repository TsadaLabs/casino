<script setup lang="ts">
import AccountSectionLayout from '~/components/casino/AccountSectionLayout.vue'

const { isAuthenticated } = usePlayerAuth()

definePageMeta({
  middleware: [
    async (to) => {
      if (import.meta.server) {
        return
      }

      const { refreshPlayer, isAuthenticated } = usePlayerAuth()

      if (!useNuxtApp().isHydrating && isAuthenticated.value) {
        await refreshPlayer()
      }

      if (!isAuthenticated.value) {
        return navigateTo({
          path: '/login',
          query: {
            redirect: to.fullPath,
          },
        })
      }
    },
  ],
})
</script>

<template>
  <main class="mx-auto w-full max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <ClientOnly>
      <AccountSectionLayout v-if="isAuthenticated">
        <NuxtPage />
      </AccountSectionLayout>
    </ClientOnly>
  </main>
</template>
