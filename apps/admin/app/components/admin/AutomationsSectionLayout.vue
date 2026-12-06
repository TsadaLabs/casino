<script setup lang="ts">
const route = useRoute()

const tabs = [
  { label: 'Events', to: '/automations/events' },
  { label: 'Rules', to: '/automations/rules' },
  { label: 'Executions', to: '/automations/executions' },
  { label: 'Tags', to: '/automations/tags' },
  { label: 'Tag Outcomes', to: '/automations/tag-outcomes' },
  { label: 'User Tags', to: '/automations/user-tags' },
]

const isActive = (to: string) => route.path === to
</script>

<template>
  <section class="space-y-6">
    <div>
      <h1 class="text-2xl font-bold tracking-tight text-white">Automations</h1>
      <p class="mt-1 text-sm text-zinc-400">Inspect events, rules, executions, and tag lifecycle in read-only mode.</p>
    </div>

    <div class="rounded-xl border border-zinc-800 bg-zinc-900 p-2">
      <nav class="flex flex-wrap gap-2">
        <NuxtLink
          v-for="tab in tabs"
          :key="tab.to"
          :to="tab.to"
          :class="[
            'rounded-md px-4 py-2 text-sm font-medium transition',
            isActive(tab.to)
              ? 'bg-amber-500/15 text-amber-400'
              : 'text-zinc-300 hover:bg-zinc-800 hover:text-white',
          ]"
        >
          {{ tab.label }}
        </NuxtLink>
      </nav>
    </div>

    <slot />
  </section>
</template>
