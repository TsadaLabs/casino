<script setup lang="ts">

type ResendConfig = {
  api_key?: string
}

type Provider = {
  id: number
  name: string
  slug: string
  type: string
  is_active: boolean
  config: {
    resend?: ResendConfig
  } | null
}

type ProviderUpdatePayload = {
  name: string
  slug: string
  type: string
  is_active: boolean
  config: {
    resend: Record<string, string>
  }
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
const type = ref('email')
const isActive = ref(true)
const resendApiKey = ref('')

const applyProvider = (value: Provider) => {
  name.value = value.name
  slug.value = value.slug
  type.value = value.type
  isActive.value = value.is_active
  resendApiKey.value = value.config?.resend?.api_key ?? ''
}

watch(
  () => props.provider,
  (value) => {
    applyProvider(value)
  },
  { immediate: true },
)

const saveProvider = () => {
  const resendConfig: Record<string, string> = {}

  if (resendApiKey.value.trim() !== '') {
    resendConfig.api_key = resendApiKey.value.trim()
  }

  emit('save', {
    name: name.value,
    slug: slug.value,
    type: type.value,
    is_active: isActive.value,
    config: {
      resend: resendConfig,
    },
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

      <div class="space-y-4 rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
        <h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-300">Resend Configuration</h3>

        <div class="space-y-2">
          <label class="text-sm font-medium text-zinc-300" for="resend-api-key">API Key</label>
          <input
            id="resend-api-key"
            v-model="resendApiKey"
            type="password"
            placeholder="Leave empty to keep current key"
            class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white placeholder-zinc-500"
          >
          <p class="text-xs text-zinc-500">
            Your Resend API key (starts with <span class="font-mono text-zinc-400">re_</span>). Saved keys are shown masked and will be kept unless you replace them.
            <a
              href="https://resend.com/docs/api-reference/api-keys"
              target="_blank"
              rel="noopener noreferrer"
              class="text-amber-500 hover:text-amber-400"
            >
              Get API key
            </a>
          </p>
        </div>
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
