<script setup lang="ts">
import { IconHeart, IconHeartFilled } from '@tabler/icons-vue'
import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { usePlayerAuth } from '~/composables/usePlayerAuth'
import { trackFavorite, useGameFavorites, type FavoriteGame } from '~/composables/useGameFavorites'
import { rememberFavoriteGame } from '~/utils/favoriteReturn'

const props = defineProps<{ game: FavoriteGame, fromSearch?: boolean }>()
const router = useRouter()
const { isAuthenticated } = usePlayerAuth()
const { saved, pending, removed, change, error, refresh } = useGameFavorites({ gameId: () => props.game.id })
const prompt = ref(false)
const heart = ref<HTMLButtonElement>()

// Only attribute an already saved search result, never a subsequent tap on Save.
if (props.fromSearch && pending.value) {
  watch(pending, () => {
    if (saved.value) trackFavorite({ event_type: 'favorites.game.opened', surface: 'search', game_id: props.game.id })
  }, { once: true })
}

function toggle() {
  if (!isAuthenticated.value) {
    prompt.value = !prompt.value
    return
  }
  void change(props.game, !saved.value)
}

function login() {
  rememberFavoriteGame(props.game.slug)
  void router.push('/login')
}

function dismiss() {
  prompt.value = false
  heart.value?.focus()
}
</script>

<template>
  <button
    ref="heart" type="button" aria-label="Save Game" :aria-pressed="saved"
    :title="saved ? 'Remove from favorites' : 'Save Game'"
    :disabled="pending || !!error" :aria-busy="pending"
    class="absolute -right-1 -top-2 grid size-11 place-items-center rounded-xl outline-emerald-300 transition-colors hover:bg-slate-700 focus-visible:outline focus-visible:outline-2 disabled:opacity-60"
    :class="saved ? 'bg-emerald-400/10 text-emerald-400' : 'bg-slate-800 text-slate-200'"
    @keydown.esc="dismiss"
    @click="toggle"
  >
    <IconHeartFilled v-if="saved" :size="22" aria-hidden="true" />
    <IconHeart v-else :size="22" aria-hidden="true" />
  </button>
  <div v-if="prompt && !isAuthenticated" class="mt-2 text-sm text-slate-300" @keydown.esc="dismiss">
    Log in to save this game.
    <div class="flex flex-wrap gap-x-4 font-semibold">
      <button type="button" class="min-h-11 text-emerald-300" @click="login">Log in</button>
      <button type="button" class="min-h-11" @click="dismiss">Cancel</button>
    </div>
  </div>
  <div v-else aria-live="polite" class="text-sm">
    <p v-if="error" class="mt-2 text-slate-300">
      {{ error }}
      <button type="button" class="font-semibold text-emerald-300" @click="refresh()">Retry</button>
    </p>
    <p v-else-if="removed" class="mt-2 text-slate-300">
      Removed. <button type="button" class="font-semibold text-emerald-300" :disabled="pending" @click="change(game, true)">Undo</button>
    </p>
    <RouterLink v-else-if="saved" to="/account/favorites" class="mt-2 inline-block font-medium text-emerald-300 hover:underline">
      Saved to Favorites →
    </RouterLink>
  </div>
</template>
