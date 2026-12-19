import { computed } from 'vue'
import { useAdminRealtime } from '~/composables/useAdminRealtime'

type AdminEvent = {
  id: number
  event_id: string
  event_type: string
  user_id: number | null
  user_email?: string | null
  timestamp: string | null
  event_details: Record<string, unknown> | null
  incident_id: string | null
  error_code: string | null
  provider_name: string | null
  source: string | null
}

type EventCollectionResponse = {
  data: AdminEvent[]
}

type AdminEventRecordedPayload = {
  event?: AdminEvent
}

type DashboardActivity = {
  id: string
  user: string
  action: string
  eventType: string
  time: string
  timestamp: string
  source: string
  userId: string
  eventId: string
  detailsPreview: string
  errorCode: string
  provider: string
  incidentId: string
  amount: string
}

const MAX_ACTIVITY_ITEMS = 5
const ADMIN_EVENTS_CHANNEL = 'private-dashboard.events'

const toRelativeTime = (value: string | null): string => {
  if (!value) {
    return 'just now'
  }

  const timestamp = new Date(value)

  if (Number.isNaN(timestamp.getTime())) {
    return 'just now'
  }

  const diffMs = timestamp.getTime() - Date.now()
  const diffMinutes = Math.round(diffMs / 60000)

  if (Math.abs(diffMinutes) < 1) {
    return 'just now'
  }

  const rtf = new Intl.RelativeTimeFormat('en', { numeric: 'auto' })

  if (Math.abs(diffMinutes) < 60) {
    return rtf.format(diffMinutes, 'minute')
  }

  const diffHours = Math.round(diffMinutes / 60)

  if (Math.abs(diffHours) < 24) {
    return rtf.format(diffHours, 'hour')
  }

  const diffDays = Math.round(diffHours / 24)

  return rtf.format(diffDays, 'day')
}

const toAbsoluteTime = (value: string | null): string => {
  if (!value) {
    return '-'
  }

  const timestamp = new Date(value)

  if (Number.isNaN(timestamp.getTime())) {
    return value
  }

  return timestamp.toLocaleString('en-GB', {
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hour12: false,
  })
}

const humanizeEventType = (value: string | null | undefined): string => {
  if (typeof value !== 'string' || value.trim() === '') {
    return 'Event'
  }

  return value
    .trim()
    .replace(/[._]+/g, ' ')
    .replace(/\s+/g, ' ')
}

const summarizeDetails = (details: Record<string, unknown> | null): string => {
  if (!details) {
    return '-'
  }

  const entries = Object.entries(details)
  if (entries.length === 0) {
    return '-'
  }

  return entries
    .slice(0, 3)
    .map(([key, value]) => {
      if (typeof value === 'string') {
        return `${key}=${value}`
      }

      if (typeof value === 'number' || typeof value === 'boolean') {
        return `${key}=${String(value)}`
      }

      return `${key}=[object]`
    })
    .join(' | ')
}

const detectAmount = (details: Record<string, unknown> | null): string => {
  if (!details) {
    return ''
  }

  const raw = details.amount ?? details.delta ?? details.value

  if (typeof raw === 'number') {
    const prefix = raw > 0 ? '+' : ''
    return `${prefix}${raw}`
  }

  if (typeof raw === 'string' && raw.trim() !== '') {
    return raw.trim()
  }

  return ''
}

const isValidEvent = (value: unknown): value is AdminEvent => {
  if (!value || typeof value !== 'object') {
    return false
  }

  const candidate = value as Partial<AdminEvent>

  return typeof candidate.event_id === 'string' && candidate.event_id.trim() !== ''
}

export const useAdminDashboardRecentEvents = () => {
  const config = useRuntimeConfig()
  const { authHeader } = useAdminAuth()
  const realtime = useAdminRealtime()

  const events = useState<AdminEvent[]>('admin-dashboard-recent-events', () => [])
  const isLoading = useState<boolean>('admin-dashboard-recent-events-loading', () => false)
  const isSubscribed = useState<boolean>('admin-dashboard-recent-events-subscribed', () => false)
  const lastRefreshTick = useState<number>('admin-dashboard-recent-events-refresh-tick', () => Date.now())

  const upsertEvent = (nextEvent: unknown) => {
    if (!isValidEvent(nextEvent)) {
      return
    }

    const withoutExisting = events.value.filter(item => item.event_id !== nextEvent.event_id)
    events.value = [nextEvent, ...withoutExisting].slice(0, MAX_ACTIVITY_ITEMS)
  }

  const loadRecent = async () => {
    isLoading.value = true

    try {
      const headers = authHeader.value.Authorization
        ? { Authorization: authHeader.value.Authorization }
        : undefined

      const response = await $fetch<EventCollectionResponse>('/api/admin/events', {
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        headers,
        query: {
          per_page: MAX_ACTIVITY_ITEMS,
        },
      })

      events.value = (response.data ?? [])
        .filter(isValidEvent)
        .slice(0, MAX_ACTIVITY_ITEMS)
      lastRefreshTick.value = Date.now()
    } catch (error) {
      console.error('dashboard.recent_events.fetch_failed', error)
    } finally {
      isLoading.value = false
    }
  }

  const subscribe = () => {
    if (isSubscribed.value) {
      return
    }

    const channel = realtime.socket.value?.subscribe(ADMIN_EVENTS_CHANNEL)

    if (!channel) {
      return
    }

    channel.bind('admin.event.recorded', (payload: AdminEventRecordedPayload) => {
      if (!payload?.event) {
        return
      }

      upsertEvent(payload.event)
    })

    isSubscribed.value = true
  }

  const unsubscribe = () => {
    realtime.socket.value?.unsubscribe(ADMIN_EVENTS_CHANNEL)
    isSubscribed.value = false
  }

  watch(
    () => realtime.isConnected.value,
    (connected) => {
      if (connected) {
        subscribe()
        return
      }

      isSubscribed.value = false
    },
    { immediate: true },
  )

  const activities = computed<DashboardActivity[]>(() => {
    void lastRefreshTick.value

    return events.value
      .filter(isValidEvent)
      .map((event) => {
      const actorName = typeof event.user_email === 'string' && event.user_email.trim() !== ''
        ? event.user_email.trim()
        : (event.user_id ? `User #${event.user_id}` : 'System')

      return {
        id: event.event_id,
        user: actorName,
        action: humanizeEventType(event.event_type),
        eventType: event.event_type,
        time: toRelativeTime(event.timestamp),
        timestamp: toAbsoluteTime(event.timestamp),
        source: event.source ?? '-',
        userId: event.user_id ? String(event.user_id) : '-',
        eventId: event.event_id,
        detailsPreview: summarizeDetails(event.event_details),
        errorCode: event.error_code ?? '-',
        provider: event.provider_name ?? '-',
        incidentId: event.incident_id ?? '-',
        amount: detectAmount(event.event_details),
      }
      })
  })

  const start = async () => {
    await loadRecent()
    subscribe()
  }

  return {
    activities,
    isLoading,
    start,
    stop: unsubscribe,
    refresh: loadRecent,
  }
}
