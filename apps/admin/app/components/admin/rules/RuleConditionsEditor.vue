<script setup lang="ts">
import RuleConditionEventFieldItem from '~/components/admin/rules/RuleConditionEventFieldItem.vue'
import RuleConditionUniqueEventItem from '~/components/admin/rules/RuleConditionUniqueEventItem.vue'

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

defineProps<{
  isSubmitting: boolean
  conditionGroupOperatorOptions: string[]
  conditionEventFieldOptions: string[]
  conditionEventOperatorOptions: string[]
  knownEventTypes: string[]
}>()

const groupOperator = defineModel<string>('groupOperator', { required: true })
const conditions = defineModel<ConditionItem[]>('conditions', { required: true })

const conditionTypeOptions: Array<ConditionItem['type']> = ['event_field', 'unique_user_event']

const addCondition = () => {
  conditions.value.push({
    type: 'event_field',
    field: 'event_type',
    operator: 'equals',
    value: '',
  })
}

const removeCondition = (index: number) => {
  if (conditions.value.length <= 1) {
    return
  }

  conditions.value.splice(index, 1)
}

const changeConditionType = (index: number, type: ConditionItem['type']) => {
  if (type === 'event_field') {
    conditions.value.splice(index, 1, {
      type: 'event_field',
      field: 'event_type',
      operator: 'equals',
      value: '',
    })

    return
  }

  conditions.value.splice(index, 1, {
    type: 'unique_user_event',
    event_type: '',
    period_days: 36500,
    max_occurrences: 1,
  })
}
</script>

<template>
  <div class="md:col-span-2 rounded-md border border-zinc-800 bg-zinc-950/30 p-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h3 class="text-sm font-semibold text-zinc-200">conditions_json</h3>
      <button
        type="button"
        class="rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-200 hover:bg-zinc-800"
        :disabled="isSubmitting"
        @click="addCondition"
      >
        Add Condition
      </button>
    </div>

    <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
      <label class="space-y-2">
        <span class="text-xs uppercase tracking-wide text-zinc-500">Group Operator</span>
        <select
          v-model="groupOperator"
          class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
          :disabled="isSubmitting"
        >
          <option
            v-for="operator in conditionGroupOperatorOptions"
            :key="operator"
            :value="operator"
          >
            {{ operator }}
          </option>
        </select>
      </label>
    </div>

    <div class="mt-4 space-y-4">
      <article
        v-for="(condition, index) in conditions"
        :key="index"
        class="rounded-md border border-zinc-800 bg-zinc-950/40 p-4"
      >
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
          <h4 class="text-sm font-medium text-zinc-200">Condition {{ index + 1 }}</h4>
          <div class="flex items-center gap-2">
            <select
              :value="condition.type"
              class="rounded-md border border-zinc-700 bg-zinc-950 px-2 py-1.5 text-xs text-zinc-100 focus:border-amber-500 focus:outline-none"
              :disabled="isSubmitting"
              @change="changeConditionType(index, ($event.target as HTMLSelectElement).value as ConditionItem['type'])"
            >
              <option
                v-for="typeOption in conditionTypeOptions"
                :key="typeOption"
                :value="typeOption"
              >
                {{ typeOption }}
              </option>
            </select>

            <button
              type="button"
              class="rounded-md border border-rose-500/30 bg-rose-500/10 px-2 py-1.5 text-xs font-medium text-rose-300 hover:bg-rose-500/20 disabled:opacity-50"
              :disabled="isSubmitting || conditions.length <= 1"
              @click="removeCondition(index)"
            >
              Remove
            </button>
          </div>
        </div>

        <RuleConditionEventFieldItem
          v-if="condition.type === 'event_field'"
          v-model:field="condition.field"
          v-model:operator="condition.operator"
          v-model:value="condition.value"
          :is-submitting="isSubmitting"
          :condition-event-field-options="conditionEventFieldOptions"
          :condition-event-operator-options="conditionEventOperatorOptions"
          :known-event-types="knownEventTypes"
        />

        <RuleConditionUniqueEventItem
          v-else
          v-model:event-type="condition.event_type"
          v-model:period-days="condition.period_days"
          v-model:max-occurrences="condition.max_occurrences"
          :is-submitting="isSubmitting"
          :known-event-types="knownEventTypes"
        />
      </article>
    </div>
  </div>
</template>
