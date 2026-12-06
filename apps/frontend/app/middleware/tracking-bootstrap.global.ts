import {
  buildTrackingBootstrapPayload,
  extractAttribution,
  extractAttributionKeys,
  extractRequestContext,
  resolveIdentifier,
} from '~/utils/trackingBootstrap'
import { useTrackingContext } from '~/composables/useTrackingContext'

type TrackingRuntimeConfig = {
  bootstrapPath?: string
  bootstrapTimeoutMs?: number
  internalToken?: string
  cookieDomain?: string
  visitorCookieTtlSeconds?: number
  sessionCookieTtlSeconds?: number
}

export default defineNuxtRouteMiddleware(async () => {
  if (!import.meta.server) {
    return
  }

  const config = useRuntimeConfig()
  const trackingConfig = (config.tracking ?? {}) as TrackingRuntimeConfig
  const requestUrl = useRequestURL()
  const requestHeaders = useRequestHeaders([
    'accept-language',
    'cf-connecting-ip',
    'cf-ipcountry',
    'cf-ray',
    'referer',
    'referrer',
    'user-agent',
  ])

  const cookieDomain = typeof trackingConfig.cookieDomain === 'string' && trackingConfig.cookieDomain.length > 0
    ? trackingConfig.cookieDomain
    : undefined

  const commonCookieOptions = {
    path: '/',
    sameSite: 'lax' as const,
    secure: import.meta.env.PROD,
    domain: cookieDomain,
  }

  const visitorCookie = useCookie<string | null>('vid', {
    ...commonCookieOptions,
    maxAge: Number(trackingConfig.visitorCookieTtlSeconds ?? 31536000),
    watch: false,
  })

  const sessionMaxAge = Number(trackingConfig.sessionCookieTtlSeconds ?? 0)

  const sessionCookie = useCookie<string | null>('sid', {
    ...commonCookieOptions,
    ...(sessionMaxAge > 0 ? { maxAge: sessionMaxAge } : {}),
    watch: false,
  })

  const visitorResolution = resolveIdentifier(visitorCookie.value)
  const sessionResolution = resolveIdentifier(sessionCookie.value)

  visitorCookie.value = visitorResolution.id
  sessionCookie.value = sessionResolution.id

  const requestContext = extractRequestContext(requestUrl, requestHeaders)
  const attribution = extractAttribution(requestUrl)

  console.info('[tracking] visitor resolved', {
    status: visitorResolution.isNew ? 'created' : 'reused',
  })
  console.info('[tracking] session resolved', {
    status: sessionResolution.isNew ? 'created' : 'reused',
  })
  console.info('[tracking] attribution detected', {
    keys: extractAttributionKeys(attribution),
  })

  const payload = buildTrackingBootstrapPayload({
    visitorId: visitorResolution.id,
    sessionId: sessionResolution.id,
    isNewVisitor: visitorResolution.isNew,
    isNewSession: sessionResolution.isNew,
    requestContext,
    attribution,
    userId: null,
  })

  const internalToken = typeof trackingConfig.internalToken === 'string' ? trackingConfig.internalToken : ''

  try {
    await $fetch(trackingConfig.bootstrapPath ?? '/api/internal/frontend-tracking/bootstrap', {
      method: 'POST',
      baseURL: config.apiInternalBaseUrl,
      timeout: Number(trackingConfig.bootstrapTimeoutMs ?? 1200),
      headers: internalToken.length > 0 ? { 'X-Internal-Token': internalToken } : undefined,
      body: payload,
    })

    console.info('[tracking] bootstrap success')
  } catch (error) {
    console.error('[tracking] bootstrap failed', {
      message: error instanceof Error ? error.message : String(error),
    })
  }

  const trackingContext = useTrackingContext()
  trackingContext.value = {
    visitorId: visitorResolution.id,
    sessionId: sessionResolution.id,
    isNewVisitor: visitorResolution.isNew,
    isNewSession: sessionResolution.isNew,
    country: requestContext.country,
    userId: null,
  }
})
