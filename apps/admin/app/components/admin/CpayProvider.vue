<script setup lang="ts">
import CpayGeneralTab from './CpayGeneralTab.vue'
import CpayCurrenciesTab from './CpayCurrenciesTab.vue'
import CpayRoutesTab from './CpayRoutesTab.vue'

type CpayConfig = {
  base_url: string
  public_key: string
  private_key?: string
  timeout: number
  verify_ssl: boolean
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
    cpay?: CpayConfig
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
    cpay: {
      base_url: string
      public_key: string
      private_key?: string
      timeout: number
      verify_ssl: boolean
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

type CpayTabKey = 'general' | 'currencies' | 'routes'

const tabs: Array<{ key: CpayTabKey; label: string }> = [
  { key: 'general', label: 'General' },
  { key: 'currencies', label: 'Currencies' },
  { key: 'routes', label: 'Routes' },
]

const activeTab = ref<CpayTabKey>('general')

const name = ref('')
const displayName = ref('')
const depositDescription = ref('')
const withdrawalDescription = ref('')
const displayIcon = ref('')
const sortOrder = ref(0)
const slug = ref('')
const type = ref('payment')
const isActive = ref(true)
const baseUrl = ref('')
const publicKey = ref('')
const privateKey = ref('')
const timeout = ref(10)
const verifySsl = ref(true)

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
  baseUrl.value = value.config?.cpay?.base_url ?? ''
  publicKey.value = value.config?.cpay?.public_key ?? ''
  privateKey.value = ''
  timeout.value = value.config?.cpay?.timeout ?? 10
  verifySsl.value = value.config?.cpay?.verify_ssl ?? true
}

watch(
  () => props.provider,
  (value) => {
    applyProvider(value)
  },
  { immediate: true },
)

const saveProvider = () => {
  const cpayConfig: ProviderUpdatePayload['config']['cpay'] = {
    base_url: baseUrl.value,
    public_key: publicKey.value,
    timeout: timeout.value,
    verify_ssl: verifySsl.value,
  }

  if (privateKey.value.trim() !== '') {
    cpayConfig.private_key = privateKey.value.trim()
  }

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
      cpay: cpayConfig,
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

    <CpayGeneralTab
      v-if="activeTab === 'general'"
      :name="name"
      :display-name="displayName"
      :deposit-description="depositDescription"
      :withdrawal-description="withdrawalDescription"
      :display-icon="displayIcon"
      :sort-order="sortOrder"
      :slug="slug"
      :type="type"
      :is-active="isActive"
      :base-url="baseUrl"
      :public-key="publicKey"
      :private-key="privateKey"
      :timeout="timeout"
      :verify-ssl="verifySsl"
      :is-saving="isSaving"
      @update:is-active="isActive = $event"
      @update:display-name="displayName = $event"
      @update:deposit-description="depositDescription = $event"
      @update:withdrawal-description="withdrawalDescription = $event"
      @update:display-icon="displayIcon = $event"
      @update:sort-order="sortOrder = $event"
      @update:base-url="baseUrl = $event"
      @update:public-key="publicKey = $event"
      @update:private-key="privateKey = $event"
      @update:timeout="timeout = $event"
      @update:verify-ssl="verifySsl = $event"
      @save="saveProvider"
    />

    <CpayCurrenciesTab v-else-if="activeTab === 'currencies'" />
    <CpayRoutesTab v-else />
  </div>
</template>
