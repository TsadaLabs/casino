<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import SettingsSectionLayout from '~/components/admin/SettingsSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type EmailSenderSettingsResponse = {
  data: {
    domain: string
    local_part: string
    display_name: string
    from_address: string
    source: string
  }
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const isLoading = ref(false)
const isSaving = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const emailSenderForm = reactive({
  domain: '',
  local_part: '',
  display_name: '',
})

const apiFetch = <T>(path: string, options: any = {}) => {
  return $fetch<T>(path, {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    headers: {
      ...authHeader.value,
    },
    ...options,
  })
}

const fromAddressPreview = computed(() => {
  const localPart = emailSenderForm.local_part.trim().toLowerCase()
  const domain = emailSenderForm.domain.trim().toLowerCase()

  if (!localPart || !domain) {
    return ''
  }

  return `${localPart}@${domain}`
})

const loadEmailSenderSettings = async () => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await apiFetch<EmailSenderSettingsResponse>('/api/admin/settings/email-sender')

    emailSenderForm.domain = response.data.domain ?? ''
    emailSenderForm.local_part = response.data.local_part ?? ''
    emailSenderForm.display_name = response.data.display_name ?? ''
  } catch (error) {
    errorMessage.value = 'Failed to load email sender settings.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const saveEmailSenderSettings = async () => {
  if (!emailSenderForm.domain.trim() || !emailSenderForm.local_part.trim()) {
    errorMessage.value = 'Domain and local part are required.'
    return
  }

  isSaving.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const response = await apiFetch<EmailSenderSettingsResponse>('/api/admin/settings/email-sender', {
      method: 'PUT',
      body: {
        domain: emailSenderForm.domain,
        local_part: emailSenderForm.local_part,
        display_name: emailSenderForm.display_name,
      },
    })

    emailSenderForm.domain = response.data.domain
    emailSenderForm.local_part = response.data.local_part
    emailSenderForm.display_name = response.data.display_name
    successMessage.value = `Saved. Effective sender: ${response.data.from_address}`
  } catch (error: any) {
    const validation = error?.data?.errors
    if (validation?.domain?.[0]) {
      errorMessage.value = validation.domain[0]
    } else if (validation?.local_part?.[0]) {
      errorMessage.value = validation.local_part[0]
    } else {
      errorMessage.value = error?.data?.message ?? 'Failed to save email sender settings.'
    }
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

onMounted(async () => {
  await loadEmailSenderSettings()
})
</script>

<template>
  <SettingsSectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="space-y-1 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Email Sender</h2>
        <p class="text-sm text-zinc-400">Configure the From address used for all outgoing system emails</p>
      </header>

      <div class="space-y-4 p-6" :class="isLoading ? 'opacity-60' : ''">
        <div class="space-y-2">
          <label for="domain" class="text-sm font-medium text-zinc-300">Sender Domain</label>
          <input
            id="domain"
            v-model="emailSenderForm.domain"
            type="text"
            class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
            placeholder="tsadalabs.com"
          >
        </div>

        <div class="space-y-2">
          <label for="local-part" class="text-sm font-medium text-zinc-300">Sender Local Part</label>
          <input
            id="local-part"
            v-model="emailSenderForm.local_part"
            type="text"
            class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
            placeholder="no-reply"
          >
        </div>

        <div class="space-y-2">
          <label for="display-name" class="text-sm font-medium text-zinc-300">Sender Display Name (optional)</label>
          <input
            id="display-name"
            v-model="emailSenderForm.display_name"
            type="text"
            class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
            placeholder="Tsada Casino"
          >
        </div>

        <div class="rounded-md border border-zinc-800 bg-zinc-950/50 px-3 py-2 text-sm text-zinc-300">
          <p>Effective From Address</p>
          <p class="mt-1 font-medium text-white">{{ fromAddressPreview || 'local-part@domain' }}</p>
        </div>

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

        <button
          type="button"
          class="rounded-md bg-amber-500 px-4 py-2 text-sm font-medium text-white hover:bg-amber-600"
          :disabled="isSaving || isLoading"
          @click="saveEmailSenderSettings"
        >
          {{ isSaving ? 'Saving...' : 'Save Changes' }}
        </button>
      </div>
    </section>
  </SettingsSectionLayout>
</template>
