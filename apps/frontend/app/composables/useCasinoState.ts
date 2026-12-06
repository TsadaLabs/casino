import { computed } from 'vue'
import {
  categoryMenu,
  newReleases,
  popularGames,
  publishers as publisherNames,
  stakeStylePicks,
} from '~/data/home'
import type { GameImage } from '~/utils/gameImage'

type HomeApiItem = {
  id: number
  name: string
  slug: string
  image_url: string | null
  games?: Array<{
    id: number
    publisher_id: number
    name: string
    slug: string
    image_url: string | null
    images?: GameImage[]
    publisher?: {
      id: number
      name: string
      slug: string
      image_url: string | null
    } | null
  }>
}

type HomeApiResponse = {
  data?: {
    categories?: HomeApiItem[]
    publishers?: HomeApiItem[]
    settings?: {
      general?: {
        name?: string
        horizontal_logo_url?: string | null
        square_logo_url?: string | null
      }
      lobby?: {
        category_rows_count?: number
        categories_menu_limit?: number
        category_row_games_limit?: number
        categories_menu_order?: number
        publishers_menu_limit?: number
        publishers_menu_order?: number
      }
    }
  }
}

type CasinoMenuItem = {
  name: string
  slug: string
}

type CasinoGameSection = {
  title: string
  items: Array<{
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
  }>
  categorySlug: string
}

type CasinoLobbySettings = {
  category_rows_count: number
  categories_menu_limit: number
  category_row_games_limit: number
  categories_menu_order: number
  publishers_menu_limit: number
  publishers_menu_order: number
}

const toSlug = (value: string) => {
  return value
    .toLowerCase()
    .replace(/[^a-z0-9\s-]/g, '')
    .trim()
    .replace(/\s+/g, '-')
}

export const useCasinoState = async () => {
  const config = useRuntimeConfig()

  const { data } = await useFetch<HomeApiResponse>('/api/public/home', {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    key: 'casino-state-home',
  })

  const casinoName = computed(() => {
    return data.value?.data?.settings?.general?.name ?? 'TSADACASINO'
  })

  const horizontalLogoUrl = computed(() => {
    return data.value?.data?.settings?.general?.horizontal_logo_url ?? null
  })

  const squareLogoUrl = computed(() => {
    return data.value?.data?.settings?.general?.square_logo_url ?? null
  })

  const lobbySettings = computed<CasinoLobbySettings>(() => {
    const lobby = data.value?.data?.settings?.lobby

    return {
      category_rows_count: lobby?.category_rows_count ?? 10,
      categories_menu_limit: lobby?.categories_menu_limit ?? 10,
      category_row_games_limit: lobby?.category_row_games_limit ?? 20,
      categories_menu_order: lobby?.categories_menu_order ?? 1,
      publishers_menu_limit: lobby?.publishers_menu_limit ?? 10,
      publishers_menu_order: lobby?.publishers_menu_order ?? 3,
    }
  })

  const categories = computed<CasinoMenuItem[]>(() => {
    const items = data.value?.data?.categories

    if (Array.isArray(items)) {
      return items.map(item => ({
        name: item.name,
        slug: item.slug,
      }))
    }

    return categoryMenu.map(name => ({
      name,
      slug: toSlug(name),
    }))
  })

  const publishers = computed<CasinoMenuItem[]>(() => {
    const items = data.value?.data?.publishers

    if (Array.isArray(items)) {
      return items.map(item => ({
        name: item.name,
        slug: item.slug,
      }))
    }

    return publisherNames.map(name => ({
      name,
      slug: toSlug(name),
    }))
  })

  const gameSections = computed<CasinoGameSection[]>(() => {
    const apiCategories = data.value?.data?.categories

    if (Array.isArray(apiCategories)) {
      const categoriesWithGames = apiCategories.filter(category => (category.games ?? []).length > 0)

      if (categoriesWithGames.length > 0) {
        return categoriesWithGames.map(category => ({
          title: category.name,
          categorySlug: category.slug,
          items: (category.games ?? []).map(game => ({
            id: game.id,
            name: game.name,
            slug: game.slug,
            image_url: game.image_url,
            images: game.images,
            publisher: game.publisher ?? null,
          })),
        }))
      }

      return []
    }

    return [
      {
        title: 'Popular Games',
        categorySlug: categories.value[0]?.slug ?? 'slots',
        items: popularGames.map(game => ({
          id: game.id,
          name: game.name,
          publisher: { name: game.provider },
          badge: game.badge,
          slug: toSlug(game.name),
        })),
      },
      {
        title: 'New Releases',
        categorySlug: categories.value[1]?.slug ?? 'new-releases',
        items: newReleases.map(game => ({
          id: game.id,
          name: game.name,
          publisher: { name: game.provider },
          badge: game.badge,
          slug: toSlug(game.name),
        })),
      },
      {
        title: 'Live Picks',
        categorySlug: categories.value[2]?.slug ?? 'live-casino',
        items: stakeStylePicks.map(game => ({
          id: game.id,
          name: game.name,
          publisher: { name: game.provider },
          badge: game.badge,
          slug: toSlug(game.name),
        })),
      },
    ]
  })

  return {
    casinoName,
    horizontalLogoUrl,
    squareLogoUrl,
    lobbySettings,
    categories,
    publishers,
    gameSections,
  }
}
