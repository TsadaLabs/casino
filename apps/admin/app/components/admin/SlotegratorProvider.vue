<script setup lang="ts">
import SlotegratorGamesTab from './SlotegratorGamesTab.vue'
import SlotegratorTagsTab from './SlotegratorTagsTab.vue'
import SlotegratorCatalogLinkTab from './SlotegratorCatalogLinkTab.vue'
import SlotegratorLimitsTab from './SlotegratorLimitsTab.vue'
import SlotegratorValidationTab from './SlotegratorValidationTab.vue'

type SlotegratorConfig = {
  base_url: string
  merchant_id: string
  merchant_key?: string
  timeout: number
  verify_ssl: boolean
}

type Provider = {
  id: number
  name: string
  slug: string
  type: string
  is_active: boolean
  config: {
    slotegrator?: SlotegratorConfig
  } | null
}

type ProviderUpdatePayload = {
  name: string
  slug: string
  type: string
  is_active: boolean
  config: {
    slotegrator: Record<string, string | number | boolean>
  }
}

const props = defineProps<{
  provider: Provider
  isSaving: boolean
}>()

const emit = defineEmits<{
  save: [payload: ProviderUpdatePayload]
}>()

type SlotegratorTabKey =
  | 'general'
  | 'games'
  | 'tags'
  | 'catalog-link'
  | 'limits'
  | 'jackpots'
  | 'free-spins'
  | 'free-vouchers'
  | 'validation'

const tabs: Array<{ key: SlotegratorTabKey; label: string }> = [
  { key: 'general', label: 'General' },
  { key: 'games', label: 'Games' },
  { key: 'tags', label: 'Tags' },
  { key: 'catalog-link', label: 'Catalog Link' },
  { key: 'limits', label: 'Limits' },
  { key: 'jackpots', label: 'Jackpots' },
  { key: 'free-spins', label: 'Free Spins' },
  { key: 'free-vouchers', label: 'Free Vouchers' },
  { key: 'validation', label: 'Validation' },
]

const activeTab = ref<SlotegratorTabKey>('general')
const activeTabLabel = computed(() => tabs.find(tab => tab.key === activeTab.value)?.label ?? 'Section')

const name = ref('')
const slug = ref('')
const type = ref('game')
const isActive = ref(true)
const slotegratorBaseUrl = ref('')
const slotegratorMerchantId = ref('')
const slotegratorMerchantKey = ref('')
const slotegratorTimeout = ref(10)
const slotegratorVerifySsl = ref(true)

const applyProvider = (value: Provider) => {
  name.value = value.name
  slug.value = value.slug
  type.value = value.type
  isActive.value = value.is_active

  slotegratorBaseUrl.value = value.config?.slotegrator?.base_url ?? ''
  slotegratorMerchantId.value = value.config?.slotegrator?.merchant_id ?? ''
  slotegratorMerchantKey.value = ''
  slotegratorTimeout.value = value.config?.slotegrator?.timeout ?? 10
  slotegratorVerifySsl.value = value.config?.slotegrator?.verify_ssl ?? true
}

watch(
  () => props.provider,
  (value) => {
    applyProvider(value)
  },
  { immediate: true },
)

const saveProvider = () => {
  const slotegratorConfig: Record<string, string | number | boolean> = {
    base_url: slotegratorBaseUrl.value,
    merchant_id: slotegratorMerchantId.value,
    timeout: slotegratorTimeout.value,
    verify_ssl: slotegratorVerifySsl.value,
  }

  if (slotegratorMerchantKey.value.trim() !== '') {
    slotegratorConfig.merchant_key = slotegratorMerchantKey.value.trim()
  }

  emit('save', {
    name: name.value,
    slug: slug.value,
    type: type.value,
    is_active: isActive.value,
    config: {
      slotegrator: slotegratorConfig,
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
        <h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-300">Slotegrator config</h3>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div class="space-y-2 md:col-span-2">
            <label class="text-sm font-medium text-zinc-300" for="slot-base-url">Base URL</label>
            <input
              id="slot-base-url"
              v-model="slotegratorBaseUrl"
              type="url"
              class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
            >
          </div>

          <div class="space-y-2">
            <label class="text-sm font-medium text-zinc-300" for="slot-merchant-id">Merchant ID</label>
            <input
              id="slot-merchant-id"
              v-model="slotegratorMerchantId"
              type="text"
              class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
            >
          </div>

          <div class="space-y-2">
            <label class="text-sm font-medium text-zinc-300" for="slot-merchant-key">Merchant Key</label>
            <input
              id="slot-merchant-key"
              v-model="slotegratorMerchantKey"
              type="password"
              placeholder="Leave empty to keep current key"
              class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
            >
          </div>

          <div class="space-y-2">
            <label class="text-sm font-medium text-zinc-300" for="slot-timeout">Timeout (seconds)</label>
            <input
              id="slot-timeout"
              v-model.number="slotegratorTimeout"
              type="number"
              min="1"
              max="120"
              class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white"
            >
          </div>

          <div class="flex items-center justify-between rounded-md border border-zinc-800 bg-zinc-900 px-4 py-3">
            <div>
              <p class="text-sm font-medium text-zinc-200">Verify SSL</p>
              <p class="text-xs text-zinc-500">Enable TLS certificate verification</p>
            </div>
            <input
              v-model="slotegratorVerifySsl"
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

    <SlotegratorGamesTab v-else-if="activeTab === 'games'" />
    <SlotegratorTagsTab v-else-if="activeTab === 'tags'" />
    <SlotegratorCatalogLinkTab v-else-if="activeTab === 'catalog-link'" />
    <SlotegratorLimitsTab v-else-if="activeTab === 'limits'" />
    <SlotegratorValidationTab v-else-if="activeTab === 'validation'" />

    <div
      v-else
      class="rounded-lg border border-zinc-800 bg-zinc-950/40 p-4 text-sm text-zinc-400"
    >
      {{ activeTabLabel }} settings for this provider will be available here.
    </div>
  </div>
</template>
