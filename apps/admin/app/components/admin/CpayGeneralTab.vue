<script setup lang="ts">
import PaymentProviderDisplayFields from './PaymentProviderDisplayFields.vue'

const props = defineProps<{
  name: string
  displayName: string
  depositDescription: string
  withdrawalDescription: string
  displayIcon: string
  sortOrder: number
  slug: string
  type: string
  isActive: boolean
  baseUrl: string
  publicKey: string
  privateKey: string
  timeout: number
  verifySsl: boolean
  isSaving: boolean
}>()

const emit = defineEmits<{
  'update:isActive': [value: boolean]
  'update:displayName': [value: string]
  'update:depositDescription': [value: string]
  'update:withdrawalDescription': [value: string]
  'update:displayIcon': [value: string]
  'update:sortOrder': [value: number]
  'update:baseUrl': [value: string]
  'update:publicKey': [value: string]
  'update:privateKey': [value: string]
  'update:timeout': [value: number]
  'update:verifySsl': [value: boolean]
  save: []
}>()

const getInputValue = (event: Event): string => {
  return (event.target as HTMLInputElement).value
}
</script>

<template>
  <div class="space-y-6">
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
      <div class="space-y-2">
        <label class="text-sm font-medium text-zinc-300" for="provider-name">Name</label>
        <input
          id="provider-name"
          :value="props.name"
          type="text"
          readonly
          class="w-full cursor-not-allowed rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-400"
        >
      </div>

      <div class="space-y-2">
        <label class="text-sm font-medium text-zinc-300" for="provider-slug">Slug</label>
        <input
          id="provider-slug"
          :value="props.slug"
          type="text"
          readonly
          class="w-full cursor-not-allowed rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-400"
        >
      </div>

      <div class="space-y-2">
        <label class="text-sm font-medium text-zinc-300" for="provider-type">Type</label>
        <select
          id="provider-type"
          :value="props.type"
          disabled
          class="w-full cursor-not-allowed rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-400"
        >
          <option value="game">game</option>
          <option value="payment">payment</option>
          <option value="kyc">kyc</option>
          <option value="email">email</option>
        </select>
      </div>

      <div class="flex items-center justify-between rounded-md border border-zinc-800 bg-zinc-950/40 px-4 py-3">
        <div>
          <p class="text-sm font-medium text-zinc-200">Provider enabled</p>
          <p class="text-xs text-zinc-500">Controls provider availability</p>
        </div>
        <input
          :checked="props.isActive"
          type="checkbox"
          class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500"
          @change="emit('update:isActive', ($event.target as HTMLInputElement).checked)"
        >
      </div>
    </div>

    <PaymentProviderDisplayFields
      :display-name="props.displayName"
      :deposit-description="props.depositDescription"
      :withdrawal-description="props.withdrawalDescription"
      :display-icon="props.displayIcon"
      :sort-order="props.sortOrder"
      @update:display-name="emit('update:displayName', $event)"
      @update:deposit-description="emit('update:depositDescription', $event)"
      @update:withdrawal-description="emit('update:withdrawalDescription', $event)"
      @update:display-icon="emit('update:displayIcon', $event)"
      @update:sort-order="emit('update:sortOrder', $event)"
    />

    <div class="space-y-4 rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
      <h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-300">CPAY Configuration</h3>

      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div class="space-y-2 md:col-span-2">
          <label class="text-sm font-medium text-zinc-300" for="cpay-base-url">Base URL</label>
          <input
            id="cpay-base-url"
            :value="props.baseUrl"
            type="url"
            class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
            @input="emit('update:baseUrl', getInputValue($event))"
          >
        </div>

        <div class="space-y-2">
          <label class="text-sm font-medium text-zinc-300" for="cpay-public-key">Public Key</label>
          <input
            id="cpay-public-key"
            :value="props.publicKey"
            type="text"
            class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
            @input="emit('update:publicKey', getInputValue($event))"
          >
        </div>

        <div class="space-y-2">
          <label class="text-sm font-medium text-zinc-300" for="cpay-private-key">Private Key</label>
          <input
            id="cpay-private-key"
            :value="props.privateKey"
            type="password"
            placeholder="Leave empty to keep current key"
            class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
            @input="emit('update:privateKey', getInputValue($event))"
          >
        </div>

        <div class="space-y-2">
          <label class="text-sm font-medium text-zinc-300" for="cpay-timeout">Timeout (seconds)</label>
          <input
            id="cpay-timeout"
            :value="props.timeout"
            type="number"
            min="1"
            max="120"
            class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
            @input="emit('update:timeout', Number(getInputValue($event)))"
          >
        </div>

        <div class="flex items-center justify-between rounded-md border border-zinc-800 bg-zinc-900 px-4 py-3">
          <div>
            <p class="text-sm font-medium text-zinc-200">Verify SSL</p>
            <p class="text-xs text-zinc-500">Enable TLS certificate verification.</p>
          </div>
          <input
            :checked="props.verifySsl"
            type="checkbox"
            class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500"
            @change="emit('update:verifySsl', ($event.target as HTMLInputElement).checked)"
          >
        </div>
      </div>
    </div>

    <div class="flex justify-end">
      <button
        type="button"
        class="rounded-md bg-amber-500 px-4 py-2 text-sm font-medium text-white hover:bg-amber-600 disabled:cursor-not-allowed disabled:opacity-60"
        :disabled="props.isSaving"
        @click="emit('save')"
      >
        {{ props.isSaving ? 'Saving...' : 'Save provider' }}
      </button>
    </div>
  </div>
</template>
