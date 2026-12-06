<script setup lang="ts">
defineProps<{
  className?: string
}>()
</script>

<template>
  <article :class="['rounded-xl border border-zinc-800 bg-zinc-900', className]">
    <slot />
  </article>
</template>
