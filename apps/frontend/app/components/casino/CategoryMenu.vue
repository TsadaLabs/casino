<script setup lang="ts">
const props = defineProps<{
  items: Array<{
    name: string
    slug: string
  }>
}>()
</script>

<template>
  <section class="mx-auto max-w-7xl px-4 pt-4 sm:px-6 lg:px-8">
    <div class="no-scrollbar flex gap-2 overflow-x-auto pb-1">
      <RouterLink
        v-for="item in props.items"
        :key="item.slug"
        :to="`/categories/${item.slug}`"
        class="whitespace-nowrap rounded-full border border-slate-700 bg-slate-900 px-3 py-1.5 text-sm text-slate-200"
      >
        {{ item.name }}
      </RouterLink>
    </div>
  </section>
</template>
