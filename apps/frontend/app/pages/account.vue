<script setup lang="ts">
import AccountSectionLayout from '~/components/casino/AccountSectionLayout.vue'

definePageMeta({
  middleware: [
    (to) => {
      if (import.meta.server) {
        return
      }

      const { initializeFromStorage, isAuthenticated } = usePlayerAuth()

      initializeFromStorage()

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
    <AccountSectionLayout>
      <NuxtPage />
    </AccountSectionLayout>
  </main>
</template>
