import Pusher from 'pusher-js'
import { config } from '../config.ts'

export function connectPlayer(token: string) {
  const socket = new Pusher(config.reverbAppKey, {
    cluster: 'local',
    wsHost: config.reverbHost,
    wsPort: config.reverbPort,
    wssPort: config.reverbPort,
    forceTLS: config.reverbScheme === 'https',
    enabledTransports: ['ws'],
    disableStats: true,
    channelAuthorization: {
      endpoint: `${config.apiBaseUrl}/api/broadcasting/auth`,
      transport: 'ajax',
      headers: { Authorization: `Bearer ${token}` },
    },
  })
  const channel = 'private-player.presence'
  socket.subscribe(channel)
  return () => {
    socket.unsubscribe(channel)
    socket.disconnect()
  }
}
