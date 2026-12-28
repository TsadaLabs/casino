<script setup lang="ts">
import GameCard from '~/components/game/GameCard.vue'
import type { GameImage } from '~/utils/gameImage'

type LobbyGameItem = {
  id: number | string
  name: string
  slug?: string | null
  image_url?: string | null
  images?: GameImage[]
  badge?: string
  publisher?: {
    id?: number | string
    name?: string | null
    slug?: string | null
  } | null
}

const props = defineProps<{
  title: string
  items: LobbyGameItem[]
  categorySlug?: string
}>()
</script>

<template>
  <section class="game-row mx-auto max-w-7xl px-4 pt-5 sm:px-6 lg:px-8">
    <div class="mb-3 flex items-center justify-between">
      <h3 class="text-base font-semibold sm:text-lg">{{ props.title }}</h3>
      <RouterLink
        :to="`/categories/${props.categorySlug}`"
        class="text-xs uppercase tracking-wider text-emerald-400"
      >
        See all
      </RouterLink>
    </div>

    <div class="category-row-scroll no-scrollbar flex gap-4 overflow-x-auto pb-2">
      <GameCard
        v-for="game in props.items"
        :key="game.id"
        mode="row"
        :game="game"
      />
    </div>
  </section>
</template>

<style scoped>
.game-row {
  content-visibility: auto;
  contain-intrinsic-height: auto 320px;
}

.category-row-scroll {
  scrollbar-width: none;
}

.category-row-scroll::-webkit-scrollbar {
  display: none;
}

@media (min-width: 1024px) {
  .category-row-scroll {
    scrollbar-width: thin;
    scrollbar-color: rgb(var(--casino-accent, 16 185 129) / 0.55) transparent;
  }

  .category-row-scroll::-webkit-scrollbar {
    display: block;
    height: 4px;
  }

  .category-row-scroll::-webkit-scrollbar-track {
    background: transparent;
  }

  .category-row-scroll::-webkit-scrollbar-thumb {
    background: rgb(var(--casino-accent, 16 185 129) / 0.55);
    border-radius: 9999px;
  }

  .category-row-scroll::-webkit-scrollbar-thumb:hover {
    background: rgb(var(--casino-accent, 52 211 153) / 0.8);
  }
}
</style>
