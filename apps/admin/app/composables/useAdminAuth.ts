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
  const initialized = useState<boolean>('admin-auth-initialized', () => false)

  const initializeFromStorage = () => {
    if (initialized.value) {
      return
    }

    if (import.meta.server) {
      initialized.value = true
      return
    }

    const storedUser = localStorage.getItem(USER_STORAGE_KEY)
    const storedToken = localStorage.getItem(TOKEN_STORAGE_KEY)

    if (storedUser) {
      try {
        user.value = JSON.parse(storedUser) as AdminUser
      } catch {
        user.value = null
      }
    }

    token.value = storedToken
    initialized.value = true
  }

  const login = async (payload: LoginPayload) => {
    const response = await $fetch<LoginResponse>('/api/admin/login', {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      body: payload,
    })

    user.value = response.data.user
    token.value = response.data.token

    if (import.meta.client) {
      localStorage.setItem(USER_STORAGE_KEY, JSON.stringify(response.data.user))
      localStorage.setItem(TOKEN_STORAGE_KEY, response.data.token)
    }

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

    user.value = response.data.user
    token.value = response.data.token

    if (import.meta.client) {
      localStorage.setItem(USER_STORAGE_KEY, JSON.stringify(response.data.user))
      localStorage.setItem(TOKEN_STORAGE_KEY, response.data.token)
    }

    return response.data
  }

  const resendOtp = async (payload: ResendOtpPayload) => {
    return await $fetch<ResendOtpResponse>('/api/admin/resend-otp', {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      body: payload,
    })
  }

  const logout = () => {
    user.value = null
    token.value = null

    if (import.meta.client) {
      localStorage.removeItem(USER_STORAGE_KEY)
      localStorage.removeItem(TOKEN_STORAGE_KEY)
    }
  }

  const isAuthenticated = computed(() => Boolean(token.value))
  const authHeader = computed(() => {
    return token.value ? { Authorization: `Bearer ${token.value}` } : {}
  })

  if (import.meta.client) {
    initializeFromStorage()
  }

  return {
    user,
    token,
    initialized,
    initializeFromStorage,
    login,
    register,
    verifyOtp,
    resendOtp,
    logout,
    isAuthenticated,
    authHeader,
  }
}
