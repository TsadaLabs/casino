<script setup lang="ts">
import UiCard from '~/components/ui/UiCard.vue'

defineProps<{
  title: string
  value: string
  change: string
  trend: 'up' | 'down'
  icon: string
  contextLabel?: string
  showTrendArrow?: boolean
}>()
</script>

<template>
  <UiCard>
    <div class="flex items-center justify-between px-5 pt-4">
      <p class="text-sm font-medium text-zinc-400">{{ title }}</p>
      <span class="text-sm text-zinc-500">{{ icon }}</span>
    </div>

    <div class="px-5 pb-5 pt-2">
      <p class="text-2xl font-bold text-white">{{ value }}</p>
      <div class="mt-1 flex items-center gap-1 text-xs">
        <span :class="trend === 'up' ? 'text-emerald-500' : 'text-rose-500'">
          <template v-if="showTrendArrow !== false">
            {{ trend === 'up' ? '▲' : '▼' }}
          </template>
          {{ change }}
        </span>
        <span class="text-zinc-500">{{ contextLabel ?? 'vs last month' }}</span>
      </div>
    </div>
  </UiCard>
</template>
