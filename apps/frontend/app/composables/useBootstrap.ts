import { computed } from 'vue'
import { sharedResource, usePublicData } from './usePublicData'

type BootstrapApiResponse = {
  data?: {
    branding?: {
      name?: string
      horizontal_logo_url?: string | null
      square_logo_url?: string | null
    }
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

// A direct lobby visit gets the carousel and site settings in one request.
export const lobbyBootstrap = sharedResource<BootstrapApiResponse>('/api/public/bootstrap?scope=lobby')
export const bootstrap = typeof location !== 'undefined' && location.pathname === '/'
  ? lobbyBootstrap
  : sharedResource<BootstrapApiResponse>('/api/public/bootstrap?scope=site')

export function usePaymentProviders() {
  const { data, error, status } = usePublicData<BootstrapApiResponse>('/api/public/bootstrap', { scope: 'payments' })
  const paymentProviders = computed(() => data.value?.data?.payments?.providers ?? [])
  return { paymentProviders, error, status }
}
