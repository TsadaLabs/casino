<script setup lang="ts">
const props = withDefaults(defineProps<{
  name?: string | null
}>(), {
  name: null,
})
</script>

<template>
  <article class="rounded-xl border border-slate-800 bg-slate-950/60 p-4">
    <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-400">Name</h2>
    <p class="mt-2 text-base text-white">{{ props.name ?? '-' }}</p>
  </article>
</template>
