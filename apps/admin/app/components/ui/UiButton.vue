<script setup lang="ts">
import { computed } from 'vue'

type Variant = 'primary' | 'ghost'
type Size = 'md' | 'icon'

const props = withDefaults(defineProps<{
  type?: 'button' | 'submit' | 'reset'
  variant?: Variant
  size?: Size
  disabled?: boolean
  className?: string
}>(), {
  type: 'button',
  variant: 'primary',
  size: 'md',
  disabled: false,
  className: '',
})

const variantClass = computed(() => {
  if (props.variant === 'ghost') {
    return 'bg-transparent text-zinc-400 hover:bg-zinc-800 hover:text-white'
  }

  return 'bg-amber-500 text-white hover:bg-amber-600'
})

const sizeClass = computed(() => {
  if (props.size === 'icon') {
    return 'h-10 w-10 p-0'
  }

  return 'px-4 py-2 text-sm'
})
</script>

<template>
  <button
    :type="type"
    :disabled="disabled"
    :class="[
      'inline-flex items-center justify-center rounded-md font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-60',
      variantClass,
      sizeClass,
      className,
    ]"
  >
    <slot />
  </button>
</template>
