<script setup lang="ts">
import SettingsSectionLayout from '~/components/admin/SettingsSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type GeneralSettingsResponse = {
  data: {
    name: string
    horizontal_logo_url: string | null
    square_logo_url: string | null
  }
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const isLoading = ref(false)
const isSaving = ref(false)
const isHorizontalUploading = ref(false)
const isSquareUploading = ref(false)
const errorMessage = ref('')
const successMessage = ref('')
const horizontalLogoUrl = ref('')
const squareLogoUrl = ref('')

const headers = computed(() => authHeader.value.Authorization
  ? { Authorization: authHeader.value.Authorization }
  : undefined)

const apiBaseUrl = computed(() => import.meta.server
  ? config.apiInternalBaseUrl
  : config.public.apiBaseUrl)

const isUploading = computed(() => isHorizontalUploading.value || isSquareUploading.value)

const loadSettings = async () => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<GeneralSettingsResponse>('/api/admin/settings/general', {
      baseURL: apiBaseUrl.value,
      headers: headers.value,
    })

    horizontalLogoUrl.value = response.data.horizontal_logo_url ?? ''
    squareLogoUrl.value = response.data.square_logo_url ?? ''
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? 'Failed to load branding settings.'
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
    const response = await $fetch<GeneralSettingsResponse>('/api/admin/settings/general', {
      method: 'PUT',
      baseURL: apiBaseUrl.value,
      headers: headers.value,
      body: {
        horizontal_logo_url: horizontalLogoUrl.value.trim() || null,
        square_logo_url: squareLogoUrl.value.trim() || null,
      },
    })

    horizontalLogoUrl.value = response.data.horizontal_logo_url ?? ''
    squareLogoUrl.value = response.data.square_logo_url ?? ''
    successMessage.value = 'Branding settings saved.'
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? 'Failed to save branding settings.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

onMounted(loadSettings)
</script>

<template>
  <SettingsSectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="space-y-1 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Brand identity</h2>
        <p class="text-sm text-zinc-400">Upload the logos shown across the casino interface.</p>
      </header>

      <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
        Loading branding settings...
      </div>

      <div v-else class="space-y-6 p-6">
        <div class="grid gap-6 xl:grid-cols-2">
          <div class="space-y-4">
            <AdminImageUpload
              v-model="horizontalLogoUrl"
              scope="branding"
              heading="Horizontal logo"
              hint="4:1 · transparent background"
              :disabled="isSaving"
              @uploading="isHorizontalUploading = $event"
            />
            <div class="flex min-h-24 items-center justify-center rounded-lg border border-zinc-800 bg-zinc-950 p-5">
              <img
                v-if="horizontalLogoUrl"
                :src="horizontalLogoUrl"
                alt="Horizontal logo preview"
                class="max-h-14 max-w-full object-contain"
              >
              <span v-else class="text-sm text-zinc-500">No horizontal logo</span>
            </div>
          </div>

          <div class="space-y-4">
            <AdminImageUpload
              v-model="squareLogoUrl"
              scope="branding"
              heading="Square logo"
              hint="1:1 · 512×512"
              :disabled="isSaving"
              @uploading="isSquareUploading = $event"
            />
            <div class="flex min-h-24 items-center justify-center rounded-lg border border-zinc-800 bg-zinc-950 p-5">
              <img
                v-if="squareLogoUrl"
                :src="squareLogoUrl"
                alt="Square logo preview"
                class="h-16 w-16 object-contain"
              >
              <span v-else class="text-sm text-zinc-500">No square logo</span>
            </div>
          </div>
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
            :disabled="isSaving || isUploading"
            @click="saveSettings"
          >
            {{ isUploading ? 'Uploading...' : (isSaving ? 'Saving...' : 'Save settings') }}
          </button>
        </div>
      </div>
    </section>
  </SettingsSectionLayout>
</template>
