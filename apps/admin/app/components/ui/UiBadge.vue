<script setup lang="ts">
withDefaults(defineProps<{
  tone?: 'danger' | 'success' | 'neutral'
  className?: string
}>(), {
  tone: 'neutral',
  className: '',
})
</script>

<template>
  <span
    :class="[
      'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium',
      tone === 'danger' && 'bg-rose-500 text-white',
      tone === 'success' && 'bg-emerald-500 text-white',
      tone === 'neutral' && 'bg-zinc-700 text-zinc-100',
      className,
    ]"
  >
    <slot />
  </span>
</template>
