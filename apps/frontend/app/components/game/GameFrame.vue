<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { isGameExit } from '~/utils/gameExit'

const props = defineProps<{ url: string, origin: string | null }>()
const emit = defineEmits<{ lobby: [] }>()
const frame = ref<HTMLIFrameElement>()

function onMessage(event: MessageEvent) {
  if (isGameExit(event, frame.value?.contentWindow ?? null, props.origin)) emit('lobby')
}

onMounted(() => window.addEventListener('message', onMessage))
onBeforeUnmount(() => window.removeEventListener('message', onMessage))
defineExpose({ focus: () => frame.value?.focus({ preventScroll: true }) })
</script>

<template>
  <iframe
    ref="frame"
    :src="url"
    class="block size-full min-h-0 border-0"
    :allow="origin ? 'fullscreen ' + origin : 'fullscreen'"
    referrerpolicy="no-referrer"
  />
</template>
