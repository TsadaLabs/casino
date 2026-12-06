import Echo from 'laravel-echo'
import Pusher from 'pusher-js'

type ConnectionMode = 'public' | 'authenticated' | 'disconnected'

const PLAYER_PRESENCE_CHANNEL = 'frontend.players'

export const usePlayerRealtime = () => {
  const config = useRuntimeConfig()

  const echo = useState<any | null>('player-realtime-echo', () => null)
  const isConnected = useState<boolean>('player-realtime-connected', () => false)
  const connectionMode = useState<ConnectionMode>('player-realtime-mode', () => 'disconnected')
  const lastAuthToken = useState<string | null>('player-realtime-last-auth-token', () => null)

  const presenceBaseUrl = () => import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl

  const leavePresenceChannels = () => {
    echo.value?.leave(PLAYER_PRESENCE_CHANNEL)
  }

  const joinPresenceChannel = (hasAuthToken: boolean) => {
    if (!echo.value) {
      return
    }

    if (hasAuthToken) {
      echo.value.join(PLAYER_PRESENCE_CHANNEL)
    }
  }

  const disconnect = () => {
    leavePresenceChannels()

    if (echo.value) {
      echo.value.disconnect()
    }

    echo.value = null
    isConnected.value = false
    lastAuthToken.value = null
    connectionMode.value = 'disconnected'
  }

  const connect = (token?: string) => {
    const hasAuthToken = typeof token === 'string' && token.length > 0
    const nextMode: ConnectionMode = hasAuthToken ? 'authenticated' : 'public'
    const hasSameAuthenticatedSession = nextMode === 'authenticated' && lastAuthToken.value === token
    const hasSamePublicSession = nextMode === 'public' && lastAuthToken.value === null

    if (echo.value && connectionMode.value === nextMode && (hasSameAuthenticatedSession || hasSamePublicSession)) {
      return
    }

    disconnect()

    ;(globalThis as any).Pusher = Pusher

    const authHeaders: Record<string, string> = {}

    if (hasAuthToken) {
      authHeaders.Authorization = `Bearer ${token}`
    }

    const useTls = config.public.reverbScheme === 'https'
    const enabledTransports = useTls ? ['wss'] : ['ws']

    const nextEcho = new Echo({
      broadcaster: 'reverb',
      key: config.public.reverbAppKey,
      wsHost: config.public.reverbHost,
      wsPort: useTls ? undefined : config.public.reverbPort,
      wssPort: useTls ? config.public.reverbPort : undefined,
      forceTLS: useTls,
      enabledTransports,
      authorizer: (channel: { name: string }) => ({
        authorize: async (socketId: string, callback: (error: boolean, data: unknown) => void) => {
          try {
            if (hasAuthToken) {
              const requestHeaders = authHeaders.Authorization
                ? { Authorization: authHeaders.Authorization }
                : undefined

              const response = await $fetch('/api/broadcasting/auth', {
                method: 'POST',
                baseURL: presenceBaseUrl(),
                headers: requestHeaders,
                body: {
                  socket_id: socketId,
                  channel_name: channel.name,
                },
              })

              callback(false, response)
              return
            }

            callback(true, new Error('Presence channels are available only for authenticated users.'))
          } catch (error) {
            callback(true, error)
          }
        },
      }),
      auth: {
        headers: authHeaders,
      },
    })

    const pusher = (nextEcho.connector as any)?.pusher

    if (pusher?.connection) {
      pusher.connection.bind('connected', () => {
        isConnected.value = true
        joinPresenceChannel(hasAuthToken)
      })

      pusher.connection.bind('disconnected', () => {
        isConnected.value = false
        leavePresenceChannels()
      })

      pusher.connection.bind('error', () => {
        isConnected.value = false
        leavePresenceChannels()
      })
    }

    echo.value = nextEcho
    lastAuthToken.value = token ?? null
    connectionMode.value = authHeaders.Authorization ? 'authenticated' : 'public'
  }

  const connectPublic = () => {
    connect()
  }

  const connectAuthenticated = (token: string) => {
    connect(token)
  }

  return {
    echo,
    isConnected,
    connectionMode,
    connectPublic,
    connectAuthenticated,
    disconnect,
  }
}
