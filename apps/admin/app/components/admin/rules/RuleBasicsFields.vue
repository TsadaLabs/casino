<script setup lang="ts">
type RuleForm = {
  name: string
  code: string
  description: string | null
  entity_type: string
  trigger_type: string
  event_type: string | null
  outcome_type: string | null
  priority: number
  cooldown_seconds: number
  is_active: boolean
}

defineProps<{
  form: RuleForm
  isSubmitting: boolean
  resolvedEntityTypeOptions: string[]
  resolvedTriggerTypeOptions: string[]
  resolvedEventTypeOptions: string[]
  resolvedOutcomeTypeOptions: string[]
  isCustomEntityType: boolean
  isCustomTriggerType: boolean
  isCustomEventType: boolean
  isCustomOutcomeType: boolean
}>()
</script>

<template>
  <label class="space-y-2">
    <span class="text-xs uppercase tracking-wide text-zinc-500">Name</span>
    <input
      v-model="form.name"
      type="text"
      class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
      :disabled="isSubmitting"
      required
    >
  </label>

  <label class="space-y-2">
    <span class="text-xs uppercase tracking-wide text-zinc-500">Code</span>
    <input
      v-model="form.code"
      type="text"
      class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
      :disabled="isSubmitting"
      required
    >
  </label>

  <label class="space-y-2 md:col-span-2">
    <span class="text-xs uppercase tracking-wide text-zinc-500">Description</span>
    <textarea
      v-model="form.description"
      rows="2"
      class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
      :disabled="isSubmitting"
    />
  </label>

  <label class="space-y-2">
    <span class="text-xs uppercase tracking-wide text-zinc-500">Entity Type</span>
    <select
      v-model="form.entity_type"
      class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
      :disabled="isSubmitting"
      required
    >
      <option
        v-for="option in resolvedEntityTypeOptions"
        :key="option"
        :value="option"
      >
        {{ isCustomEntityType && option === form.entity_type ? `Custom: ${option}` : option }}
      </option>
    </select>
    <p v-if="isCustomEntityType" class="text-xs text-amber-300">
      Custom value from existing rule.
    </p>
  </label>

  <label class="space-y-2">
    <span class="text-xs uppercase tracking-wide text-zinc-500">Trigger Type</span>
    <select
      v-model="form.trigger_type"
      class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
      :disabled="isSubmitting"
      required
    >
      <option
        v-for="option in resolvedTriggerTypeOptions"
        :key="option"
        :value="option"
      >
        {{ isCustomTriggerType && option === form.trigger_type ? `Custom: ${option}` : option }}
      </option>
    </select>
    <p v-if="isCustomTriggerType" class="text-xs text-amber-300">
      Custom value from existing rule.
    </p>
  </label>

  <label class="space-y-2">
    <span class="text-xs uppercase tracking-wide text-zinc-500">Event Type</span>
    <select
      v-model="form.event_type"
      class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
      :disabled="isSubmitting"
    >
      <option value="">None</option>
      <option
        v-for="option in resolvedEventTypeOptions"
        :key="option"
        :value="option"
      >
        {{ isCustomEventType && option === form.event_type ? `Custom: ${option}` : option }}
      </option>
    </select>
    <p class="text-xs text-zinc-400">Game saves and removals are available in Events for analytics only.</p>
    <p v-if="isCustomEventType" class="text-xs text-amber-300">
      Custom value from existing rule.
    </p>
  </label>

  <label class="space-y-2">
    <span class="text-xs uppercase tracking-wide text-zinc-500">Outcome Type</span>
    <select
      v-model="form.outcome_type"
      class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
      :disabled="isSubmitting"
    >
      <option value="">None</option>
      <option
        v-for="option in resolvedOutcomeTypeOptions"
        :key="option"
        :value="option"
      >
        {{ isCustomOutcomeType && option === form.outcome_type ? `Custom: ${option}` : option }}
      </option>
    </select>
    <p v-if="isCustomOutcomeType" class="text-xs text-amber-300">
      Custom value from existing rule.
    </p>
  </label>

  <label class="space-y-2">
    <span class="text-xs uppercase tracking-wide text-zinc-500">Priority</span>
    <input
      v-model.number="form.priority"
      type="number"
      min="0"
      class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
      :disabled="isSubmitting"
    >
  </label>

  <label class="space-y-2">
    <span class="text-xs uppercase tracking-wide text-zinc-500">Cooldown Seconds</span>
    <input
      v-model.number="form.cooldown_seconds"
      type="number"
      min="0"
      class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
      :disabled="isSubmitting"
    >
  </label>

  <label class="inline-flex items-center gap-2 rounded-md border border-zinc-700 px-3 py-2 text-sm text-zinc-300">
    <input
      v-model="form.is_active"
      type="checkbox"
      :disabled="isSubmitting"
    >
    Active
  </label>
</template>
