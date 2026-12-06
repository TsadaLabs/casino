<script setup lang="ts">
interface MenuItem {
  label: string
  to?: string
}

defineProps<{
  menuItems: MenuItem[]
  activeLabel: string
}>()
</script>

<template>
  <aside class="flex w-72 flex-col border-r border-zinc-800 bg-zinc-900">
    <nav class="space-y-1 p-4">
      <template v-for="item in menuItems" :key="item.label">
        <NuxtLink
          v-if="item.to"
          :to="item.to"
          :class="[
            'flex items-center rounded-lg px-4 py-3 text-sm font-medium transition-colors',
            activeLabel === item.label
              ? 'bg-amber-500/10 text-amber-500'
              : 'text-zinc-400 hover:bg-zinc-800 hover:text-white',
          ]"
        >
          {{ item.label }}
        </NuxtLink>

        <button
          v-else
          type="button"
          class="flex w-full items-center rounded-lg px-4 py-3 text-left text-sm font-medium text-zinc-500"
          disabled
        >
          {{ item.label }}
        </button>
      </template>
    </nav>

  </aside>
</template>
