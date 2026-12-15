import { demoUrl, isTsadaDemo } from '#shared/tsadaDemo'

export default defineEventHandler((event) => {
  if (!isTsadaDemo(getRequestURL(event).hostname)) {
    throw createError({ statusCode: 404 })
  }
  setHeader(event, 'Content-Type', 'application/xml; charset=utf-8')
  return `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url><loc>${demoUrl}</loc></url>
</urlset>`
})
