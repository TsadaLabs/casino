<script setup lang="ts">
definePageMeta({
  layout: 'dashboard',
})

const route = useRoute()
const playerId = computed(() => String(route.params.player ?? ''))

const playerMenu = computed(() => [
  { label: 'General', to: `/players/${playerId.value}` },
  { label: 'Wallets', to: `/players/${playerId.value}/wallets` },
  { label: 'Tags', to: `/players/${playerId.value}/tags` },
])

const isMenuActive = (to: string) => {
  if (to === `/players/${playerId.value}`) {
    return route.path === to
  }

  return route.path.startsWith(to)
}
</script>

<template>
  <section class="space-y-6">
    <div class="flex items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold tracking-tight text-white">Player Details</h1>
        <p class="mt-1 text-sm text-zinc-400">Player #{{ playerId }}</p>
      </div>

      <NuxtLink
        to="/players"
        class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
      >
        Back to players
      </NuxtLink>
    </div>

    <nav class="flex flex-wrap gap-2 rounded-xl border border-zinc-800 bg-zinc-900 p-3">
      <NuxtLink
        v-for="item in playerMenu"
        :key="item.to"
        :to="item.to"
        :class="[
          'rounded-md px-3 py-2 text-sm font-medium transition-colors',
          isMenuActive(item.to)
            ? 'bg-amber-500 text-white'
            : 'text-zinc-300 hover:bg-zinc-800 hover:text-white',
        ]"
      >
        {{ item.label }}
      </NuxtLink>
    </nav>

    <NuxtPage />
  </section>
</template>
