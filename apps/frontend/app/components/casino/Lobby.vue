<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue'
import CasinoCategoryRow from '~/components/casino/CategoryRow.vue'
import CasinoCategoryMenu from '~/components/casino/CategoryMenu.vue'
import CasinoPublishersMenu from '~/components/casino/PublishersMenu.vue'
import type { GameImage } from '~/utils/gameImage'
import type { CasinoLobbySettings } from '~/composables/useCasinoState'
import { usePlayerAuth } from '~/composables/usePlayerAuth'

const FavoritesRow = defineAsyncComponent(() => import('./FavoritesRow.vue'))
const { isAuthenticated, player } = usePlayerAuth()

type LobbyMenuItem = {
  name: string
  slug: string
}

type LobbyGameItem = {
  id: number | string
  name: string
  slug?: string | null
  image_url?: string | null
  images?: GameImage[]
  publisher?: {
    id?: number | string
    name?: string | null
    slug?: string | null
  } | null
  badge?: string
}

type LobbyGameSection = {
  title: string
  categorySlug: string
  items: LobbyGameItem[]
}

const props = defineProps<{
  categories: LobbyMenuItem[]
  publishers: LobbyMenuItem[]
  gameSections: LobbyGameSection[]
  lobbySettings: CasinoLobbySettings
}>()

type LobbyRenderRow =
  | {
    key: string
    type: 'categories-menu' | 'publishers-menu' | 'favorites'
  }
  | {
    key: string
    type: 'category-row'
    section: LobbyGameSection
  }

const categoriesMenuItems = computed(() => {
  return props.categories.slice(0, props.lobbySettings.categories_menu_limit)
})

const publishersMenuItems = computed(() => {
  return props.publishers.slice(0, props.lobbySettings.publishers_menu_limit)
})

const categoryRows = computed(() => {
  return props.gameSections
    .slice(0, props.lobbySettings.category_rows_count)
    .map(section => ({
      ...section,
      items: section.items.slice(0, props.lobbySettings.category_row_games_limit),
    }))
})

const renderRows = computed<LobbyRenderRow[]>(() => {
  const normalizedCategoriesOrder = Math.max(1, Math.trunc(props.lobbySettings.categories_menu_order))
  let normalizedPublishersOrder = Math.max(1, Math.trunc(props.lobbySettings.publishers_menu_order))

  if (normalizedPublishersOrder === normalizedCategoriesOrder) {
    normalizedPublishersOrder += 1
  }

  const rows: LobbyRenderRow[] = []
  const categorySections = [...categoryRows.value]
  const maxConfiguredLine = Math.max(normalizedCategoriesOrder, normalizedPublishersOrder)
  const totalLines = Math.max(categorySections.length + 2, maxConfiguredLine)

  for (let line = 1; line <= totalLines; line += 1) {
    if (line === normalizedCategoriesOrder) {
      rows.push({
        key: `categories-menu-${line}`,
        type: 'categories-menu',
      })
      continue
    }

    if (line === normalizedPublishersOrder) {
      rows.push({
        key: `publishers-menu-${line}`,
        type: 'publishers-menu',
      })
      continue
    }

    const section = categorySections.shift()

    if (section) {
      rows.push({
        key: `category-row-${section.categorySlug}-${line}`,
        type: 'category-row',
        section,
      })
    }
  }

  categorySections.forEach((section, index) => {
    rows.push({
      key: `category-row-tail-${section.categorySlug}-${index}`,
      type: 'category-row',
      section,
    })
  })

  // Insert after calculating the public order. A missing or empty row takes no space.
  if (isAuthenticated.value && props.lobbySettings.favorites_enabled) {
    const index = Math.max(0, props.lobbySettings.favorites_order - 1)
    rows.splice(index, 0, { key: 'favorites-' + player.value?.id, type: 'favorites' })
  }

  return rows
})
</script>

<template>
  <template v-for="block in renderRows" :key="block.key">
    <CasinoCategoryMenu
      v-if="block.type === 'categories-menu'"
      :items="categoriesMenuItems"
    />

    <CasinoCategoryRow
      v-else-if="block.type === 'category-row'"
      :title="block.section.title"
      :items="block.section.items"
      :category-slug="block.section.categorySlug"
    />

    <FavoritesRow
      v-else-if="block.type === 'favorites'"
      :limit="lobbySettings.favorites_games_limit"
    />

    <CasinoPublishersMenu
      v-else
      :items="publishersMenuItems"
    />
  </template>
</template>
