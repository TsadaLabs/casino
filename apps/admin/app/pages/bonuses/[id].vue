<script setup lang="ts">
definePageMeta({
  layout: 'dashboard',
})

type Currency = {
  id: number
  code: string
  name: string
  symbol: string | null
}

type AdminBonusPayload = {
  id?: number
  code: string
  name: string
  description: string | null
  type: string
  status: string
  currency_id: number | null
  amount_minor: number | null
  percentage: number | null
  max_bonus_amount_minor: number | null
  min_deposit_amount_minor: number | null
  wagering_multiplier: number | null
  validity_hours: number | null
  wallet_mode: string | null
  bonus_mode: string | null
  win_mode: string | null
  completion_mode: string | null
  is_claimable: boolean
  bonus_config_json: Record<string, unknown> | null
}

type BonusResponse = {
  data: AdminBonusPayload
}

type BonusActionResponse = {
  message?: string
  data: AdminBonusPayload
}

type CurrencyCollectionResponse = {
  data: Currency[]
}

const route = useRoute()
const router = useRouter()
const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const bonusIdParam = computed(() => String(route.params.id ?? ''))
const isCreateMode = computed(() => bonusIdParam.value === 'new')

const typeOptions = ['deposit', 'no_deposit', 'cashback', 'free_spins']
const statusOptions = ['draft', 'active', 'inactive', 'archived']
const walletModeOptions = ['bonus_first', 'cash_first']
const bonusModeOptions = ['sticky', 'consumable']
const winModeOptions = ['lock_to_bonus', 'credit_cash']
const completionModeOptions = [
  'release_locked_winnings',
  'release_locked_winnings_and_forfeit_bonus_remainder',
  'release_bonus_and_winnings',
]
const noDepositPolicyDefaults = {
  wallet_mode: 'bonus_first',
  bonus_mode: 'sticky',
  win_mode: 'lock_to_bonus',
  completion_mode: 'release_locked_winnings_and_forfeit_bonus_remainder',
} as const

const form = reactive<AdminBonusPayload>({
  code: '',
  name: '',
  description: null,
  type: 'deposit',
  status: 'draft',
  currency_id: null,
  amount_minor: null,
  percentage: null,
  max_bonus_amount_minor: null,
  min_deposit_amount_minor: null,
  wagering_multiplier: null,
  validity_hours: null,
  wallet_mode: null,
  bonus_mode: null,
  win_mode: null,
  completion_mode: null,
  is_claimable: false,
  bonus_config_json: null,
})

const bonusConfigText = ref('')
const currencies = ref<Currency[]>([])

const isLoading = ref(false)
const isSubmitting = ref(false)
const isDeleting = ref(false)
const isDeactivating = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const headers = computed(() => authHeader.value.Authorization
  ? { Authorization: authHeader.value.Authorization }
  : undefined)

const pageTitle = computed(() => isCreateMode.value ? 'Create Bonus' : `Edit Bonus #${bonusIdParam.value}`)

const applyBonusToForm = (bonus: AdminBonusPayload) => {
  form.code = bonus.code
  form.name = bonus.name
  form.description = bonus.description
  form.type = bonus.type
  form.status = bonus.status
  form.currency_id = bonus.currency_id
  form.amount_minor = bonus.amount_minor
  form.percentage = bonus.percentage
  form.max_bonus_amount_minor = bonus.max_bonus_amount_minor
  form.min_deposit_amount_minor = bonus.min_deposit_amount_minor
  form.wagering_multiplier = bonus.wagering_multiplier
  form.validity_hours = bonus.validity_hours
  form.wallet_mode = bonus.wallet_mode
  form.bonus_mode = bonus.bonus_mode
  form.win_mode = bonus.win_mode
  form.completion_mode = bonus.completion_mode
  form.is_claimable = bonus.is_claimable
  form.bonus_config_json = bonus.bonus_config_json

  bonusConfigText.value = bonus.bonus_config_json
    ? JSON.stringify(bonus.bonus_config_json, null, 2)
    : ''
}

const loadCurrencies = async () => {
  try {
    const response = await $fetch<CurrencyCollectionResponse>('/api/admin/currencies', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      query: {
        per_page: 100,
      },
    })

    currencies.value = response.data ?? []
  } catch (error) {
    console.error(error)
  }
}

const loadBonus = async () => {
  if (isCreateMode.value) {
    return
  }

  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<BonusResponse>(`/api/admin/bonuses/${bonusIdParam.value}`, {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    applyBonusToForm(response.data)
  } catch (error) {
    errorMessage.value = 'Failed to load selected bonus.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const submitBonus = async () => {
  isSubmitting.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    let parsedBonusConfig: Record<string, unknown> | null = null

    if (bonusConfigText.value.trim() !== '') {
      const parsed = JSON.parse(bonusConfigText.value)
      if (parsed === null || typeof parsed !== 'object' || Array.isArray(parsed)) {
        throw new Error('Bonus config must be a JSON object.')
      }

      parsedBonusConfig = parsed as Record<string, unknown>
    }

    const payload = {
      code: form.code.trim(),
      name: form.name.trim(),
      description: form.description && form.description.trim() !== '' ? form.description.trim() : null,
      type: form.type,
      status: form.status,
      currency_id: form.currency_id,
      amount_minor: form.amount_minor,
      percentage: form.percentage,
      max_bonus_amount_minor: form.max_bonus_amount_minor,
      min_deposit_amount_minor: form.min_deposit_amount_minor,
      wagering_multiplier: form.wagering_multiplier,
      validity_hours: form.validity_hours,
      wallet_mode: form.wallet_mode,
      bonus_mode: form.bonus_mode,
      win_mode: form.win_mode,
      completion_mode: form.completion_mode,
      is_claimable: form.is_claimable,
      bonus_config_json: parsedBonusConfig,
    }

    let response: BonusActionResponse

    if (isCreateMode.value) {
      response = await $fetch<BonusActionResponse>('/api/admin/bonuses', {
        method: 'POST',
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        headers: headers.value,
        body: payload,
      })

      successMessage.value = response.message ?? 'Bonus created.'

      const createdId = response.data?.id
      if (createdId) {
        await router.replace(`/bonuses/${createdId}`)
        return
      }
    } else {
      response = await $fetch<BonusActionResponse>(`/api/admin/bonuses/${bonusIdParam.value}`, {
        method: 'PUT',
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        headers: headers.value,
        body: payload,
      })

      successMessage.value = response.message ?? 'Bonus updated.'
      applyBonusToForm(response.data)
    }
  } catch (error: any) {
    const apiMessage = error?.data?.message
    const fallbackMessage = isCreateMode.value
      ? 'Failed to create bonus.'
      : 'Failed to update bonus.'

    errorMessage.value = typeof apiMessage === 'string' && apiMessage.length > 0
      ? apiMessage
      : error?.message || fallbackMessage

    console.error(error)
  } finally {
    isSubmitting.value = false
  }
}

const applyTypeDefaults = (nextType: string) => {
  if (nextType !== 'no_deposit') {
    return
  }

  form.wallet_mode = form.wallet_mode ?? noDepositPolicyDefaults.wallet_mode
  form.bonus_mode = form.bonus_mode ?? noDepositPolicyDefaults.bonus_mode
  form.win_mode = form.win_mode ?? noDepositPolicyDefaults.win_mode
  form.completion_mode = form.completion_mode ?? noDepositPolicyDefaults.completion_mode
}

watch(() => form.type, (nextType) => {
  applyTypeDefaults(nextType)
})

const deactivateBonus = async () => {
  if (isCreateMode.value) {
    return
  }

  const isConfirmed = window.confirm(`Deactivate bonus ${form.name || bonusIdParam.value}?`)
  if (!isConfirmed) {
    return
  }

  isDeactivating.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const response = await $fetch<BonusActionResponse>(`/api/admin/bonuses/${bonusIdParam.value}/deactivate`, {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    successMessage.value = response.message ?? 'Bonus deactivated.'
    applyBonusToForm(response.data)
  } catch (error: any) {
    errorMessage.value = error?.data?.message || 'Failed to deactivate bonus.'
    console.error(error)
  } finally {
    isDeactivating.value = false
  }
}

const deleteBonus = async () => {
  if (isCreateMode.value) {
    return
  }

  const isConfirmed = window.confirm(`Delete bonus ${form.name || bonusIdParam.value}?`)
  if (!isConfirmed) {
    return
  }

  isDeleting.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    await $fetch(`/api/admin/bonuses/${bonusIdParam.value}`, {
      method: 'DELETE',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    await router.push('/bonuses')
  } catch (error: any) {
    errorMessage.value = error?.data?.message || 'Failed to delete bonus.'
    console.error(error)
  } finally {
    isDeleting.value = false
  }
}

onMounted(async () => {
  await loadCurrencies()
  await loadBonus()
})
</script>

<template>
  <section class="space-y-6">
    <div>
      <h1 class="text-2xl font-bold tracking-tight text-white">Bonuses</h1>
      <p class="mt-1 text-sm text-zinc-400">Manage bonus campaigns.</p>
    </div>

    <section class="space-y-6 rounded-xl border border-zinc-800 bg-zinc-900 p-6">
      <header class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-semibold text-white">{{ pageTitle }}</h2>

        <NuxtLink
          to="/bonuses"
          class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
        >
          Back to bonuses
        </NuxtLink>
      </header>

      <div v-if="isLoading" class="text-sm text-zinc-400">
        Loading selected bonus...
      </div>

      <div v-if="errorMessage" class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
        {{ errorMessage }}
      </div>

      <div v-if="successMessage" class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
        {{ successMessage }}
      </div>

      <form class="grid grid-cols-1 gap-4 md:grid-cols-2" @submit.prevent="submitBonus">
        <label class="space-y-1 text-sm text-zinc-300">
          <span>Code</span>
          <input
            v-model="form.code"
            type="text"
            maxlength="191"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            placeholder="welcome_100"
            required
            :disabled="isSubmitting"
          >
        </label>

        <label class="space-y-1 text-sm text-zinc-300">
          <span>Name</span>
          <input
            v-model="form.name"
            type="text"
            maxlength="191"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            placeholder="Welcome Bonus 100%"
            required
            :disabled="isSubmitting"
          >
        </label>

        <label class="space-y-1 text-sm text-zinc-300 md:col-span-2">
          <span>Description</span>
          <textarea
            v-model="form.description"
            rows="2"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            placeholder="Optional description"
            :disabled="isSubmitting"
          />
        </label>

        <label class="space-y-1 text-sm text-zinc-300">
          <span>Type</span>
          <select
            v-model="form.type"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            :disabled="isSubmitting"
          >
            <option v-for="option in typeOptions" :key="option" :value="option">
              {{ option }}
            </option>
          </select>
        </label>

        <label class="space-y-1 text-sm text-zinc-300">
          <span>Status</span>
          <select
            v-model="form.status"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            :disabled="isSubmitting"
          >
            <option v-for="option in statusOptions" :key="option" :value="option">
              {{ option }}
            </option>
          </select>
        </label>

        <label class="space-y-1 text-sm text-zinc-300">
          <span>Currency</span>
          <select
            v-model="form.currency_id"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            :disabled="isSubmitting"
          >
            <option :value="null">No currency</option>
            <option v-for="currency in currencies" :key="currency.id" :value="currency.id">
              {{ currency.code }} - {{ currency.name }}
            </option>
          </select>
        </label>

        <label class="space-y-1 text-sm text-zinc-300">
          <span>Amount Minor</span>
          <input
            v-model.number="form.amount_minor"
            type="number"
            min="0"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            :disabled="isSubmitting"
          >
        </label>

        <label class="space-y-1 text-sm text-zinc-300">
          <span>Percentage</span>
          <input
            v-model.number="form.percentage"
            type="number"
            min="0"
            step="0.01"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            :disabled="isSubmitting"
          >
        </label>

        <label class="space-y-1 text-sm text-zinc-300">
          <span>Max Bonus Amount Minor</span>
          <input
            v-model.number="form.max_bonus_amount_minor"
            type="number"
            min="0"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            :disabled="isSubmitting"
          >
        </label>

        <label class="space-y-1 text-sm text-zinc-300">
          <span>Min Deposit Amount Minor</span>
          <input
            v-model.number="form.min_deposit_amount_minor"
            type="number"
            min="0"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            :disabled="isSubmitting"
          >
        </label>

        <label class="space-y-1 text-sm text-zinc-300">
          <span>Wagering Multiplier</span>
          <input
            v-model.number="form.wagering_multiplier"
            type="number"
            min="0"
            step="0.01"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            :disabled="isSubmitting"
          >
        </label>

        <label class="space-y-1 text-sm text-zinc-300">
          <span>Validity Hours</span>
          <input
            v-model.number="form.validity_hours"
            type="number"
            min="1"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            :disabled="isSubmitting"
          >
        </label>

        <label class="space-y-1 text-sm text-zinc-300">
          <span>Wallet Mode</span>
          <select
            v-model="form.wallet_mode"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            :disabled="isSubmitting"
          >
            <option :value="null">No wallet mode</option>
            <option v-for="option in walletModeOptions" :key="option" :value="option">
              {{ option }}
            </option>
          </select>
        </label>

        <label class="space-y-1 text-sm text-zinc-300">
          <span>Bonus Mode</span>
          <select
            v-model="form.bonus_mode"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            :disabled="isSubmitting"
          >
            <option :value="null">No bonus mode</option>
            <option v-for="option in bonusModeOptions" :key="option" :value="option">
              {{ option }}
            </option>
          </select>
        </label>

        <label class="space-y-1 text-sm text-zinc-300">
          <span>Win Mode</span>
          <select
            v-model="form.win_mode"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            :disabled="isSubmitting"
          >
            <option :value="null">No win mode</option>
            <option v-for="option in winModeOptions" :key="option" :value="option">
              {{ option }}
            </option>
          </select>
        </label>

        <label class="space-y-1 text-sm text-zinc-300">
          <span>Completion Mode</span>
          <select
            v-model="form.completion_mode"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            :disabled="isSubmitting"
          >
            <option :value="null">No completion mode</option>
            <option v-for="option in completionModeOptions" :key="option" :value="option">
              {{ option }}
            </option>
          </select>
        </label>

        <label class="flex items-center gap-3 rounded-md border border-zinc-800 bg-zinc-950/60 px-3 py-3 text-sm text-zinc-300 md:col-span-2">
          <input
            v-model="form.is_claimable"
            type="checkbox"
            class="h-4 w-4 rounded border-zinc-700 bg-zinc-950 text-amber-500 focus:ring-amber-500"
            :disabled="isSubmitting"
          >
          <span>Claimable bonus. If enabled, issued user bonuses start as <code>offered</code> instead of <code>active</code>.</span>
        </label>

        <label class="space-y-1 text-sm text-zinc-300 md:col-span-2">
          <span>Bonus Config JSON</span>
          <textarea
            v-model="bonusConfigText"
            rows="7"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 font-mono text-xs text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            placeholder='{"spins_count": 10}'
            :disabled="isSubmitting"
          />
        </label>

        <div class="md:col-span-2 flex items-center gap-2">
          <button
            type="submit"
            class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-sm font-medium text-emerald-300 hover:bg-emerald-500/20 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="isSubmitting"
          >
            {{ isCreateMode ? 'Create Bonus' : 'Update Bonus' }}
          </button>
        </div>
      </form>

      <section v-if="!isCreateMode" class="rounded-md border border-rose-500/30 bg-rose-500/10 p-4">
        <h3 class="text-sm font-semibold text-rose-200">Danger Zone</h3>
        <p class="mt-2 text-xs text-rose-100/80">
          You can deactivate a bonus to keep it available for history, or delete it to hide it from default lists.
        </p>

        <div class="mt-3 flex flex-wrap items-center gap-2">
          <button
            type="button"
            class="rounded-md border border-amber-500/40 bg-amber-500/20 px-4 py-2 text-sm font-medium text-amber-200 hover:bg-amber-500/30 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="isDeactivating || isSubmitting"
            @click="deactivateBonus"
          >
            {{ isDeactivating ? 'Deactivating Bonus...' : 'Deactivate Bonus' }}
          </button>

          <button
            type="button"
            class="rounded-md border border-rose-500/40 bg-rose-500/20 px-4 py-2 text-sm font-medium text-rose-200 hover:bg-rose-500/30 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="isDeleting || isSubmitting"
            @click="deleteBonus"
          >
            {{ isDeleting ? 'Deleting Bonus...' : 'Delete Bonus' }}
          </button>
        </div>
      </section>
    </section>
  </section>
</template>
