<script setup lang="ts">
defineProps<{
  isSubmitting: boolean
  outcomePayloadKeyOptions: string[]
  outcomePayloadValueOptions: Array<{
    value: string
    label: string
  }>
  payloadValueMode: 'select' | 'text'
  payloadValuePlaceholder?: string
}>()

const payloadKey = defineModel<string>('payloadKey', { required: true })
const payloadValue = defineModel<string>('payloadValue', { required: true })
</script>

<template>
  <div class="md:col-span-2 grid grid-cols-1 gap-4 md:grid-cols-2">
    <label class="space-y-2">
      <span class="text-xs uppercase tracking-wide text-zinc-500">Outcome Payload Key</span>
      <select
        v-model="payloadKey"
        class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
        :disabled="isSubmitting"
      >
        <option
          v-for="keyOption in outcomePayloadKeyOptions"
          :key="keyOption"
          :value="keyOption"
        >
          {{ keyOption }}
        </option>
      </select>
    </label>

    <label class="space-y-2">
      <span class="text-xs uppercase tracking-wide text-zinc-500">Outcome Payload Value</span>
      <select
        v-if="payloadValueMode === 'select'"
        v-model="payloadValue"
        class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
        :disabled="isSubmitting"
      >
        <option value="">None</option>
        <option
          v-for="valueOption in outcomePayloadValueOptions"
          :key="valueOption.value"
          :value="valueOption.value"
        >
          {{ valueOption.label }}
        </option>
      </select>
      <input
        v-else
        v-model="payloadValue"
        type="text"
        class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
        :disabled="isSubmitting"
        :placeholder="payloadValuePlaceholder || 'Enter value'"
      >
    </label>
  </div>
</template>
