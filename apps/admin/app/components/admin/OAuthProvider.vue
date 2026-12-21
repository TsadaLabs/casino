<script setup lang="ts">
type OAuthConfig = {
  provider?: 'google' | 'facebook'
  client_id?: string | null
  client_secret?: string | null
}

type Provider = {
  id: number
  name: string
  slug: string
  type: string
  is_active: boolean
  config: {
    oauth?: OAuthConfig
  } | null
}

type ProviderUpdatePayload = {
  name: string
  slug: string
  type: string
  is_active: boolean
  config: {
    oauth: {
      provider: 'google' | 'facebook'
      client_id: string
      client_secret?: string
    }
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
const type = ref('auth')
const isActive = ref(false)
const oauthProvider = ref<'google' | 'facebook'>('google')
const clientId = ref('')
const clientSecret = ref('')

const applyProvider = (value: Provider) => {
  name.value = value.name
  slug.value = value.slug
  type.value = value.type
  isActive.value = value.is_active
  oauthProvider.value = value.config?.oauth?.provider ?? (value.slug === 'facebook-oauth' ? 'facebook' : 'google')
  clientId.value = value.config?.oauth?.client_id ?? ''
  clientSecret.value = ''
}

watch(
  () => props.provider,
  (value) => {
    applyProvider(value)
  },
  { immediate: true },
)

const saveProvider = () => {
  const oauthConfig: ProviderUpdatePayload['config']['oauth'] = {
    provider: oauthProvider.value,
    client_id: clientId.value.trim(),
  }

  if (clientSecret.value.trim() !== '') {
    oauthConfig.client_secret = clientSecret.value.trim()
  }

  emit('save', {
    name: name.value,
    slug: slug.value,
    type: type.value,
    is_active: isActive.value,
    config: {
      oauth: oauthConfig,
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
          <option value="auth">auth</option>
        </select>
      </div>

      <div class="flex items-center justify-between rounded-md border border-zinc-800 bg-zinc-950/40 px-4 py-3">
        <div>
          <p class="text-sm font-medium text-zinc-200">Provider enabled</p>
          <p class="text-xs text-zinc-500">Controls whether players can sign in with this provider</p>
        </div>
        <input
          v-model="isActive"
          type="checkbox"
          class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500"
        >
      </div>
    </div>

    <div class="space-y-4 rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
      <h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-300">OAuth Configuration</h3>

      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div class="space-y-2">
          <label class="text-sm font-medium text-zinc-300" for="oauth-provider">Provider</label>
          <select
            id="oauth-provider"
            v-model="oauthProvider"
            disabled
            class="w-full cursor-not-allowed rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-400"
          >
            <option value="google">Google</option>
            <option value="facebook">Facebook</option>
          </select>
        </div>

        <div class="space-y-2">
          <label class="text-sm font-medium text-zinc-300" for="oauth-client-id">Client ID</label>
          <input
            id="oauth-client-id"
            v-model="clientId"
            type="text"
            class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white placeholder-zinc-500"
          >
        </div>

        <div class="space-y-2">
          <label class="text-sm font-medium text-zinc-300" for="oauth-client-secret">Client Secret</label>
          <input
            id="oauth-client-secret"
            v-model="clientSecret"
            type="password"
            autocomplete="new-password"
            placeholder="Leave empty to keep current secret"
            class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white placeholder-zinc-500"
          >
        </div>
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
