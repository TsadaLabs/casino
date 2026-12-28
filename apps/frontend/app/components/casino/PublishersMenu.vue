<script setup lang="ts">
const props = defineProps<{
  items: Array<{
    name: string
    slug: string
  }>
}>()
</script>

<template>
  <section class="mx-auto max-w-7xl px-4 pt-5 sm:px-6 lg:px-8">
    <div class="mb-3 flex items-center justify-between">
      <h3 class="text-base font-semibold sm:text-lg">Publishers</h3>
      <RouterLink to="/publishers" class="text-xs uppercase tracking-wider text-emerald-400">See all</RouterLink>
    </div>
    <div class="publishers-menu-scroll no-scrollbar flex gap-2 overflow-x-auto pb-1">
      <RouterLink
        v-for="item in props.items"
        :key="item.slug"
        :to="`/publishers/${item.slug}`"
        class="whitespace-nowrap rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-sm text-slate-200"
      >
        {{ item.name }}
      </RouterLink>
    </div>
  </section>
</template>

<style scoped>
@media (min-width: 1024px) {
  .publishers-menu-scroll {
    scrollbar-width: thin;
    scrollbar-color: rgb(var(--casino-accent, 16 185 129) / 0.7) rgb(var(--casino-muted, 148 163 184) / 0.14);
  }

  .publishers-menu-scroll::-webkit-scrollbar {
    height: 10px;
  }

  .publishers-menu-scroll::-webkit-scrollbar-track {
    background: rgb(var(--casino-muted, 148 163 184) / 0.14);
    border-radius: 9999px;
  }

  .publishers-menu-scroll::-webkit-scrollbar-thumb {
    background: linear-gradient(90deg, rgb(var(--casino-accent, 16 185 129) / 0.9), rgb(var(--casino-accent, 5 150 105) / 0.85));
    border-radius: 9999px;
    border: 2px solid rgb(var(--casino-muted, 148 163 184) / 0.14);
  }

  .publishers-menu-scroll::-webkit-scrollbar-thumb:hover {
    background: linear-gradient(90deg, rgb(var(--casino-accent, 52 211 153) / 0.95), rgb(var(--casino-accent, 16 185 129) / 0.9));
  }
}
</style>
