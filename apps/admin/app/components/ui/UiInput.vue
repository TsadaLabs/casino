<script setup lang="ts">
withDefaults(defineProps<{
  modelValue?: string
  type?: string
  placeholder?: string
  className?: string
}>(), {
  modelValue: '',
  type: 'text',
  placeholder: '',
  className: '',
})

const emit = defineEmits<{
  'update:modelValue': [value: string]
}>()
</script>

<template>
  <input
    :value="modelValue"
    :type="type"
    :placeholder="placeholder"
    :class="[
      'h-10 w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 text-sm text-white outline-none transition placeholder:text-zinc-400 focus:border-zinc-500',
      className,
    ]"
    @input="emit('update:modelValue', ($event.target as HTMLInputElement).value)"
  >
</template>
