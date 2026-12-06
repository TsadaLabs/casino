<script setup lang="ts">
import DummyRoutesTab from './DummyRoutesTab.vue'
import PaymentProviderDisplayFields from './PaymentProviderDisplayFields.vue'

type DummyConfig = {
  mode: string
  auto_confirm_deposit: boolean
  auto_confirm_withdrawal: boolean
}

type Provider = {
  id: number
  name: string
  display_name: string | null
  deposit_description: string | null
  withdrawal_description: string | null
  display_icon: string | null
  sort_order: number
  slug: string
  type: string
  is_active: boolean
  config: {
    dummy?: DummyConfig
  } | null
}

type ProviderUpdatePayload = {
  name: string
  display_name: string | null
  deposit_description: string | null
  withdrawal_description: string | null
  display_icon: string | null
  sort_order: number
  slug: string
  type: string
  is_active: boolean
  config: {
    dummy: DummyConfig
  }
}

const props = defineProps<{
  provider: Provider
  isSaving: boolean
}>()

const emit = defineEmits<{
  save: [payload: ProviderUpdatePayload]
}>()

type DummyTabKey = 'general' | 'routes'

const tabs: Array<{ key: DummyTabKey; label: string }> = [
  { key: 'general', label: 'General' },
  { key: 'routes', label: 'Routes' },
]

const activeTab = ref<DummyTabKey>('general')

const name = ref('')
const displayName = ref('')
const depositDescription = ref('')
const withdrawalDescription = ref('')
const displayIcon = ref('')
const sortOrder = ref(0)
const slug = ref('')
const type = ref('payment')
const isActive = ref(true)
const mode = ref('manual')
const autoConfirmDeposit = ref(true)
const autoConfirmWithdrawal = ref(true)

const applyProvider = (value: Provider) => {
  name.value = value.name
  displayName.value = value.display_name ?? ''
  depositDescription.value = value.deposit_description ?? ''
  withdrawalDescription.value = value.withdrawal_description ?? ''
  displayIcon.value = value.display_icon ?? ''
  sortOrder.value = value.sort_order ?? 0
  slug.value = value.slug
  type.value = value.type
  isActive.value = value.is_active
  mode.value = value.config?.dummy?.mode ?? 'manual'
  autoConfirmDeposit.value = value.config?.dummy?.auto_confirm_deposit ?? true
  autoConfirmWithdrawal.value = value.config?.dummy?.auto_confirm_withdrawal ?? true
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
    display_name: displayName.value.trim() || null,
    deposit_description: depositDescription.value.trim() || null,
    withdrawal_description: withdrawalDescription.value.trim() || null,
    display_icon: displayIcon.value.trim() || null,
    sort_order: sortOrder.value,
    slug: slug.value,
    type: type.value,
    is_active: isActive.value,
    config: {
      dummy: {
        mode: mode.value,
        auto_confirm_deposit: autoConfirmDeposit.value,
        auto_confirm_withdrawal: autoConfirmWithdrawal.value,
      },
    },
  })
}
</script>

<template>
  <div class="space-y-6">
    <nav class="flex flex-wrap gap-2 rounded-xl border border-zinc-800 bg-zinc-950/40 p-3">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        type="button"
        :class="[
          'rounded-md px-3 py-2 text-sm font-medium transition-colors',
          activeTab === tab.key
            ? 'bg-amber-500 text-white'
            : 'text-zinc-300 hover:bg-zinc-800 hover:text-white',
        ]"
        @click="activeTab = tab.key"
      >
        {{ tab.label }}
      </button>
    </nav>

    <template v-if="activeTab === 'general'">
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

    <PaymentProviderDisplayFields
      :display-name="displayName"
      :deposit-description="depositDescription"
      :withdrawal-description="withdrawalDescription"
      :display-icon="displayIcon"
      :sort-order="sortOrder"
      @update:display-name="displayName = $event"
      @update:deposit-description="depositDescription = $event"
      @update:withdrawal-description="withdrawalDescription = $event"
      @update:display-icon="displayIcon = $event"
      @update:sort-order="sortOrder = $event"
    />

    <div class="space-y-4 rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
      <h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-300">Dummy Configuration</h3>

      <div class="space-y-2">
        <label class="text-sm font-medium text-zinc-300" for="dummy-mode">Mode</label>
        <select
          id="dummy-mode"
          v-model="mode"
          class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
        >
          <option value="manual">manual</option>
        </select>
      </div>

      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div class="flex items-center justify-between rounded-md border border-zinc-800 bg-zinc-900 px-4 py-3">
          <div>
            <p class="text-sm font-medium text-zinc-200">Auto confirm deposit</p>
            <p class="text-xs text-zinc-500">Keeps current test behavior configurable.</p>
          </div>
          <input
            v-model="autoConfirmDeposit"
            type="checkbox"
            class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500"
          >
        </div>

        <div class="flex items-center justify-between rounded-md border border-zinc-800 bg-zinc-900 px-4 py-3">
          <div>
            <p class="text-sm font-medium text-zinc-200">Auto confirm withdrawal</p>
            <p class="text-xs text-zinc-500">Controls the simplified withdrawal behavior.</p>
          </div>
          <input
            v-model="autoConfirmWithdrawal"
            type="checkbox"
            class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500"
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
    </template>

    <DummyRoutesTab v-else />
  </div>
</template>
