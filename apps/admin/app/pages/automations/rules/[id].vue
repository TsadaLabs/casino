<script setup lang="ts">
import AutomationsSectionLayout from '~/components/admin/AutomationsSectionLayout.vue'
import RuleBasicsFields from '~/components/admin/rules/RuleBasicsFields.vue'
import RuleConditionsEditor from '~/components/admin/rules/RuleConditionsEditor.vue'
import RuleOutcomePayloadEditor from '~/components/admin/rules/RuleOutcomePayloadEditor.vue'

definePageMeta({
  layout: 'dashboard',
})

type RulePayload = {
  id?: number
  name: string
  code: string
  description: string | null
  entity_type: string
  trigger_type: string
  event_type: string | null
  conditions_json: Record<string, unknown>
  is_active: boolean
  priority: number
  cooldown_seconds: number
  outcome_type: string | null
  outcome_payload_json: Record<string, unknown> | null
}

type RuleResponse = {
  data: RulePayload
}

type RuleActionResponse = {
  message?: string
  data: RulePayload
}

type EventTypeCollectionResponse = {
  data: Array<{
    event_type: string
    analytics_only?: boolean
  }>
}

type TagCollectionResponse = {
  data: Array<{
    code: string
    name: string
    is_active: boolean
  }>
}

type BonusCollectionResponse = {
  data: Array<{
    id: number
    code: string
    name: string
    status: string
    type: string
  }>
}

type EventFieldConditionItem = {
  type: 'event_field'
  field: string
  operator: string
  value: string
}

type UniqueEventConditionItem = {
  type: 'unique_user_event'
  event_type: string
  period_days: number
  max_occurrences: number
}

type ConditionItem = EventFieldConditionItem | UniqueEventConditionItem

const LEGACY_OUTCOME_TYPE_ADD_USER_TO_SEGMENT = 'add_user_to_segment'

const route = useRoute()
const router = useRouter()
const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const ruleIdParam = computed(() => String(route.params.id ?? ''))
const isCreateMode = computed(() => ruleIdParam.value === 'new')

const isLoading = ref(false)
const isSubmitting = ref(false)
const isDeleting = ref(false)
const errorMessage = ref('')
const successMessage = ref('')
const knownEventTypes = ref<string[]>([])
const knownTagCodes = ref<string[]>([])
const knownBonuses = ref<Array<{ value: string, label: string }>>([])

const entityTypeOptions = ['user']
const triggerTypeOptions = ['event', 'scheduled', 'manual']
const outcomeTypeOptions = ['assign_tag', 'remove_tag', 'trigger_action', 'create_bonus_candidate']
const conditionGroupOperatorOptions = ['AND', 'OR']
const conditionEventFieldOptions: EventFieldConditionItem['field'][] = ['event_type']
const conditionEventOperatorOptions: EventFieldConditionItem['operator'][] = ['equals', 'not_equals']

const form = reactive<RulePayload>({
  name: '',
  code: '',
  description: null,
  entity_type: 'user',
  trigger_type: 'event',
  event_type: null,
  conditions_json: {
    id: 'cond.group.root',
    type: 'group',
    enabled: true,
    negate: false,
    params: {
      operator: 'AND',
      conditions: [],
    },
  },
  is_active: true,
  priority: 100,
  cooldown_seconds: 0,
  outcome_type: 'assign_tag',
  outcome_payload_json: {
    tag_code: '',
  },
})

const conditionGroupOperator = ref('AND')
const conditions = ref<ConditionItem[]>([
  {
    type: 'event_field',
    field: 'event_type',
    operator: 'equals',
    value: '',
  },
  {
    type: 'unique_user_event',
    event_type: '',
    period_days: 36500,
    max_occurrences: 1,
  },
])
const selectedOutcomePayloadKey = ref('tag_code')
const selectedOutcomePayloadValue = ref('')

const headers = computed(() => authHeader.value.Authorization
  ? { Authorization: authHeader.value.Authorization }
  : undefined)

const pageTitle = computed(() => isCreateMode.value ? 'Create Rule' : `Edit Rule #${ruleIdParam.value}`)

const previewRule = computed(() => ({
  id: isCreateMode.value ? null : Number(ruleIdParam.value),
  ...form,
}))

const isCustomEntityType = computed(() => !entityTypeOptions.includes(form.entity_type))
const isCustomTriggerType = computed(() => !triggerTypeOptions.includes(form.trigger_type))
const isCustomOutcomeType = computed(() => Boolean(form.outcome_type) && !outcomeTypeOptions.includes(form.outcome_type as string))
const isCustomEventType = computed(() => Boolean(form.event_type) && !knownEventTypes.value.includes(form.event_type as string))

const resolvedEntityTypeOptions = computed(() => isCustomEntityType.value
  ? [form.entity_type, ...entityTypeOptions]
  : entityTypeOptions)

const resolvedTriggerTypeOptions = computed(() => isCustomTriggerType.value
  ? [form.trigger_type, ...triggerTypeOptions]
  : triggerTypeOptions)

const resolvedOutcomeTypeOptions = computed(() => {
  if (isCustomOutcomeType.value && form.outcome_type) {
    return [form.outcome_type, ...outcomeTypeOptions]
  }

  return outcomeTypeOptions
})

const resolvedEventTypeOptions = computed(() => {
  if (isCustomEventType.value && form.event_type) {
    return [form.event_type, ...knownEventTypes.value]
  }

  return knownEventTypes.value
})

const baseOutcomePayloadKeyOptions = computed(() => {
  if (form.outcome_type === 'create_bonus_candidate') {
    return ['bonus_id']
  }

  if (form.outcome_type === 'trigger_action') {
    return ['action']
  }

  if (form.outcome_type === 'assign_tag' || form.outcome_type === 'remove_tag') {
    return ['tag_code']
  }

  return ['tag_code', 'bonus_id', 'action']
})

const outcomePayloadKeyOptions = computed(() => {
  if (
    selectedOutcomePayloadKey.value !== ''
    && !baseOutcomePayloadKeyOptions.value.includes(selectedOutcomePayloadKey.value)
  ) {
    return [selectedOutcomePayloadKey.value, ...baseOutcomePayloadKeyOptions.value]
  }

  return baseOutcomePayloadKeyOptions.value
})

const outcomePayloadValueOptions = computed(() => {
  if (selectedOutcomePayloadKey.value === 'tag_code') {
    return knownTagCodes.value.map(code => ({
      value: code,
      label: code,
    }))
  }

  if (selectedOutcomePayloadKey.value === 'bonus_id') {
    return knownBonuses.value
  }

  return []
})

const payloadValueMode = computed<'select' | 'text'>(() => {
  if (selectedOutcomePayloadKey.value === 'tag_code' || selectedOutcomePayloadKey.value === 'bonus_id') {
    return 'select'
  }

  return 'text'
})

const payloadValuePlaceholder = computed(() => {
  if (selectedOutcomePayloadKey.value === 'action') {
    return 'Enter action name'
  }

  if (selectedOutcomePayloadKey.value === 'bonus_id') {
    return 'Select bonus'
  }

  if (selectedOutcomePayloadKey.value === 'tag_code') {
    return 'Select tag'
  }

  return 'Enter value'
})

const syncConditionsFromSelectors = () => {
  form.conditions_json = {
    id: 'cond.group.root',
    type: 'group',
    enabled: true,
    negate: false,
    params: {
      operator: conditionGroupOperator.value,
      conditions: conditions.value.map((condition, index) => {
      if (condition.type === 'event_field') {
        return {
          type: 'event_field',
          id: `cond.event_field.${index + 1}`,
          enabled: true,
          negate: false,
          params: {
            field: condition.field,
            operator: condition.operator,
            value: condition.value,
          },
        }
      }

      return {
        type: 'unique_user_event',
        id: `cond.unique_user_event.${index + 1}`,
        enabled: true,
        negate: false,
        params: {
          event_type: condition.event_type,
          period: {
            value: Number(condition.period_days || 1),
            unit: 'days',
          },
          max_occurrences: Number(condition.max_occurrences || 0),
        },
      }
      }),
    },
  }
}

const applyRuleToForm = (rule: RulePayload) => {
  form.name = rule.name
  form.code = rule.code
  form.description = rule.description
  form.entity_type = rule.entity_type
  form.trigger_type = rule.trigger_type
  form.event_type = rule.event_type
  form.conditions_json = (rule.conditions_json ?? {}) as Record<string, unknown>
  form.is_active = rule.is_active
  form.priority = Number(rule.priority ?? 100)
  form.cooldown_seconds = Number(rule.cooldown_seconds ?? 0)
  const normalizedOutcomeType = rule.outcome_type === LEGACY_OUTCOME_TYPE_ADD_USER_TO_SEGMENT
    ? 'assign_tag'
    : rule.outcome_type

  form.outcome_type = normalizedOutcomeType
  form.outcome_payload_json = rule.outcome_payload_json

  const loadedConditions = form.conditions_json
  const loadedParams = loadedConditions.params ?? null
  const groupOperator = typeof loadedParams === 'object' && loadedParams !== null
    ? String((loadedParams as Record<string, unknown>).operator ?? 'AND')
    : String(loadedConditions.operator ?? 'AND')

  const nestedConditionsRaw = typeof loadedParams === 'object' && loadedParams !== null
    ? (loadedParams as Record<string, unknown>).conditions
    : loadedConditions.conditions

  const nestedConditions = Array.isArray(nestedConditionsRaw) ? nestedConditionsRaw : []

  conditionGroupOperator.value = groupOperator

  const parsedConditions: ConditionItem[] = []
  for (const item of nestedConditions) {
    if (item === null || typeof item !== 'object') {
      continue
    }

    const typedItem = item as Record<string, unknown>
    if (typedItem.type === 'event_field') {
      const params = (typedItem.params ?? typedItem) as Record<string, unknown>
      parsedConditions.push({
        type: 'event_field',
        field: String(params.field ?? 'event_type'),
        operator: String(params.operator ?? 'equals'),
        value: String(params.value ?? rule.event_type ?? ''),
      })
      continue
    }

    if (typedItem.type === 'unique_user_event' || typedItem.type === 'unique_event') {
      const params = (typedItem.params ?? typedItem) as Record<string, unknown>
      const period = (params.period ?? null) as Record<string, unknown> | null
      parsedConditions.push({
        type: 'unique_user_event',
        event_type: String(params.event_type ?? rule.event_type ?? ''),
        period_days: Number(period?.value ?? params.period_days ?? 36500),
        max_occurrences: Number(params.max_occurrences ?? 1),
      })
    }
  }

  if (parsedConditions.length > 0) {
    conditions.value = parsedConditions
  } else {
    conditions.value = [
      {
        type: 'event_field',
        field: 'event_type',
        operator: 'equals',
        value: rule.event_type ?? '',
      },
      {
        type: 'unique_user_event',
        event_type: rule.event_type ?? '',
        period_days: 36500,
        max_occurrences: 1,
      },
    ]
  }

  const payloadEntries = Object.entries(form.outcome_payload_json ?? {})
  if (payloadEntries.length > 0) {
    const [firstKey, firstValue] = payloadEntries[0] ?? ['', '']
    selectedOutcomePayloadKey.value = firstKey
    selectedOutcomePayloadValue.value = String(firstValue ?? '')
  } else {
    selectedOutcomePayloadKey.value = form.outcome_type === 'create_bonus_candidate'
      ? 'bonus_id'
      : form.outcome_type === 'trigger_action'
        ? 'action'
        : 'tag_code'
    selectedOutcomePayloadValue.value = ''
  }
}

const loadRule = async () => {
  if (isCreateMode.value) {
    return
  }

  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<RuleResponse>(`/api/admin/rules/${ruleIdParam.value}`, {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    applyRuleToForm(response.data)
  } catch (error) {
    errorMessage.value = 'Failed to load selected rule.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const loadKnownEventTypes = async () => {
  try {
    const response = await $fetch<EventTypeCollectionResponse>('/api/admin/events/types', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    knownEventTypes.value = Array.from(new Set((response.data ?? []).filter(item => !item.analytics_only).map(item => item.event_type)))
  } catch (error) {
    console.error(error)
  }
}

const loadKnownTagCodes = async () => {
  try {
    const response = await $fetch<TagCollectionResponse>('/api/admin/tags', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      query: {
        per_page: 100,
        is_active: 1,
      },
    })

    knownTagCodes.value = Array.from(new Set((response.data ?? []).map(item => item.code)))
  } catch (error) {
    console.error(error)
  }
}

const loadKnownBonuses = async () => {
  try {
    const response = await $fetch<BonusCollectionResponse>('/api/admin/bonuses', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      query: {
        per_page: 100,
        status: 'active',
      },
    })

    knownBonuses.value = (response.data ?? []).map(bonus => ({
      value: String(bonus.id),
      label: `${bonus.code} / ${bonus.name}`,
    }))
  } catch (error) {
    console.error(error)
  }
}

const syncOutcomePayloadFromSelectors = () => {
  const key = selectedOutcomePayloadKey.value.trim()
  const value = selectedOutcomePayloadValue.value.trim()

  if (key === '') {
    form.outcome_payload_json = null
    return
  }

  if (value === '') {
    form.outcome_payload_json = null
    return
  }

  form.outcome_payload_json = {
    [key]: key === 'bonus_id' ? Number(value) : value,
  }
}

const submitRule = async () => {
  isSubmitting.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    syncConditionsFromSelectors()
    syncOutcomePayloadFromSelectors()

    const payload = {
      name: form.name,
      code: form.code,
      description: form.description,
      entity_type: form.entity_type,
      trigger_type: form.trigger_type,
      event_type: form.event_type && form.event_type !== '' ? form.event_type : null,
      conditions_json: form.conditions_json,
      is_active: form.is_active,
      priority: form.priority,
      cooldown_seconds: form.cooldown_seconds,
      outcome_type: form.outcome_type && form.outcome_type !== '' ? form.outcome_type : null,
      outcome_payload_json: form.outcome_payload_json,
    }

    let response: RuleActionResponse

    if (isCreateMode.value) {
      response = await $fetch<RuleActionResponse>('/api/admin/rules', {
        method: 'POST',
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        headers: headers.value,
        body: payload,
      })

      successMessage.value = response.message ?? 'Rule created.'

      const createdId = response.data?.id
      if (createdId) {
        await router.replace(`/automations/rules/${createdId}`)
        return
      }
    } else {
      response = await $fetch<RuleActionResponse>(`/api/admin/rules/${ruleIdParam.value}`, {
        method: 'PUT',
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        headers: headers.value,
        body: payload,
      })

      successMessage.value = response.message ?? 'Rule updated.'
      applyRuleToForm(response.data)
    }
  } catch (error: unknown) {
    const fallbackMessage = isCreateMode.value
      ? 'Failed to create rule.'
      : 'Failed to update rule.'

    const message = typeof error === 'object' && error !== null && 'data' in error
      ? String((error as { data?: { message?: string } }).data?.message ?? fallbackMessage)
      : fallbackMessage

    errorMessage.value = message
    console.error(error)
  } finally {
    isSubmitting.value = false
  }
}

const deleteRule = async () => {
  if (isCreateMode.value) {
    return
  }

  const isConfirmed = window.confirm(`Delete rule ${form.name || ruleIdParam.value}?`)
  if (!isConfirmed) {
    return
  }

  isDeleting.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    await $fetch(`/api/admin/rules/${ruleIdParam.value}`, {
      method: 'DELETE',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    await router.push('/automations/rules')
  } catch (error: unknown) {
    errorMessage.value = 'Failed to delete rule.'
    console.error(error)
  } finally {
    isDeleting.value = false
  }
}

onMounted(async () => {
  await loadKnownEventTypes()
  await loadKnownTagCodes()
  await loadKnownBonuses()
  await loadRule()
})

watch(() => form.outcome_type, (nextOutcomeType) => {
  const defaultKey = nextOutcomeType === 'create_bonus_candidate'
    ? 'bonus_id'
    : nextOutcomeType === 'trigger_action'
      ? 'action'
      : nextOutcomeType === 'assign_tag' || nextOutcomeType === 'remove_tag'
        ? 'tag_code'
        : ''

  if (defaultKey !== '' && !baseOutcomePayloadKeyOptions.value.includes(selectedOutcomePayloadKey.value)) {
    selectedOutcomePayloadKey.value = defaultKey
    selectedOutcomePayloadValue.value = ''
    syncOutcomePayloadFromSelectors()
  }
})

watch(
  [
    conditionGroupOperator,
    conditions,
  ],
  () => {
    syncConditionsFromSelectors()
  },
  { deep: true },
)

watch([selectedOutcomePayloadKey, selectedOutcomePayloadValue], () => {
  syncOutcomePayloadFromSelectors()
})
</script>

<template>
  <AutomationsSectionLayout>
    <section class="space-y-6 rounded-xl border border-zinc-800 bg-zinc-900 p-6">
      <header class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-semibold text-white">{{ pageTitle }}</h2>

        <NuxtLink
          to="/automations/rules"
          class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
        >
          Back to rules
        </NuxtLink>
      </header>

      <div v-if="isLoading" class="text-sm text-zinc-400">
        Loading selected rule...
      </div>

      <div v-if="errorMessage" class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
        {{ errorMessage }}
      </div>

      <div v-if="successMessage" class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
        {{ successMessage }}
      </div>

      <form class="grid grid-cols-1 gap-4 md:grid-cols-2" @submit.prevent="submitRule">
        <RuleBasicsFields
          :form="form"
          :is-submitting="isSubmitting"
          :resolved-entity-type-options="resolvedEntityTypeOptions"
          :resolved-trigger-type-options="resolvedTriggerTypeOptions"
          :resolved-event-type-options="resolvedEventTypeOptions"
          :resolved-outcome-type-options="resolvedOutcomeTypeOptions"
          :is-custom-entity-type="isCustomEntityType"
          :is-custom-trigger-type="isCustomTriggerType"
          :is-custom-event-type="isCustomEventType"
          :is-custom-outcome-type="isCustomOutcomeType"
        />

        <RuleConditionsEditor
          v-model:group-operator="conditionGroupOperator"
          v-model:conditions="conditions"
          :is-submitting="isSubmitting"
          :condition-group-operator-options="conditionGroupOperatorOptions"
          :condition-event-field-options="conditionEventFieldOptions"
          :condition-event-operator-options="conditionEventOperatorOptions"
          :known-event-types="knownEventTypes"
        />

        <RuleOutcomePayloadEditor
          v-model:payload-key="selectedOutcomePayloadKey"
          v-model:payload-value="selectedOutcomePayloadValue"
          :is-submitting="isSubmitting"
          :outcome-payload-key-options="outcomePayloadKeyOptions"
          :outcome-payload-value-options="outcomePayloadValueOptions"
          :payload-value-mode="payloadValueMode"
          :payload-value-placeholder="payloadValuePlaceholder"
        />

        <div class="md:col-span-2 flex items-center gap-2">
          <button
            type="submit"
            class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-sm font-medium text-emerald-300 hover:bg-emerald-500/20 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="isSubmitting"
          >
            {{ isCreateMode ? 'Create Rule' : 'Update Rule' }}
          </button>
        </div>
      </form>

      <section v-if="!isCreateMode" class="rounded-md border border-rose-500/30 bg-rose-500/10 p-4">
        <h3 class="text-sm font-semibold text-rose-200">Danger Zone</h3>
        <p class="mt-2 text-xs text-rose-100/80">
          Deleting a rule hides it from admin rule lists and stops future execution.
        </p>
        <button
          type="button"
          class="mt-3 rounded-md border border-rose-500/40 bg-rose-500/20 px-4 py-2 text-sm font-medium text-rose-200 hover:bg-rose-500/30 disabled:cursor-not-allowed disabled:opacity-50"
          :disabled="isDeleting || isSubmitting"
          @click="deleteRule"
        >
          {{ isDeleting ? 'Deleting Rule...' : 'Delete Rule' }}
        </button>
      </section>

      <section class="rounded-md border border-zinc-800 bg-zinc-950/40 p-4">
        <h3 class="text-sm font-semibold text-zinc-200">Selected Rule Preview</h3>
        <pre class="mt-3 overflow-auto rounded border border-zinc-700 bg-zinc-950 p-3 text-xs text-zinc-200">{{ JSON.stringify(previewRule, null, 2) }}</pre>
      </section>
    </section>
  </AutomationsSectionLayout>
</template>
