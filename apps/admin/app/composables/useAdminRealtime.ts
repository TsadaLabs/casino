import Echo from 'laravel-echo'
import Pusher from 'pusher-js'

type ConnectionMode = 'authenticated' | 'disconnected'

export const useAdminRealtime = () => {
  const config = useRuntimeConfig()

  const echo = useState<any | null>('admin-realtime-echo', () => null)
  const isConnected = useState<boolean>('admin-realtime-connected', () => false)
  const connectionMode = useState<ConnectionMode>('admin-realtime-mode', () => 'disconnected')

  const disconnect = () => {
    if (echo.value) {
      echo.value.disconnect()
    }

    echo.value = null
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

    ;(globalThis as any).Pusher = Pusher

    const useTls = config.public.reverbScheme === 'https'
    const enabledTransports = useTls ? ['wss'] : ['ws']

    const nextEcho = new Echo({
      broadcaster: 'reverb',
      key: appKey,
      wsHost,
      wsPort: useTls ? undefined : config.public.reverbPort,
      wssPort: useTls ? config.public.reverbPort : undefined,
      forceTLS: useTls,
      enabledTransports,
      authEndpoint: `${config.public.apiBaseUrl}/api/broadcasting/auth`,
      auth: {
        headers: {
          Authorization: `Bearer ${token}`,
        },
      },
    })

    const pusher = (nextEcho.connector as any)?.pusher

    if (pusher?.connection) {
      pusher.connection.bind('connected', () => {
        isConnected.value = true
      })

      pusher.connection.bind('disconnected', () => {
        isConnected.value = false
      })

      pusher.connection.bind('error', () => {
        isConnected.value = false
      })
    }

    echo.value = nextEcho
    connectionMode.value = 'authenticated'
  }

  return {
    echo,
    isConnected,
    connectionMode,
    connectAuthenticated,
    disconnect,
  }
}
