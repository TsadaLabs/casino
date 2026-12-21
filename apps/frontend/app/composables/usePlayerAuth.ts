import { computed } from 'vue'

type PlayerWallet = {
  id: number
  currency_id: number
  type: 'funds' | 'bonus'
  balance_minor: number
  is_selected?: boolean
  currency: {
    id: number
    code: string
    name: string
    symbol: string | null
    precision: number
    is_default: boolean
    is_enabled: boolean
    sort_order: number
  }
}

type PlayerRank = {
  lifetime_xp: number
  rank_assigned_at?: string | null
  current_rank?: {
    id: number
    code: string
    name: string
    threshold_xp: number
    avatar_path?: string | null
  } | null
}

type Player = {
  id: number
  name?: string | null
  username?: string | null
  email: string | null
  phone?: string | null
  email_verified_at?: string | null
  phone_verified_at?: string | null
  terms_accepted_at?: string | null
  role: string
  selected_wallet_id?: number | null
  rank?: PlayerRank | null
  wallets?: PlayerWallet[]
}

type AuthResponse = {
  data: {
    token: string
    user: Player
  }
}

type PasswordlessChallengeResponse = {
  message: string
  data: {
    challenge_id: string
    identifier_type: 'email' | 'phone'
    masked_identifier: string
    otp_expires_in_seconds: number
    resend_available_in_seconds: number
  }
}

type ResendEmailOtpResponse = {
  message: string
  data: {
    resend_available_in_seconds: number
    otp_expires_in_seconds: number
  }
}

type PlayerMeResponse = {
  data: {
    user: Player
  }
}

type AccountEmailOtpVerifyResponse = {
  data: {
    user: Player
  }
}

type OAuthProvider = 'google' | 'facebook'

const PLAYER_STORAGE_KEY = 'tsada.player'
const TOKEN_STORAGE_KEY = 'tsada.token'

export const usePlayerAuth = () => {
  const config = useRuntimeConfig()
  const { blockFromError } = useCountryBlocking()

  const player = useState<Player | null>('auth-player', () => null)
  const token = useState<string | null>('auth-token', () => null)

  const setAuth = (payload: AuthResponse['data']) => {
    logoutWarning.value = false
    player.value = payload.user
    token.value = payload.token
    localStorage.setItem(TOKEN_STORAGE_KEY, payload.token)
  }

  const clearLocalSession = (sessionToken = token.value) => {
    if (localStorage.getItem(TOKEN_STORAGE_KEY) === sessionToken) {
      localStorage.removeItem(TOKEN_STORAGE_KEY)
    }
    if (token.value === sessionToken) {
      player.value = null
      token.value = null
    }
  }

  const logoutWarning = useState('logout-warning', () => false)
  const logout = async () => {
    const current = token.value
    if (!current) return
    clearLocalSession(current)
    logoutWarning.value = false
    try {
      await $fetch('/api/player/logout', {
        baseURL: config.public.apiBaseUrl,
        method: 'POST',
        headers: { Authorization: `Bearer ${current}` },
        timeout: 5000,
        retry: 0,
        keepalive: true,
      })
    } catch (error: any) {
      // A 401 means the session has already expired or been revoked.
      if (error?.response?.status !== 401 && !token.value) logoutWarning.value = true
    }
  }

  const refreshPlayer = async (sessionToken = token.value) => {
    if (!sessionToken) {
      return
    }

    try {
      const response = await $fetch<PlayerMeResponse>('/api/player/me', {
        baseURL: config.public.apiBaseUrl,
        headers: { Accept: 'application/json', Authorization: `Bearer ${sessionToken}` },
        timeout: 5000,
        retry: 0,
      })

      // A late response must not restore a signed-out or replaced session.
      if (localStorage.getItem(TOKEN_STORAGE_KEY) === sessionToken) {
        player.value = response.data.user
        token.value = sessionToken
      }
    } catch (error: any) {
      if (error?.response?.status === 401) {
        clearLocalSession(sessionToken)
        return
      }

      blockFromError(error)
    }
  }

  const restoreSession = async () => {
    // Older versions persisted a profile and wallet snapshot alongside the token.
    localStorage.removeItem(PLAYER_STORAGE_KEY)
    await refreshPlayer(localStorage.getItem(TOKEN_STORAGE_KEY))
  }

  const startPasswordlessAuth = async (payload: {
    intent: 'login' | 'register'
    identifier: string
    terms_accepted?: boolean
    device_name?: string
  }) => {
    try {
      return await $fetch<PasswordlessChallengeResponse>('/api/player/auth/start', {
        method: 'POST',
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        body: payload,
      })
    } catch (error: any) {
      blockFromError(error)
      throw error
    }
  }

  const verifyPasswordlessAuth = async (payload: { challenge_id: string, code: string }) => {
    try {
      const response = await $fetch<AuthResponse>('/api/player/auth/verify', {
        method: 'POST',
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        body: payload,
      })

      setAuth(response.data)

      return response.data.user
    } catch (error: any) {
      blockFromError(error)
      throw error
    }
  }

  const resendPasswordlessAuth = async (challengeId: string) => {
    try {
      return await $fetch<PasswordlessChallengeResponse>('/api/player/auth/resend', {
        method: 'POST',
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        body: { challenge_id: challengeId },
      })
    } catch (error: any) {
      blockFromError(error)
      throw error
    }
  }

  const startOAuth = (
    provider: OAuthProvider,
    intent: 'login' | 'register',
    termsAccepted = false,
  ) => {
    if (!import.meta.client) {
      return
    }

    const apiBaseUrl = String(config.public.apiBaseUrl || '').replace(/\/$/, '')
    const query = new URLSearchParams({ intent })

    if (intent === 'register') {
      query.set('terms_accepted', termsAccepted ? '1' : '0')
    }

    window.location.href = `${apiBaseUrl}/api/player/oauth/${provider}/redirect?${query.toString()}`
  }

  const exchangeOAuthCode = async (code: string) => {
    let response: AuthResponse

    try {
      response = await $fetch<AuthResponse>('/api/player/oauth/exchange', {
        method: 'POST',
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        body: {
          code,
          device_name: 'frontend-web',
        },
      })
    } catch (error: any) {
      blockFromError(error)
      throw error
    }

    setAuth(response.data)

    return response.data.user
  }

  const requestAccountEmailVerificationOtp = async () => {
    return await $fetch<ResendEmailOtpResponse>('/api/player/email-verification/request', {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: authHeader.value,
    })
  }

  const verifyAccountEmailOtp = async (code: string) => {
    const response = await $fetch<AccountEmailOtpVerifyResponse>('/api/player/email-verification/verify', {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: authHeader.value,
      body: {
        code,
      },
    })

    player.value = { ...player.value, ...response.data.user }

    return response.data.user
  }

  const authHeader = computed(() => {
    return token.value ? { Authorization: `Bearer ${token.value}` } : {}
  })

  const isAuthenticated = computed(() => Boolean(player.value && token.value))

  return {
    player,
    token,
    authHeader,
    isAuthenticated,
    restoreSession,
    refreshPlayer,
    startPasswordlessAuth,
    verifyPasswordlessAuth,
    resendPasswordlessAuth,
    startOAuth,
    exchangeOAuthCode,
    requestAccountEmailVerificationOtp,
    verifyAccountEmailOtp,
    logout,
    clearLocalSession,
  }
}
