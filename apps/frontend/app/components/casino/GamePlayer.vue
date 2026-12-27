<script setup lang="ts">
import { IconChevronLeft, IconMinimize, IconX } from '@tabler/icons-vue'
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useGameView } from '~/composables/useGameView'
import { isGameExit } from '~/utils/gameExit'

const props = defineProps<{
  name: string
  mode: string
  currency: string
  url: string
  origin: string | null
}>()
const emit = defineEmits<{ lobby: [], close: [] }>()
const view = useGameView()
const frame = ref<HTMLIFrameElement>()
const restore = ref<HTMLButtonElement>()
const expanded = computed(() => view.value?.expanded)
const landscape = window.matchMedia('(orientation: landscape) and (max-height: 480px)')

function onRotation() {
  if (view.value) view.value.expanded = landscape.matches
}

function onMessage(event: MessageEvent) {
  if (isGameExit(event, frame.value?.contentWindow ?? null, props.origin)) emit('lobby')
}

function resize(expand: boolean) {
  if (!view.value) return
  view.value.expanded = expand
  nextTick(() => (expand ? restore.value : frame.value)?.focus())
}

onMounted(() => {
  view.value = {
    currency: props.currency,
    expanded: landscape.matches,
    close: () => emit('close'),
    lobby: () => emit('lobby'),
    expand: () => resize(true),
  }
  landscape.addEventListener('change', onRotation)
  window.addEventListener('message', onMessage)
  nextTick(() => frame.value?.focus({ preventScroll: true }))
})

onBeforeUnmount(() => {
  landscape.removeEventListener('change', onRotation)
  window.removeEventListener('message', onMessage)
  view.value = null
})
</script>

<template>
  <main class="player flex min-h-0 flex-1 flex-col" :class="{ expanded }" @keydown.esc="resize(false)">
    <header v-if="expanded" class="grid h-11 shrink-0 grid-cols-[1fr_auto_1fr] items-center px-1">
      <button
        type="button"
        class="flex min-h-11 items-center justify-self-start rounded-lg px-1 text-sm font-semibold text-emerald-300 hover:bg-slate-800"
        @click="emit('lobby')"
      >
        <IconChevronLeft :size="18" aria-hidden="true" />
        Lobby
      </button>
      <h1 class="max-w-[calc(100vw-12rem)] truncate text-sm font-semibold" :title="name">{{ name }}</h1>
      <div class="flex justify-self-end">
        <button ref="restore" type="button" class="action" aria-label="Restore game size" title="Restore game size" @click="resize(false)">
          <IconMinimize :size="20" aria-hidden="true" />
        </button>
        <button type="button" class="action" aria-label="Close game and return to details" title="Close game and return to details" @click="emit('close')">
          <IconX :size="22" aria-hidden="true" />
        </button>
      </div>
    </header>
    <iframe
      ref="frame"
      :src="url"
      :title="name + ' · ' + mode + ' · ' + currency"
      class="block min-h-0 w-full flex-1 border-0"
      :allow="origin ? 'fullscreen ' + origin : 'fullscreen'"
      referrerpolicy="no-referrer"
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

.action {
  @apply grid size-11 place-items-center rounded-lg hover:bg-slate-800;
}
</style>
