<script setup lang="ts">
type AccountMenuItem = {
  label: string
  to: string
}

const props = defineProps<{
  items: AccountMenuItem[]
  currentPath: string
}>()

const isActive = (to: string) => {
  if (to === '/account') {
    return props.currentPath === '/account'
  }

  return props.currentPath.startsWith(to)
}
</script>

<template>
  <nav class="mt-6 flex flex-wrap gap-2">
    <RouterLink
      v-for="item in props.items"
      :key="item.to"
      :to="item.to"
      class="rounded-lg border px-2 py-2 text-sm font-medium transition sm:px-4"
      :class="isActive(item.to)
        ? 'border-emerald-400/60 bg-emerald-500/10 text-emerald-300'
        : 'border-slate-700 text-slate-300 hover:border-slate-500 hover:bg-slate-800'"
    >
      {{ item.label }}
    </RouterLink>
  </nav>
</template>
