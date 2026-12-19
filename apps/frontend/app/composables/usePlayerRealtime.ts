import { markRaw } from 'vue'
import Pusher from 'pusher-js'

type ConnectionMode = 'public' | 'authenticated' | 'disconnected'

const PLAYER_PRESENCE_CHANNEL = 'private-player.presence'

export const usePlayerRealtime = () => {
  const config = useRuntimeConfig()

  const socket = useState<any | null>('player-realtime-socket', () => null)
  const isConnected = useState<boolean>('player-realtime-connected', () => false)
  const connectionMode = useState<ConnectionMode>('player-realtime-mode', () => 'disconnected')
  const lastAuthToken = useState<string | null>('player-realtime-last-auth-token', () => null)


  const leavePresenceChannels = () => {
    socket.value?.unsubscribe(PLAYER_PRESENCE_CHANNEL)
  }

  const joinPresenceChannel = (hasAuthToken: boolean) => {
    if (!socket.value) {
      return
    }

    if (hasAuthToken) {
      socket.value.subscribe(PLAYER_PRESENCE_CHANNEL)
    }
  }

  const disconnect = () => {
    leavePresenceChannels()

    if (socket.value) {
      socket.value.disconnect()
    }

    socket.value = null
    isConnected.value = false
    lastAuthToken.value = null
    connectionMode.value = 'disconnected'
  }

  const connect = (token?: string) => {
    const hasAuthToken = typeof token === 'string' && token.length > 0
    const nextMode: ConnectionMode = hasAuthToken ? 'authenticated' : 'public'
    const hasSameAuthenticatedSession = nextMode === 'authenticated' && lastAuthToken.value === token
    const hasSamePublicSession = nextMode === 'public' && lastAuthToken.value === null

    if (socket.value && connectionMode.value === nextMode && (hasSameAuthenticatedSession || hasSamePublicSession)) {
      return
    }

    disconnect()

    const authHeaders: Record<string, string> = {}

    if (hasAuthToken) {
      authHeaders.Authorization = `Bearer ${token}`
    }

    const useTls = config.public.reverbScheme === 'https'
    const pusher = markRaw(new Pusher(config.public.reverbAppKey, {
      cluster: 'local',
      wsHost: config.public.reverbHost,
      wsPort: Number(config.public.reverbPort),
      wssPort: Number(config.public.reverbPort),
      forceTLS: useTls,
      enabledTransports: ['ws'],
      disableStats: true,
      channelAuthorization: {
        endpoint: `${config.public.apiBaseUrl}/api/broadcasting/auth`,
        transport: 'ajax',
        headers: authHeaders,
      },
    }))

    if (pusher?.connection) {
      pusher.connection.bind('connected', () => {
        if (socket.value !== pusher) return
        isConnected.value = true
        joinPresenceChannel(hasAuthToken)
      })

      pusher.connection.bind('disconnected', () => {
        if (socket.value !== pusher) return
        isConnected.value = false
        leavePresenceChannels()
      })

      pusher.connection.bind('error', () => {
        if (socket.value !== pusher) return
        isConnected.value = false
        leavePresenceChannels()
      })
    }

    socket.value = pusher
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
    socket,
    isConnected,
    connectionMode,
    connectPublic,
    connectAuthenticated,
    disconnect,
  }
}
