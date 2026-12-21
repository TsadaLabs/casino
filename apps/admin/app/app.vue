<script setup lang="ts">
const logoutWarning = useState('logout-warning', () => false)
</script>

<template>
  <div v-if="logoutWarning" role="alert" class="fixed inset-x-4 top-4 z-[100] mx-auto flex max-w-xl items-center gap-4 rounded-lg border border-amber-500 bg-zinc-900 p-4 text-sm text-white shadow-lg">
    <span>Signed out locally. The server could not confirm logout. Sign in again and end other sessions.</span>
    <button class="font-medium text-amber-400" type="button" @click="logoutWarning = false">Dismiss</button>
  </div>
  <NuxtLayout>
    <NuxtPage />
  </NuxtLayout>
</template>
