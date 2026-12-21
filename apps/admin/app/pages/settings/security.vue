<script setup lang="ts">
import ActiveSessions from '~/components/admin/ActiveSessions.vue'
import SettingsSectionLayout from '~/components/admin/SettingsSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type SecuritySettingsResponse = {
  data: {
    registration_flow: 'email' | 'phone'
    require_player_email_verification: boolean
  }
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const isLoading = ref(false)
const isSaving = ref(false)
const errorMessage = ref('')
const successMessage = ref('')
const registrationFlow = ref<'email' | 'phone'>('email')

const headers = computed(() => authHeader.value.Authorization
  ? { Authorization: authHeader.value.Authorization }
  : undefined)

const loadSettings = async () => {
  isLoading.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const response = await $fetch<SecuritySettingsResponse>('/api/admin/settings/security', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    registrationFlow.value = response.data.registration_flow
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? 'Failed to load security settings.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const saveSettings = async () => {
  isSaving.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const response = await $fetch<SecuritySettingsResponse>('/api/admin/settings/security', {
      method: 'PUT',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      body: {
        registration_flow: registrationFlow.value,
      },
    })

    registrationFlow.value = response.data.registration_flow
    successMessage.value = 'Security settings saved.'
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? 'Failed to save security settings.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

onMounted(async () => {
  await loadSettings()
})
</script>

<template>
  <SettingsSectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="space-y-1 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Authentication</h2>
        <p class="text-sm text-zinc-400">Configure registration and sign-in requirements.</p>
      </header>

      <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
        Loading security settings...
      </div>

      <div v-else class="space-y-4 p-6">
        <fieldset class="space-y-3">
          <legend class="text-sm font-medium text-zinc-200">Player registration flow</legend>
          <p class="text-xs text-zinc-500">Choose the primary identifier new players use to register.</p>

          <div class="grid gap-3 sm:grid-cols-2">
            <label
              class="flex cursor-pointer gap-3 rounded-md border px-4 py-3 transition-colors"
              :class="registrationFlow === 'email' ? 'border-amber-500 bg-amber-500/10' : 'border-zinc-800 bg-zinc-950/50'"
            >
              <input
                v-model="registrationFlow"
                type="radio"
                value="email"
                class="mt-0.5 h-4 w-4 border-zinc-700 bg-zinc-800 text-amber-500"
              >
              <span>
                <span class="block text-sm font-medium text-zinc-200">Email</span>
                <span class="mt-1 block text-xs text-zinc-500">Continue with an email address and one-time code.</span>
              </span>
            </label>

            <label
              class="flex cursor-pointer gap-3 rounded-md border px-4 py-3 transition-colors"
              :class="registrationFlow === 'phone' ? 'border-amber-500 bg-amber-500/10' : 'border-zinc-800 bg-zinc-950/50'"
            >
              <input
                v-model="registrationFlow"
                type="radio"
                value="phone"
                class="mt-0.5 h-4 w-4 border-zinc-700 bg-zinc-800 text-amber-500"
              >
              <span>
                <span class="block text-sm font-medium text-zinc-200">Phone</span>
                <span class="mt-1 block text-xs text-zinc-500">Continue with a Nigerian phone number and one-time code.</span>
              </span>
            </label>
          </div>
        </fieldset>

        <div class="flex items-center justify-between rounded-md border border-zinc-800 bg-zinc-950/50 px-4 py-3">
          <div>
            <p class="text-sm font-medium text-zinc-200">Identifier verification</p>
            <p class="text-xs text-zinc-500">A one-time code is always required before registration or sign-in.</p>
          </div>
          <span class="rounded-full bg-emerald-500/10 px-2.5 py-1 text-xs font-medium text-emerald-300">Required</span>
        </div>

        <p v-if="errorMessage" class="rounded-md border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-sm text-rose-300">
          {{ errorMessage }}
        </p>

        <p v-if="successMessage" class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-sm text-emerald-300">
          {{ successMessage }}
        </p>

        <div class="flex justify-end">
          <button
            type="button"
            class="rounded-md bg-amber-500 px-4 py-2 text-sm font-medium text-white hover:bg-amber-600 disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="isSaving"
            @click="saveSettings"
          >
            {{ isSaving ? 'Saving...' : 'Save settings' }}
          </button>
        </div>
      </div>
    </section>
    <ActiveSessions />
  </SettingsSectionLayout>
</template>
