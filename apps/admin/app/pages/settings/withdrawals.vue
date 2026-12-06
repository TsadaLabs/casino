<script setup lang="ts">
import SettingsSectionLayout from '~/components/admin/SettingsSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type WithdrawalSettingsResponse = {
  data: {
    manual_approval_enabled: boolean
    manual_approval_threshold_major: number
    manual_approval_threshold_minor: number
    default_currency: {
      id: number
      code: string
      symbol: string | null
      precision: number
    } | null
  }
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const isLoading = ref(false)
const isSaving = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const manualApprovalEnabled = ref(false)
const manualApprovalThresholdMajor = ref<number | null>(0)
const defaultCurrency = ref<WithdrawalSettingsResponse['data']['default_currency']>(null)

const headers = computed(() => authHeader.value.Authorization
  ? { Authorization: authHeader.value.Authorization }
  : undefined)

const defaultCurrencyPrecision = computed(() => defaultCurrency.value?.precision ?? 2)
const defaultCurrencySymbol = computed(() => {
  const symbol = defaultCurrency.value?.symbol?.trim()

  if (symbol) {
    return symbol
  }

  return defaultCurrency.value?.code ?? ''
})

const majorStep = computed(() => defaultCurrencyPrecision.value > 0 ? 1 / (10 ** defaultCurrencyPrecision.value) : 1)

const loadSettings = async () => {
  isLoading.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const settingsResponse = await $fetch<WithdrawalSettingsResponse>('/api/admin/settings/withdrawals', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    manualApprovalEnabled.value = Boolean(settingsResponse.data.manual_approval_enabled)
    manualApprovalThresholdMajor.value = Number(settingsResponse.data.manual_approval_threshold_major ?? 0)
    defaultCurrency.value = settingsResponse.data.default_currency
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? 'Failed to load withdrawal settings.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const saveSettings = async () => {
  const majorValue = Number(manualApprovalThresholdMajor.value ?? 0)

  if (!Number.isFinite(majorValue) || majorValue < 0) {
    errorMessage.value = 'Threshold must be a valid non-negative number.'
    return
  }

  isSaving.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const response = await $fetch<WithdrawalSettingsResponse>('/api/admin/settings/withdrawals', {
      method: 'PUT',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      body: {
        manual_approval_enabled: manualApprovalEnabled.value,
        manual_approval_threshold_major: majorValue,
      },
    })

    manualApprovalEnabled.value = Boolean(response.data.manual_approval_enabled)
    manualApprovalThresholdMajor.value = Number(response.data.manual_approval_threshold_major ?? 0)
    defaultCurrency.value = response.data.default_currency
    successMessage.value = 'Withdrawal settings saved.'
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? 'Failed to save withdrawal settings.'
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
        <h2 class="text-lg font-semibold text-white">Withdrawal Approval Policy</h2>
        <p class="text-sm text-zinc-400">Configure global manual approval rules for all providers.</p>
      </header>

      <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
        Loading withdrawal settings...
      </div>

      <div v-else class="space-y-4 p-6">
        <div class="flex items-center justify-between rounded-md border border-zinc-800 bg-zinc-950/50 px-4 py-3">
          <div>
            <p class="text-sm font-medium text-zinc-200">Manual approval enabled</p>
            <p class="text-xs text-zinc-500">If enabled, withdrawals over threshold are sent to admin queue.</p>
          </div>
          <input
            v-model="manualApprovalEnabled"
            type="checkbox"
            class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500"
          >
        </div>

        <div class="space-y-2">
          <label class="text-sm font-medium text-zinc-300" for="manual-approval-threshold-major">
            Manual approval threshold (major units)
          </label>
          <div class="flex items-center gap-2">
            <span class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-300">
              {{ defaultCurrencySymbol || 'Currency' }}
            </span>
            <input
              id="manual-approval-threshold-major"
              v-model.number="manualApprovalThresholdMajor"
              type="number"
              min="0"
              :step="majorStep"
              class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
            >
          </div>
          <p class="text-xs text-zinc-500">
            Default currency: {{ defaultCurrency?.code ?? 'N/A' }}.
            Precision: {{ defaultCurrencyPrecision }}.
            Value is entered in major units and converted to minor units on save.
          </p>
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
  </SettingsSectionLayout>
</template>
