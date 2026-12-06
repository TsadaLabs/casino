<script setup lang="ts">
type Provider = {
  id: number
  name: string
  slug: string
  type: string
  is_active: boolean
  config: Record<string, unknown> | null
}

type ProviderUpdatePayload = {
  name: string
  slug: string
  type: string
  is_active: boolean
  config: Record<string, unknown> | null
}

const props = defineProps<{
  provider: Provider
  isSaving: boolean
}>()

const emit = defineEmits<{
  save: [payload: ProviderUpdatePayload]
}>()

const name = ref('')
const slug = ref('')
const type = ref('game')
const isActive = ref(true)

const applyProvider = (value: Provider) => {
  name.value = value.name
  slug.value = value.slug
  type.value = value.type
  isActive.value = value.is_active
}

watch(
  () => props.provider,
  (value) => {
    applyProvider(value)
  },
  { immediate: true },
)

const saveProvider = () => {
  emit('save', {
    name: name.value,
    slug: slug.value,
    type: type.value,
    is_active: isActive.value,
    config: props.provider.config ?? null,
  })
}
</script>

<template>
  <div class="space-y-6">
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
      <div class="space-y-2">
        <label class="text-sm font-medium text-zinc-300" for="provider-name">Name</label>
        <input
          id="provider-name"
          v-model="name"
          type="text"
          readonly
          class="w-full cursor-not-allowed rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-400"
        >
      </div>

      <div class="space-y-2">
        <label class="text-sm font-medium text-zinc-300" for="provider-slug">Slug</label>
        <input
          id="provider-slug"
          v-model="slug"
          type="text"
          readonly
          class="w-full cursor-not-allowed rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-400"
        >
      </div>

      <div class="space-y-2">
        <label class="text-sm font-medium text-zinc-300" for="provider-type">Type</label>
        <select
          id="provider-type"
          v-model="type"
          disabled
          class="w-full cursor-not-allowed rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-400"
        >
          <option value="game">game</option>
          <option value="payment">payment</option>
          <option value="kyc">kyc</option>
          <option value="email">email</option>
          <option value="tracking">tracking</option>
          <option value="catalog">catalog</option>
        </select>
      </div>

      <div class="flex items-center justify-between rounded-md border border-zinc-800 bg-zinc-950/40 px-4 py-3">
        <div>
          <p class="text-sm font-medium text-zinc-200">Provider enabled</p>
          <p class="text-xs text-zinc-500">Controls provider availability</p>
        </div>
        <input
          v-model="isActive"
          type="checkbox"
          class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500"
        >
      </div>
    </div>

    <div class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4 text-sm text-zinc-400">
      No provider-specific settings available for this provider.
    </div>

    <div class="flex justify-end">
      <button
        type="button"
        class="rounded-md bg-amber-500 px-4 py-2 text-sm font-medium text-white hover:bg-amber-600 disabled:cursor-not-allowed disabled:opacity-60"
        :disabled="isSaving"
        @click="saveProvider"
      >
        {{ isSaving ? 'Saving...' : 'Save provider' }}
      </button>
    </div>
  </div>
</template>
