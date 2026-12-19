import { useAdminRealtime } from '~/composables/useAdminRealtime'

type AdminDashboardPresenceStats = {
  active_guests: number
  active_players: number
  updated_at: string
}

const PLAYER_PRESENCE_CHANNEL = 'private-dashboard.presence'

const defaultStats = (): AdminDashboardPresenceStats => ({
  active_guests: 0,
  active_players: 0,
  updated_at: new Date(0).toISOString(),
})

export const useAdminDashboardPresence = () => {
  const realtime = useAdminRealtime()

  const stats = useState<AdminDashboardPresenceStats>('admin-dashboard-presence-stats', defaultStats)
  const isSubscribed = useState<boolean>('admin-dashboard-presence-subscribed', () => false)

  const unsubscribe = () => {
    realtime.socket.value?.unsubscribe(PLAYER_PRESENCE_CHANNEL)
    stats.value = defaultStats()
    isSubscribed.value = false
  }

  const subscribe = () => {
    if (isSubscribed.value) return
    const channel = realtime.socket.value?.subscribe(PLAYER_PRESENCE_CHANNEL)
    if (!channel) return
    channel.bind('players.online', ({ count }: { count: number }) => {
      if (!Number.isSafeInteger(count) || count < 0) return
      stats.value = { active_players: count, active_guests: 0, updated_at: new Date().toISOString() }
    })
    isSubscribed.value = true
  }

  watch(
    () => realtime.isConnected.value,
    (connected) => {
      if (connected) {
        subscribe()
        return
      }

      unsubscribe()
    },
    { immediate: true },
  )

  return {
    stats,
    subscribe,
    unsubscribe,
  }
}
