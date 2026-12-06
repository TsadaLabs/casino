<script setup lang="ts">
const props = defineProps<{
  isSubmitting: boolean
  knownEventTypes: string[]
}>()

const eventType = defineModel<string>('eventType', { required: true })
const periodDays = defineModel<number>('periodDays', { required: true })
const maxOccurrences = defineModel<number>('maxOccurrences', { required: true })

const resolvedEventTypeOptions = computed(() => {
  if (eventType.value !== '' && !props.knownEventTypes.includes(eventType.value)) {
    return [eventType.value, ...props.knownEventTypes]
  }

  return props.knownEventTypes
})
</script>

<template>
  <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
    <label class="space-y-2">
      <span class="text-xs uppercase tracking-wide text-zinc-500">Event Type</span>
      <select
        v-model="eventType"
        class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
        :disabled="isSubmitting"
      >
        <option
          v-for="eventOption in resolvedEventTypeOptions"
          :key="eventOption"
          :value="eventOption"
        >
          {{ eventOption }}
        </option>
      </select>
    </label>

    <label class="space-y-2">
      <span class="text-xs uppercase tracking-wide text-zinc-500">Period Days</span>
      <input
        v-model.number="periodDays"
        type="number"
        min="0"
        class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
        :disabled="isSubmitting"
      >
    </label>

    <label class="space-y-2">
      <span class="text-xs uppercase tracking-wide text-zinc-500">Max Occurrences</span>
      <input
        v-model.number="maxOccurrences"
        type="number"
        min="0"
        class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
        :disabled="isSubmitting"
      >
    </label>
  </div>
</template>
