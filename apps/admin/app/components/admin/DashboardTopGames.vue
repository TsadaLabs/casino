<script setup lang="ts">
import UiCard from '~/components/ui/UiCard.vue'
import UiTable from '~/components/ui/UiTable.vue'

type Game = {
  name: string
  revenue: string
  plays: string
}

defineProps<{
  games: Game[]
}>()
</script>

<template>
  <UiCard class-name="p-5">
    <h3 class="text-base font-semibold text-white">Top Performing Games</h3>

    <UiTable class-name="mt-4">
      <thead>
        <tr class="border-b border-zinc-800 text-xs uppercase tracking-wide text-zinc-500">
          <th class="px-0 py-2 font-medium">Game</th>
          <th class="px-0 py-2 text-right font-medium">Plays</th>
          <th class="px-0 py-2 text-right font-medium">Revenue</th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="game in games"
          :key="game.name"
          class="border-b border-zinc-800/70 last:border-0"
        >
          <td class="px-0 py-3">
            <p class="text-sm font-medium text-white">{{ game.name }}</p>
          </td>
          <td class="px-0 py-3 text-right text-xs text-zinc-400">{{ game.plays }}</td>
          <td class="px-0 py-3 text-right text-sm font-medium text-emerald-500">{{ game.revenue }}</td>
        </tr>
      </tbody>
    </UiTable>
  </UiCard>
</template>
