import { computed } from 'vue'
import { bootstrap } from './useBootstrap'
import { sharedResource } from './usePublicData'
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
      lobby?: Partial<CasinoLobbySettings>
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

export type CasinoLobbySettings = {
  favorites_enabled: boolean
  favorites_order: number
  favorites_games_limit: number
  category_rows_count: number
  categories_menu_limit: number
  category_row_games_limit: number
  categories_menu_order: number
  publishers_menu_limit: number
  publishers_menu_order: number
}

export const home = sharedResource<HomeApiResponse>('/api/public/home')

export const useCasinoState = () => {
  const { data } = home

  const branding = computed(() => bootstrap.data.value?.data?.branding ?? data.value?.data?.settings?.general)
  const casinoName = computed(() => {
    return branding.value?.name ?? 'TSADACASINO'
  })

  const horizontalLogoUrl = computed(() => {
    return branding.value?.horizontal_logo_url ?? null
  })

  const squareLogoUrl = computed(() => {
    return branding.value?.square_logo_url ?? null
  })

  const lobbySettings = computed<CasinoLobbySettings>(() => {
    const lobby = data.value?.data?.settings?.lobby

    return {
      favorites_enabled: lobby?.favorites_enabled ?? true,
      favorites_order: lobby?.favorites_order ?? 2,
      favorites_games_limit: lobby?.favorites_games_limit ?? 10,
      category_rows_count: lobby?.category_rows_count ?? 10,
      categories_menu_limit: lobby?.categories_menu_limit ?? 10,
      category_row_games_limit: lobby?.category_row_games_limit ?? 20,
      categories_menu_order: lobby?.categories_menu_order ?? 1,
      publishers_menu_limit: lobby?.publishers_menu_limit ?? 10,
      publishers_menu_order: lobby?.publishers_menu_order ?? 3,
    }
  })

  const categories = computed<CasinoMenuItem[]>(() =>
    (data.value?.data?.categories ?? []).map(({ name, slug }) => ({ name, slug })),
  )
  const publishers = computed<CasinoMenuItem[]>(() =>
    (data.value?.data?.publishers ?? []).map(({ name, slug }) => ({ name, slug })),
  )
  const gameSections = computed<CasinoGameSection[]>(() =>
    (data.value?.data?.categories ?? [])
      .filter(category => category.games?.length)
      .map(category => ({
        title: category.name,
        categorySlug: category.slug,
        items: category.games ?? [],
      })),
  )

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
