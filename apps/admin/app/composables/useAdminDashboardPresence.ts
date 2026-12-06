import { useAdminRealtime } from '~/composables/useAdminRealtime'

type AdminDashboardPresenceStats = {
  active_guests: number
  active_players: number
  updated_at: string
}

type PresenceMember = {
  id?: number | string
  role?: string
}

const PLAYER_PRESENCE_CHANNEL = 'frontend.players'

const defaultStats = (): AdminDashboardPresenceStats => ({
  active_guests: 0,
  active_players: 0,
  updated_at: new Date(0).toISOString(),
})

export const useAdminDashboardPresence = () => {
  const realtime = useAdminRealtime()

  const stats = useState<AdminDashboardPresenceStats>('admin-dashboard-presence-stats', defaultStats)
  const isSubscribed = useState<boolean>('admin-dashboard-presence-subscribed', () => false)

  const membersByChannel = useState<Record<string, Record<string, PresenceMember>>>(
    'admin-dashboard-presence-members',
    () => ({
      [PLAYER_PRESENCE_CHANNEL]: {},
    }),
  )

  const memberKey = (member: PresenceMember) => {
    if (member.id !== undefined && member.id !== null) {
      return String(member.id)
    }

    return ''
  }

  const recount = () => {
    const players = Object.values(membersByChannel.value[PLAYER_PRESENCE_CHANNEL] ?? {})
      .filter(member => member.role === 'player')
      .length

    stats.value = {
      active_players: players,
      active_guests: 0,
      updated_at: new Date().toISOString(),
    }
  }

  const replaceMembers = (channel: string, members: PresenceMember[]) => {
    const next: Record<string, PresenceMember> = {}

    for (const member of members) {
      const key = memberKey(member)

      if (key === '') {
        continue
      }

      next[key] = member
    }

    membersByChannel.value[channel] = next
    recount()
  }

  const upsertMember = (channel: string, member: PresenceMember) => {
    const key = memberKey(member)

    if (key === '') {
      return
    }

    membersByChannel.value[channel] = {
      ...(membersByChannel.value[channel] ?? {}),
      [key]: member,
    }

    recount()
  }

  const removeMember = (channel: string, member: PresenceMember) => {
    const key = memberKey(member)

    if (key === '') {
      return
    }

    const next = { ...(membersByChannel.value[channel] ?? {}) }
    delete next[key]
    membersByChannel.value[channel] = next
    recount()
  }

  const leaveAll = () => {
    realtime.echo.value?.leave(PLAYER_PRESENCE_CHANNEL)

    membersByChannel.value[PLAYER_PRESENCE_CHANNEL] = {}
    recount()
  }

  const subscribe = () => {
    if (isSubscribed.value) {
      return
    }

    leaveAll()

    const playersChannel = realtime.echo.value?.join(PLAYER_PRESENCE_CHANNEL)

    if (!playersChannel) {
      return
    }

    playersChannel
      .here((members: PresenceMember[]) => replaceMembers(PLAYER_PRESENCE_CHANNEL, members))
      .joining((member: PresenceMember) => upsertMember(PLAYER_PRESENCE_CHANNEL, member))
      .leaving((member: PresenceMember) => removeMember(PLAYER_PRESENCE_CHANNEL, member))

    isSubscribed.value = true
  }

  const unsubscribe = () => {
    leaveAll()
    isSubscribed.value = false
  }

  watch(
    () => realtime.isConnected.value,
    (connected) => {
      if (connected) {
        subscribe()
        return
      }

      leaveAll()
      isSubscribed.value = false
    },
    { immediate: true },
  )

  return {
    stats,
    subscribe,
    unsubscribe,
  }
}
