<script setup lang="ts">
import UiCard from '~/components/ui/UiCard.vue'

type Activity = {
  id?: string
  user: string
  action: string
  eventType: string
  time: string
  timestamp: string
  source: string
  userId: string
  eventId: string
  detailsPreview: string
  errorCode: string
  provider: string
  incidentId: string
  amount: string
}

defineProps<{
  activities: Activity[]
}>()
</script>

<template>
  <UiCard class-name="p-5">
    <h3 class="text-base font-semibold text-white">Recent Activity</h3>

    <div class="mt-4 space-y-4">
      <p v-if="activities.length === 0" class="text-sm text-zinc-400">
        No events yet.
      </p>

      <article
        v-else
        v-for="(activity, index) in activities"
        :key="activity?.id ?? index"
        class="rounded-lg border border-zinc-800 bg-zinc-900/60 p-3"
      >
        <div class="flex items-start justify-between gap-4">
          <div class="space-y-1">
            <p class="text-sm font-medium text-white">{{ activity?.user ?? 'System' }}</p>
            <p class="text-xs text-zinc-300">{{ activity?.action ?? 'Event' }}</p>
            <p class="text-[11px] text-zinc-500">{{ activity?.eventType ?? '-' }}</p>
          </div>

          <div class="text-right">
            <p class="text-xs text-zinc-400">{{ activity?.time ?? 'just now' }}</p>
            <p class="text-[11px] text-zinc-500">{{ activity?.timestamp ?? '-' }}</p>
          </div>
        </div>

        <div class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-[11px] text-zinc-400">
          <p>source: <span class="text-zinc-300">{{ activity?.source ?? '-' }}</span></p>
          <p>user_id: <span class="text-zinc-300">{{ activity?.userId ?? '-' }}</span></p>
          <p>provider: <span class="text-zinc-300">{{ activity?.provider ?? '-' }}</span></p>
          <p>error: <span class="text-zinc-300">{{ activity?.errorCode ?? '-' }}</span></p>
          <p class="col-span-2 truncate">event_id: <span class="font-mono text-zinc-300">{{ activity?.eventId ?? '-' }}</span></p>
          <p class="col-span-2 truncate">incident: <span class="font-mono text-zinc-300">{{ activity?.incidentId ?? '-' }}</span></p>
          <p class="col-span-2">details: <span class="text-zinc-300">{{ activity?.detailsPreview ?? '-' }}</span></p>
        </div>

        <p
          v-if="activity?.amount"
          class="mt-2 text-sm font-medium"
          :class="activity.amount.startsWith('+') ? 'text-emerald-500' : 'text-rose-500'"
        >
          {{ activity.amount }}
        </p>
      </article>
    </div>
  </UiCard>
</template>
