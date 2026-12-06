export type TrackingAttribution = {
  utmSource: string | null
  utmMedium: string | null
  utmCampaign: string | null
  utmContent: string | null
  utmTerm: string | null
  gclid: string | null
  fbclid: string | null
  ttclid: string | null
  msclkid: string | null
  affiliateCode: string | null
  promoCode: string | null
}

export type TrackingRequestContext = {
  fullUrl: string
  path: string
  query: Record<string, string | string[]>
  referrer: string | null
  userAgent: string | null
  acceptLanguage: string | null
  ip: string | null
  country: string | null
  cfRay: string | null
}

export type TrackingBootstrapPayload = TrackingRequestContext & {
  visitorId: string
  sessionId: string
  isNewVisitor: boolean
  isNewSession: boolean
  attribution: TrackingAttribution
  userId: string | null
}

export type TrackingSSRState = {
  visitorId: string
  sessionId: string
  isNewVisitor: boolean
  isNewSession: boolean
  country: string | null
  userId: string | null
}

const UUID_REGEX = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i

const pickFirstValue = (value: string | string[] | null | undefined): string | null => {
  if (Array.isArray(value)) {
    const first = value.find((entry) => typeof entry === 'string' && entry.length > 0)
    return first ?? null
  }

  if (typeof value !== 'string') {
    return null
  }

  return value.length > 0 ? value : null
}

const readQueryValue = (url: URL, keys: string[]): string | null => {
  for (const key of keys) {
    const value = url.searchParams.get(key)

    if (typeof value === 'string' && value.length > 0) {
      return value
    }
  }

  return null
}

export const isValidUuid = (value: string | null | undefined): value is string => {
  return typeof value === 'string' && UUID_REGEX.test(value)
}

export const generateUuid = (): string => {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID()
  }

  return `${Date.now()}-${Math.random().toString(36).slice(2, 10)}-${Math.random().toString(36).slice(2, 10)}`
}

export const resolveIdentifier = (cookieValue: string | null | undefined) => {
  if (isValidUuid(cookieValue)) {
    return {
      id: cookieValue,
      isNew: false,
    }
  }

  return {
    id: generateUuid(),
    isNew: true,
  }
}

export const extractQueryObject = (url: URL): Record<string, string | string[]> => {
  const query: Record<string, string | string[]> = {}

  for (const [key, value] of url.searchParams.entries()) {
    const existing = query[key]

    if (typeof existing === 'undefined') {
      query[key] = value
      continue
    }

    if (Array.isArray(existing)) {
      existing.push(value)
      continue
    }

    query[key] = [existing, value]
  }

  return query
}

export const extractAttribution = (url: URL): TrackingAttribution => {
  return {
    utmSource: readQueryValue(url, ['utm_source']),
    utmMedium: readQueryValue(url, ['utm_medium']),
    utmCampaign: readQueryValue(url, ['utm_campaign']),
    utmContent: readQueryValue(url, ['utm_content']),
    utmTerm: readQueryValue(url, ['utm_term']),
    gclid: readQueryValue(url, ['gclid']),
    fbclid: readQueryValue(url, ['fbclid']),
    ttclid: readQueryValue(url, ['ttclid']),
    msclkid: readQueryValue(url, ['msclkid']),
    affiliateCode: readQueryValue(url, ['aff', 'affiliate', 'ref']),
    promoCode: readQueryValue(url, ['promo', 'promo_code']),
  }
}

export const extractAttributionKeys = (attribution: TrackingAttribution): string[] => {
  return Object.entries(attribution)
    .filter(([, value]) => typeof value === 'string' && value.length > 0)
    .map(([key]) => key)
}

export const extractRequestContext = (
  requestUrl: URL,
  headers: Record<string, string | string[] | undefined>,
): TrackingRequestContext => {
  return {
    fullUrl: requestUrl.toString(),
    path: requestUrl.pathname,
    query: extractQueryObject(requestUrl),
    referrer: pickFirstValue(headers.referer ?? headers.referrer),
    userAgent: pickFirstValue(headers['user-agent']),
    acceptLanguage: pickFirstValue(headers['accept-language']),
    ip: pickFirstValue(headers['cf-connecting-ip']),
    country: pickFirstValue(headers['cf-ipcountry']),
    cfRay: pickFirstValue(headers['cf-ray']),
  }
}

export const buildTrackingBootstrapPayload = (input: {
  visitorId: string
  sessionId: string
  isNewVisitor: boolean
  isNewSession: boolean
  requestContext: TrackingRequestContext
  attribution: TrackingAttribution
  userId: string | null
}): TrackingBootstrapPayload => {
  return {
    visitorId: input.visitorId,
    sessionId: input.sessionId,
    isNewVisitor: input.isNewVisitor,
    isNewSession: input.isNewSession,
    fullUrl: input.requestContext.fullUrl,
    path: input.requestContext.path,
    query: input.requestContext.query,
    attribution: input.attribution,
    referrer: input.requestContext.referrer,
    userAgent: input.requestContext.userAgent,
    acceptLanguage: input.requestContext.acceptLanguage,
    ip: input.requestContext.ip,
    country: input.requestContext.country,
    cfRay: input.requestContext.cfRay,
    userId: input.userId,
  }
}
