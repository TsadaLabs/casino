<script setup lang="ts">
const props = defineProps<{
  displayName: string
  depositDescription: string
  withdrawalDescription: string
  displayIcon: string
  sortOrder: number
}>()

const emit = defineEmits<{
  'update:displayName': [value: string]
  'update:depositDescription': [value: string]
  'update:withdrawalDescription': [value: string]
  'update:displayIcon': [value: string]
  'update:sortOrder': [value: number]
}>()

const inputValue = (event: Event): string => (event.target as HTMLInputElement).value
</script>

<template>
  <section class="space-y-4 rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
    <div>
      <h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-300">Public presentation</h3>
      <p class="mt-1 text-xs text-zinc-500">These values are visible to players. Internal provider names and configuration stay private.</p>
    </div>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
      <div class="space-y-2">
        <label class="text-sm font-medium text-zinc-300" for="provider-display-name">Display name</label>
        <input
          id="provider-display-name"
          :value="props.displayName"
          type="text"
          maxlength="255"
          class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
          @input="emit('update:displayName', inputValue($event))"
        >
      </div>

      <div class="space-y-2">
        <label class="text-sm font-medium text-zinc-300" for="provider-display-icon">Display icon</label>
        <input
          id="provider-display-icon"
          :value="props.displayIcon"
          type="text"
          maxlength="255"
          placeholder="crypto"
          class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
          @input="emit('update:displayIcon', inputValue($event))"
        >
        <p class="text-xs text-zinc-500">Frontend icon key, for example <code>crypto</code>.</p>
      </div>

      <div class="space-y-2 md:col-span-2">
        <label class="text-sm font-medium text-zinc-300" for="provider-deposit-description">Deposit description</label>
        <textarea
          id="provider-deposit-description"
          :value="props.depositDescription"
          rows="2"
          maxlength="2000"
          class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
          @input="emit('update:depositDescription', inputValue($event))"
        />
      </div>

      <div class="space-y-2 md:col-span-2">
        <label class="text-sm font-medium text-zinc-300" for="provider-withdrawal-description">Withdrawal description</label>
        <textarea
          id="provider-withdrawal-description"
          :value="props.withdrawalDescription"
          rows="2"
          maxlength="2000"
          class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
          @input="emit('update:withdrawalDescription', inputValue($event))"
        />
      </div>

      <div class="space-y-2">
        <label class="text-sm font-medium text-zinc-300" for="provider-sort-order">Sort order</label>
        <input
          id="provider-sort-order"
          :value="props.sortOrder"
          type="number"
          min="0"
          class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
          @input="emit('update:sortOrder', Math.max(0, Number(inputValue($event))))"
        >
        <p class="text-xs text-zinc-500">Lower values appear first.</p>
      </div>
    </div>
  </section>
</template>
