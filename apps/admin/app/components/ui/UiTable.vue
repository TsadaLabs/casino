<script setup lang="ts">
defineProps<{
  className?: string
}>()
</script>

<template>
  <div :class="['overflow-x-auto', className]">
    <table class="w-full text-left text-sm text-zinc-300">
      <slot />
    </table>
  </div>
</template>
