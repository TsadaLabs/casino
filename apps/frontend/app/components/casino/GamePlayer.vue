<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useGameView } from '~/composables/useGameView'
import GameFrame from '~/components/game/GameFrame.vue'

const props = defineProps<{
  name: string
  mode: string
  currency: string
  rate?: string
  url?: string
  cover: string | null
  error: string
  initialExpanded: boolean
  origin: string | null
}>()
const emit = defineEmits<{ lobby: [], close: [] }>()
const view = useGameView()
const frame = ref<InstanceType<typeof GameFrame>>()
const expanded = computed(() => view.value?.expanded)
watch(frame, el => el?.focus(), { flush: 'post' })

function resize(expand: boolean) {
  if (!view.value) return
  view.value.expanded = expand
  nextTick(() => frame.value?.focus())
}

onMounted(() => {
  view.value = {
    currency: props.currency,
    expanded: props.initialExpanded,
    close: () => emit('close'),
    lobby: () => emit('lobby'),
    expand: () => resize(true),
  }
})

onBeforeUnmount(() => {
  view.value = null
})
</script>

<template>
  <main class="player flex min-h-0 flex-1 flex-col" :class="{ expanded }" @keydown.esc="resize(false)">
    <p v-if="rate && !expanded" class="pb-1 text-center text-xs text-slate-300">{{ rate }}</p>
    <div v-if="!url" class="flex min-h-0 flex-1 flex-col items-center justify-center gap-4 px-4 text-center">
      <img v-if="cover" :src="cover" alt="" class="max-h-[25dvh] max-w-full rounded-xl object-contain">
      <template v-if="error">
        <p role="alert" class="text-sm text-rose-300">{{ error }}</p>
        <button class="min-h-11 rounded-xl bg-slate-800 px-5 font-semibold" type="button" @click="emit('close')">Back to game details</button>
      </template>
      <p v-else role="status" class="flex items-center gap-2 font-medium">
        <span class="size-4 rounded-full border-2 border-emerald-400 border-t-transparent motion-safe:animate-spin" aria-hidden="true"></span>
        Starting {{ name }}…
      </p>
    </div>
    <GameFrame
      v-else ref="frame" class="flex-1" :url="url" :origin="origin"
      :title="name + ' · ' + mode + ' · ' + currency"
      @lobby="emit('lobby')"
    />
  </main>
</template>

<style scoped>
.player {
  margin: 0.5rem max(0.75rem, env(safe-area-inset-right)) 0 max(0.75rem, env(safe-area-inset-left));
}

.player:not(.expanded) iframe { border-radius: 0.75rem; }

.player.expanded {
  margin: 0 env(safe-area-inset-right) 0 env(safe-area-inset-left);
}
</style>
