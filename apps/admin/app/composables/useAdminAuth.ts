import { computed } from 'vue'

type AdminUser = {
  id: number
  email: string
  role: string
}

type LoginPayload = {
  email: string
  password: string
  device_name?: string
}

type RegisterPayload = {
  email: string
  password: string
  device_name?: string
}

type RegisterResponse = {
  message: string
  data: {
    requires_otp_verification: boolean
    otp_expires_in_seconds: number
    resend_available_in_seconds: number
  }
}

type VerifyOtpPayload = {
  email: string
  code: string
  device_name?: string
}

type ResendOtpPayload = {
  email: string
}

type ResendOtpResponse = {
  message: string
  data: {
    resend_available_in_seconds: number
    otp_expires_in_seconds: number
  }
}

type LoginResponse = {
  data: {
    token: string
    user: AdminUser
  }
}

const USER_STORAGE_KEY = 'tsada.admin.user'
const TOKEN_STORAGE_KEY = 'tsada.admin.token'

export const useAdminAuth = () => {
  const config = useRuntimeConfig()

  const user = useState<AdminUser | null>('admin-auth-user', () => null)
  const token = useState<string | null>('admin-auth-token', () => null)

  const clearSession = () => {
    user.value = null
    token.value = null
  }

  const clearLocalSession = (current: string) => {
    if (localStorage.getItem(TOKEN_STORAGE_KEY) === current) {
      localStorage.removeItem(TOKEN_STORAGE_KEY)
    }
    if (token.value === current) clearSession()
  }

  const logoutWarning = useState('logout-warning', () => false)
  const logout = async () => {
    const current = token.value
    if (!current) return
    clearLocalSession(current)
    logoutWarning.value = false
    try {
      await $fetch('/api/admin/logout', {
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

  const validateSession = async () => {
    // Drop profiles persisted by older clients. Only the API can identify the admin.
    localStorage.removeItem(USER_STORAGE_KEY)
    const savedToken = localStorage.getItem(TOKEN_STORAGE_KEY)
    if (!savedToken) {
      clearSession()
      return
    }

    try {
      const response = await $fetch<{ data: { user: AdminUser } }>('/api/admin/me', {
        baseURL: config.public.apiBaseUrl,
        headers: { Accept: 'application/json', Authorization: `Bearer ${savedToken}` },
        timeout: 5000,
        retry: 0,
      })

      if (localStorage.getItem(TOKEN_STORAGE_KEY) !== savedToken) {
        return
      }

      if (response.data.user?.role !== 'admin') {
        localStorage.removeItem(TOKEN_STORAGE_KEY)
        clearSession()
        return
      }

      user.value = response.data.user
      token.value = savedToken
    } catch (error: any) {
      if (localStorage.getItem(TOKEN_STORAGE_KEY) !== savedToken) {
        return
      }

      const status = error?.response?.status
      if (status === 401 || status === 403) {
        localStorage.removeItem(TOKEN_STORAGE_KEY)
      }
      clearSession()
    }
  }

  const setSession = (data: LoginResponse['data']) => {
    logoutWarning.value = false
    localStorage.setItem(TOKEN_STORAGE_KEY, data.token)
    user.value = data.user
    token.value = data.token
  }

  const login = async (payload: LoginPayload) => {
    const response = await $fetch<LoginResponse>('/api/admin/login', {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      body: payload,
    })

    setSession(response.data)

    return response.data
  }

  const register = async (payload: RegisterPayload) => {
    return await $fetch<RegisterResponse>('/api/admin/register', {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      body: payload,
    })
  }

  const verifyOtp = async (payload: VerifyOtpPayload) => {
    const response = await $fetch<LoginResponse>('/api/admin/verify-otp', {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      body: payload,
    })

    setSession(response.data)

    return response.data
  }

  const resendOtp = async (payload: ResendOtpPayload) => {
    return await $fetch<ResendOtpResponse>('/api/admin/resend-otp', {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      body: payload,
    })
  }

  const isAuthenticated = computed(() => Boolean(token.value && user.value?.role === 'admin'))
  const authHeader = computed(() => {
    return token.value ? { Authorization: `Bearer ${token.value}` } : {}
  })

  return {
    user,
    token,
    validateSession,
    login,
    register,
    verifyOtp,
    resendOtp,
    logout,
    isAuthenticated,
    authHeader,
  }
}
