import { demoUrl, isTsadaDemo } from '#shared/tsadaDemo'

export default defineEventHandler((event) => {
  setHeader(event, 'Content-Type', 'text/plain; charset=utf-8')
  const demo = isTsadaDemo(getRequestURL(event).hostname)
  return 'User-Agent: *\nDisallow:\n' + (demo ? `Sitemap: ${demoUrl}sitemap.xml\n` : '')
})
