import { config } from '../config.ts'

function identifier(name: 'vid' | 'sid') {
  const saved = document.cookie.split('; ').find(entry => entry.startsWith(name + '='))?.split('=')[1]
  if (saved && /^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/i.test(saved)) return saved
  const id = crypto.randomUUID()
  const ttl = name === 'vid' ? '; Max-Age=31536000' : ''
  document.cookie = `${name}=${id}; Path=/; SameSite=Lax${ttl}${location.protocol === 'https:' ? '; Secure' : ''}`
  return id
}

export async function recordVisit(url: URL) {
  return fetch(config.apiBaseUrl + '/api/public/visit', {
    method: 'POST',
    keepalive: true,
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      visitorId: identifier('vid'), sessionId: identifier('sid'),
      path: url.pathname + url.search,
      referrer: document.referrer ? new URL(document.referrer).origin : '',
    }),
  })
}

export function startGoogleTag(id: string) {
  const target = window as Window & { dataLayer?: unknown[]; gtag?: (...args: unknown[]) => void }
  const queue = target.dataLayer ??= []
  target.gtag = function () { queue.push(arguments) }
  target.gtag('js', new Date())
  target.gtag('config', id)
  const script = document.createElement('script')
  script.async = true
  script.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(id)
  document.head.append(script)
}
