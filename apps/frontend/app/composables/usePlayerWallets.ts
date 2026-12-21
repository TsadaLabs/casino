import { usePlayerAuth } from '~/composables/usePlayerAuth'

export type PlayerWallet = {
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

type WalletsResponse = {
  data: PlayerWallet[]
}

export const usePlayerWallets = () => {
  const config = useRuntimeConfig()
  const { authHeader, token, clearLocalSession } = usePlayerAuth()
  const { blockFromError } = useCountryBlocking()

  const wallets = useState<PlayerWallet[]>('player-wallets', () => [])
  const selectedWalletId = useState<number | null>('player-selected-wallet-id', () => null)

  const fundsWallets = computed(() => wallets.value.filter(wallet => wallet.type === 'funds'))

  const selectedWallet = computed(() => {
    if (selectedWalletId.value) {
      const selected = fundsWallets.value.find(wallet => wallet.id === selectedWalletId.value)

      if (selected) {
        return selected
      }
    }

    return fundsWallets.value.find(wallet => wallet.currency.is_default) ?? fundsWallets.value[0] ?? null
  })

  const applySelection = () => {
    const selectedFromApi = wallets.value.find(wallet => wallet.is_selected && wallet.type === 'funds')

    if (selectedFromApi) {
      selectedWalletId.value = selectedFromApi.id
      return
    }

    selectedWalletId.value = wallets.value.find(wallet => wallet.type === 'funds' && wallet.currency.is_default)?.id
      ?? wallets.value.find(wallet => wallet.type === 'funds')?.id
      ?? null
  }

  const hydrateWallets = (nextWallets: PlayerWallet[]) => {
    wallets.value = [...nextWallets]
    applySelection()
    return wallets.value
  }

  const fetchWallets = async () => {
    const sessionToken = token.value
    if (!sessionToken) {
      wallets.value = []
      selectedWalletId.value = null
      return wallets.value
    }

    let response: WalletsResponse

    try {
      response = await $fetch<WalletsResponse>('/api/player/wallets', {
        method: 'GET',
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        headers: authHeader.value,
      })
    } catch (error: any) {
      if (sessionToken !== token.value) {
        return wallets.value
      }

      if (error?.response?.status === 401) {
        clearLocalSession(sessionToken)
        return wallets.value
      }

      if (blockFromError(error)) {
        wallets.value = []
        selectedWalletId.value = null
        return wallets.value
      }

      throw error
    }

    if (sessionToken === token.value) {
      hydrateWallets(response.data)
    }

    return wallets.value
  }

  const selectWallet = async (walletId: number) => {
    if (!token.value) {
      return null
    }

    const wallet = wallets.value.find(item => item.id === walletId)

    if (!wallet || wallet.type !== 'funds') {
      return null
    }

    try {
      await $fetch(`/api/player/wallets/${walletId}/select`, {
        method: 'PUT',
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        headers: authHeader.value,
      })
    } catch (error: any) {
      if (blockFromError(error)) {
        return null
      }

      throw error
    }

    selectedWalletId.value = walletId
    wallets.value = wallets.value.map(item => ({
      ...item,
      is_selected: item.id === walletId,
    }))

    return walletId
  }

  const clearWallets = () => {
    wallets.value = []
    selectedWalletId.value = null
  }

  return {
    wallets,
    selectedWalletId,
    selectedWallet,
    hydrateWallets,
    fetchWallets,
    selectWallet,
    clearWallets,
  }
}
