import { ref } from 'vue'

type CountryBlockDetails = {
  incidentId: string | null
  message: string
  countryCode: string | null
  brandName: string
  squareLogoUrl: string | null
}

const DEFAULT_COUNTRY_BLOCK_MESSAGE = 'Service is unavailable in your country.'

const isCountryBlockedError = (error: any): boolean => {
  const statusCode = Number(error?.statusCode ?? error?.response?.status ?? 0)
  const errorCode = String(error?.data?.error_code ?? '').toLowerCase()

  return errorCode === 'country_blocked' || statusCode === 451
}

const createState = () => {
  const isBlocked = ref<boolean>(false)
  const details = ref<CountryBlockDetails>({
    incidentId: null,
    message: DEFAULT_COUNTRY_BLOCK_MESSAGE,
    countryCode: null,
    brandName: 'TSADACASINO',
    squareLogoUrl: null,
  })

  const block = (payload?: {
    incidentId?: string | null
    message?: string | null
    countryCode?: string | null
    brandName?: string | null
    squareLogoUrl?: string | null
  }) => {
    isBlocked.value = true
    details.value = {
      incidentId: payload?.incidentId ?? null,
      message: payload?.message?.trim() || DEFAULT_COUNTRY_BLOCK_MESSAGE,
      countryCode: payload?.countryCode?.trim().toUpperCase() || null,
      brandName: payload?.brandName?.trim() || details.value.brandName,
      squareLogoUrl: payload?.squareLogoUrl?.trim() || details.value.squareLogoUrl,
    }
  }

  const blockFromError = (error: any): boolean => {
    if (!isCountryBlockedError(error)) {
      return false
    }

    block({
      incidentId: typeof error?.data?.incident_id === 'string' ? error.data.incident_id : null,
      message: typeof error?.data?.error_description === 'string' && error.data.error_description.length > 0
        ? error.data.error_description
        : DEFAULT_COUNTRY_BLOCK_MESSAGE,
      countryCode: typeof error?.data?.country_code === 'string' ? error.data.country_code : null,
      brandName: typeof error?.data?.branding?.name === 'string' ? error.data.branding.name : null,
      squareLogoUrl: typeof error?.data?.branding?.square_logo_url === 'string'
        ? error.data.branding.square_logo_url
        : null,
    })

    return true
  }

  return {
    isBlocked,
    details,
    block,
    blockFromError,
  }
}

const state = createState()
export const useCountryBlocking = () => state
