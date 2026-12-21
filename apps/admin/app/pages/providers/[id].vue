<script setup lang="ts">
definePageMeta({
  layout: 'dashboard',
})

type ProviderConfig = {
  [key: string]: unknown
}

type Provider = {
  id: number
  credential_configured?: boolean
  credential_stored?: boolean
  name: string
  display_name: string | null
  deposit_description: string | null
  withdrawal_description: string | null
  display_icon: string | null
  sort_order: number
  slug: string
  type: string
  is_active: boolean
  config: ProviderConfig | null
}

type ProviderResponse = {
  data: Provider
}

type ProviderUpdatePayload = {
  name: string
  display_name?: string | null
  deposit_description?: string | null
  withdrawal_description?: string | null
  display_icon?: string | null
  sort_order?: number
  slug: string
  type: string
  is_active: boolean
  config: ProviderConfig | null
}

const route = useRoute()
const providerId = computed(() => Number(route.params.id))

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const requestHeaders = computed(() => (authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined))

const SlotegratorProvider = defineAsyncComponent(() => import('~/components/admin/SlotegratorProvider.vue'))
const EmailProvider = defineAsyncComponent(() => import('~/components/admin/EmailProvider.vue'))
const DummyPaymentProvider = defineAsyncComponent(() => import('~/components/admin/DummyPaymentProvider.vue'))
const CpayProvider = defineAsyncComponent(() => import('~/components/admin/CpayProvider.vue'))
const GoogleTagProvider = defineAsyncComponent(() => import('~/components/admin/GoogleTagProvider.vue'))
const OAuthProvider = defineAsyncComponent(() => import('~/components/admin/OAuthProvider.vue'))
const GamingDbxProvider = defineAsyncComponent(() => import('~/components/admin/GamingDbxProvider.vue'))
const GenericProvider = defineAsyncComponent(() => import('~/components/admin/GenericProvider.vue'))

const provider = ref<Provider | null>(null)
const isLoading = ref(false)
const isSaving = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const providerComponent = computed(() => {
  if (provider.value?.slug?.toLowerCase() === 'slotegrator') {
    return SlotegratorProvider
  }

  if (provider.value?.slug?.toLowerCase() === 'resend') {
    return EmailProvider
  }

  if (provider.value?.slug?.toLowerCase() === 'dummy') {
    return DummyPaymentProvider
  }

  if (provider.value?.slug?.toLowerCase() === 'cpay') {
    return CpayProvider
  }

  if (provider.value?.slug?.toLowerCase() === 'google-tag') {
    return GoogleTagProvider
  }

  if (['google-oauth', 'facebook-oauth'].includes(provider.value?.slug?.toLowerCase() ?? '')) {
    return OAuthProvider
  }

  if (provider.value?.slug?.toLowerCase() === 'gamingdbx') {
    return GamingDbxProvider
  }

  return GenericProvider
})

const applyProvider = (value: Provider) => {
  provider.value = value
}

const loadProvider = async () => {
  if (!Number.isFinite(providerId.value) || providerId.value <= 0) {
    errorMessage.value = 'Invalid provider id.'
    return
  }

  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<ProviderResponse>(`/api/admin/providers/${providerId.value}`, {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
    })

    applyProvider(response.data)
  } catch (error) {
    errorMessage.value = 'Failed to load provider.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const saveProvider = async (payload: ProviderUpdatePayload) => {
  if (!provider.value) {
    return
  }

  isSaving.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const response = await $fetch<ProviderResponse>(`/api/admin/providers/${providerId.value}`, {
      method: 'PUT',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
      body: payload,
    })

    applyProvider(response.data)
    successMessage.value = 'Provider updated successfully.'
  } catch (error) {
    const data = (error as { data?: { message?: unknown } })?.data
    errorMessage.value = typeof data?.message === 'string' && data.message
      ? data.message
      : 'Failed to update provider.'
  } finally {
    isSaving.value = false
  }
}

onMounted(loadProvider)
</script>

<template>
  <section class="space-y-6">
    <div class="flex items-start justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold tracking-tight text-white">Provider</h1>
        <p class="mt-1 text-sm text-zinc-400">Edit provider status and provider-specific config</p>
      </div>

      <NuxtLink
        to="/providers"
        class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
      >
        Back to list
      </NuxtLink>
    </div>

    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
        Loading provider...
      </div>

      <div v-else class="space-y-6 p-6">
        <p
          v-if="errorMessage"
          class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300"
        >
          {{ errorMessage }}
        </p>

        <p
          v-if="successMessage"
          class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300"
        >
          {{ successMessage }}
        </p>

        <p v-if="provider?.credential_configured !== undefined && provider.slug !== 'gamingdbx'" class="text-sm text-zinc-400">
          {{ provider.credential_stored ? 'Credentials saved' : provider.credential_configured ? 'Credentials supplied by the operator' : 'Credentials missing' }}
        </p>

        <component
          :is="providerComponent"
          v-if="provider"
          :provider="provider"
          :is-saving="isSaving"
          @save="saveProvider"
        />
      </div>
    </section>
  </section>
</template>
