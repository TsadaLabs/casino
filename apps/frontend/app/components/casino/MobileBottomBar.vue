<script setup lang="ts">
import { IconCardsFilled, IconHomeFilled, IconMaximize, IconFlameFilled, IconLayoutGridFilled, IconMenu2, IconSearch, IconX } from '@tabler/icons-vue'
import { nextTick, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useGameView } from '~/composables/useGameView'
import { usePlayerAuth } from '~/composables/usePlayerAuth'

const game = useGameView()
const route = useRoute()
const router = useRouter()
const { isAuthenticated } = usePlayerAuth()
const menuOpen = ref(false)
const menu = ref<HTMLElement>()
const toggle = ref<HTMLButtonElement>()

async function searchGames() {
  if (route.path !== '/') {
    await router.push('/')
    await nextTick()
  }
  const input = document.getElementById('home-search')
  input?.focus({ preventScroll: true })
  // Let Vue Router finish resetting the scroll position after navigation.
  requestAnimationFrame(() => input?.scrollIntoView({ block: 'center' }))
}

function dismissOutside(event: Event) {
  if (!menu.value?.contains(event.target as Node)) menuOpen.value = false
}

function dismissMenu() {
  menuOpen.value = false
  toggle.value?.focus()
}

watch(() => route.fullPath, () => { menuOpen.value = false })
watch(menuOpen, (open, _, onCleanup) => {
  if (!open) return
  document.addEventListener('pointerdown', dismissOutside)
  document.addEventListener('focusin', dismissOutside)
  onCleanup(() => {
    document.removeEventListener('pointerdown', dismissOutside)
    document.removeEventListener('focusin', dismissOutside)
  })
})
</script>

<template>
  <nav
    aria-label="Mobile bottom navigation"
    :class="{ playing: game }"
    class="mobile-nav pointer-events-none fixed z-40 flex items-center justify-between text-slate-100 md:hidden"
  >
    <div v-if="game" class="island flex">
      <button type="button" class="action" aria-label="Lobby" @click="game.lobby">
        <IconHomeFilled aria-hidden="true" />
      </button>
      <button type="button" class="action selected" aria-label="Expand game" @click="game.expand">
        <IconMaximize :stroke="2.25" aria-hidden="true" />
      </button>
      <button type="button" class="action" aria-label="Close game and return to details" @click="game.close">
        <IconX :stroke="2.5" aria-hidden="true" />
      </button>
    </div>
    <RouterLink v-else to="/" class="island action" aria-label="Home">
      <IconCardsFilled aria-hidden="true" />
    </RouterLink>

    <div class="island flex">
      <RouterLink to="/promotions" class="action" aria-label="Promotions">
        <IconFlameFilled aria-hidden="true" />
      </RouterLink>
      <RouterLink
        to="/categories"
        class="action"
        :class="{ selected: route.path.startsWith('/categories/') }"
        aria-label="Categories"
      >
        <IconLayoutGridFilled aria-hidden="true" />
      </RouterLink>
      <button type="button" class="action" aria-label="Search games" @click="searchGames">
        <IconSearch :stroke="2.25" aria-hidden="true" />
      </button>
      <div ref="menu" @keydown.esc="dismissMenu">
        <button
          ref="toggle"
          type="button"
          class="action"
          aria-label="Menu"
          :aria-expanded="menuOpen"
          aria-controls="mobile-menu"
          @click="menuOpen = !menuOpen"
        >
          <IconX v-if="menuOpen" :stroke="2.5" aria-hidden="true" />
          <IconMenu2 v-else :stroke="3.5" aria-hidden="true" />
        </button>
        <div
          v-if="menuOpen"
          id="mobile-menu"
          class="absolute bottom-full right-0 mb-2 w-52 rounded-2xl border border-slate-700 bg-slate-900 p-2 text-sm font-semibold shadow-xl"
          @click="menuOpen = false"
        >
          <RouterLink to="/categories">Categories</RouterLink>
          <RouterLink to="/publishers">Publishers</RouterLink>
          <RouterLink to="/promotions">Promotions</RouterLink>
          <RouterLink v-if="isAuthenticated" to="/account/favorites">Favorites</RouterLink>
          <RouterLink v-if="isAuthenticated" to="/account">Account</RouterLink>
          <RouterLink v-else to="/login">Login</RouterLink>
        </div>
      </div>
    </div>
  </nav>
</template>

<style scoped>
.mobile-nav {
  bottom: calc(0.5rem + env(safe-area-inset-bottom, 0px));
  left: max(1rem, env(safe-area-inset-left, 0px));
  right: max(1rem, env(safe-area-inset-right, 0px));
}

.island {
  @apply pointer-events-auto rounded-full p-1;
  background: rgb(var(--casino-surface, 25 33 38));
  box-shadow: inset 0 1px 0 rgb(var(--casino-border, 71 87 98)), 0 3px 10px rgb(0 0 0 / 35%);
}

.action {
  @apply grid size-11 place-items-center rounded-full focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-400;
}

.action.island {
  @apply size-[3.25rem];
}

.action svg {
  @apply size-9 rounded-full p-[7px] transition-colors;
}

.action:is([aria-current="page"], [aria-expanded="true"], .selected, :active) svg {
  background: rgb(var(--casino-raised, 52 65 73));
}

@media (max-width: 359px) {
  .mobile-nav.playing { left: 0.5rem; right: 0.5rem; }
  .playing .island { padding-inline: 2px; }
  .playing .action { width: calc((100vw - 2rem) / 7); }
}

#mobile-menu a {
  @apply flex min-h-11 items-center rounded-xl px-3 hover:bg-slate-800 focus-visible:bg-slate-800;
}

#mobile-menu a[aria-current="page"] {
  @apply text-emerald-300;
}
</style>
