type BootstrapApiResponse = {
  data?: {
    tracking?: {
      google_tag_id?: string | null
    }
    banners?: {
      placements?: Record<string, PublicBootstrapBanner[]>
    }
    payments?: {
      providers?: PublicPaymentProvider[]
    }
  }
}

export type PublicPaymentRoute = {
  id: number
  currency_id: number
  provider_currency_code: string
  network_code: string
  network_label: string | null
  direction: 'deposit' | 'withdraw' | 'both'
}

export type PublicPaymentCurrency = {
  id: number
  code: string
  name: string
  symbol: string | null
  precision: number
  is_default: boolean
  sort_order: number
  routes: PublicPaymentRoute[]
}

export type PublicPaymentProvider = {
  id: number
  display_name: string
  deposit_description: string | null
  withdrawal_description: string | null
  display_icon: string
  sort_order: number
  flow: 'crypto-wallet' | 'test-payment'
  currencies: PublicPaymentCurrency[]
}

export type PublicBootstrapBanner = {
  id: number
  title: string
  subtitle: string | null
  cta_label: string | null
  image_url: string
  mobile_image_url: string | null
  link_type: string
  link_target: string | null
  bonus?: {
    id: number
    code: string
    name: string
  } | null
}

export const useBootstrap = async () => {
  const config = useRuntimeConfig()

  const { data, error, status } = await useFetch<BootstrapApiResponse>('/api/public/bootstrap', {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    key: 'public-bootstrap',
  })

  const googleTagId = computed(() => {
    const value = data.value?.data?.tracking?.google_tag_id

    return typeof value === 'string' && value.length > 0 ? value : null
  })

  const bannerPlacements = computed(() => {
    return data.value?.data?.banners?.placements ?? {}
  })

  const homeCarouselBanners = computed<PublicBootstrapBanner[]>(() => {
    const banners = bannerPlacements.value.home_carousel

    return Array.isArray(banners) ? banners : []
  })

  const paymentProviders = computed<PublicPaymentProvider[]>(() => {
    return data.value?.data?.payments?.providers ?? []
  })

  return {
    data,
    error,
    status,
    googleTagId,
    bannerPlacements,
    homeCarouselBanners,
    paymentProviders,
  }
}
