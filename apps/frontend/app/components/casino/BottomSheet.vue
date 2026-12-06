<script setup lang="ts">
const props = withDefaults(defineProps<{
  open: boolean
  title?: string
  mobileOnly?: boolean
}>(), {
  title: '',
  mobileOnly: true,
})

const emit = defineEmits<{
  close: []
}>()
</script>

<template>
  <Teleport to="body">
    <div
      v-if="props.open"
      class="fixed inset-0 z-50"
      :class="props.mobileOnly ? 'sm:hidden' : 'flex items-end sm:items-center sm:justify-center sm:p-4'"
    >
      <button
        type="button"
        class="absolute inset-0 bg-slate-950/70"
        :aria-label="props.title ? `Close ${props.title}` : 'Close bottom sheet'"
        @click="emit('close')"
      />

      <section
        class="flex h-[85svh] max-h-[85svh] flex-col overflow-hidden border border-slate-700 bg-slate-900 shadow-2xl"
        :class="props.mobileOnly
          ? 'absolute inset-x-0 bottom-0 rounded-t-2xl'
          : 'relative z-10 w-full rounded-t-2xl sm:h-auto sm:max-h-[calc(100vh-2rem)] sm:max-w-md sm:rounded-xl'"
      >
        <div class="flex items-center justify-between border-b border-slate-800 px-4 py-3">
          <h2 class="text-sm font-semibold text-slate-100">
            <slot name="title">
              {{ props.title }}
            </slot>
          </h2>
          <button
            type="button"
            class="flex h-9 w-9 items-center justify-center rounded-full border border-slate-700 text-slate-300 transition hover:border-slate-500 hover:bg-slate-800"
            :aria-label="props.title ? `Close ${props.title}` : 'Close bottom sheet'"
            @click="emit('close')"
          >
            <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="m6 6 12 12M18 6 6 18" />
            </svg>
          </button>
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto p-4">
          <slot />
        </div>
      </section>
    </div>
  </Teleport>
</template>
