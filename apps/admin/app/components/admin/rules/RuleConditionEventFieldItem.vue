<script setup lang="ts">
const props = defineProps<{
  isSubmitting: boolean
  conditionEventFieldOptions: string[]
  conditionEventOperatorOptions: string[]
  knownEventTypes: string[]
}>()

const field = defineModel<string>('field', { required: true })
const operator = defineModel<string>('operator', { required: true })
const value = defineModel<string>('value', { required: true })

const resolvedValueOptions = computed(() => {
  if (value.value !== '' && !props.knownEventTypes.includes(value.value)) {
    return [value.value, ...props.knownEventTypes]
  }

  return props.knownEventTypes
})
</script>

<template>
  <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
    <label class="space-y-2">
      <span class="text-xs uppercase tracking-wide text-zinc-500">Field</span>
      <select
        v-model="field"
        class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
        :disabled="isSubmitting"
      >
        <option
          v-for="fieldOption in conditionEventFieldOptions"
          :key="fieldOption"
          :value="fieldOption"
        >
          {{ fieldOption }}
        </option>
      </select>
    </label>

    <label class="space-y-2">
      <span class="text-xs uppercase tracking-wide text-zinc-500">Operator</span>
      <select
        v-model="operator"
        class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
        :disabled="isSubmitting"
      >
        <option
          v-for="operatorOption in conditionEventOperatorOptions"
          :key="operatorOption"
          :value="operatorOption"
        >
          {{ operatorOption }}
        </option>
      </select>
    </label>

    <label class="space-y-2 md:col-span-2">
      <span class="text-xs uppercase tracking-wide text-zinc-500">Value</span>
      <select
        v-model="value"
        class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
        :disabled="isSubmitting"
      >
        <option
          v-for="valueOption in resolvedValueOptions"
          :key="valueOption"
          :value="valueOption"
        >
          {{ valueOption }}
        </option>
      </select>
    </label>
  </div>
</template>
