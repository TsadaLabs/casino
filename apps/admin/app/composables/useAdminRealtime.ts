import { markRaw } from 'vue'
import Pusher from 'pusher-js'

type ConnectionMode = 'authenticated' | 'disconnected'

export const useAdminRealtime = () => {
  const config = useRuntimeConfig()

  const socket = useState<any | null>('admin-realtime-socket', () => null)
  const isConnected = useState<boolean>('admin-realtime-connected', () => false)
  const connectionMode = useState<ConnectionMode>('admin-realtime-mode', () => 'disconnected')

  const disconnect = () => {
    if (socket.value) {
      socket.value.disconnect()
    }

    socket.value = null
    isConnected.value = false
    connectionMode.value = 'disconnected'
  }

  const connectAuthenticated = (token: string) => {
    disconnect()

    const appKey = String(config.public.reverbAppKey || '').trim()
    const wsHost = String(config.public.reverbHost || '').trim()

    if (appKey === '' || wsHost === '') {
      console.warn('admin.realtime.disabled_missing_config', {
        hasReverbAppKey: appKey !== '',
        hasReverbHost: wsHost !== '',
      })
      return
    }

    const useTls = config.public.reverbScheme === 'https'
    const pusher = markRaw(new Pusher(appKey, {
      cluster: 'local',
      wsHost: wsHost,
      wsPort: Number(config.public.reverbPort),
      wssPort: Number(config.public.reverbPort),
      forceTLS: useTls,
      enabledTransports: ['ws'],
      disableStats: true,
      channelAuthorization: {
        endpoint: `${config.public.apiBaseUrl}/api/broadcasting/auth`,
        transport: 'ajax',
        headers: { Authorization: `Bearer ${token}` },
      },
    }))

    if (pusher?.connection) {
      pusher.connection.bind('connected', () => {
        if (socket.value !== pusher) return
        isConnected.value = true
      })

      pusher.connection.bind('disconnected', () => {
        if (socket.value !== pusher) return
        isConnected.value = false
      })

      pusher.connection.bind('error', () => {
        if (socket.value !== pusher) return
        isConnected.value = false
      })
    }

    socket.value = pusher
    connectionMode.value = 'authenticated'
  }

  return {
    socket,
    isConnected,
    connectionMode,
    connectAuthenticated,
    disconnect,
  }
}
