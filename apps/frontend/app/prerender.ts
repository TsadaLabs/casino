import { readFile, writeFile } from 'node:fs/promises'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createMemoryHistory } from 'vue-router'
import App from './app.vue'
import { playerRouter, publicPages } from './router'
import { demoHead, demoTitle, demoUrl } from '../shared/tsadaDemo'

async function generate(template: string, path: string, title: string, demo = false) {
  const router = playerRouter(createMemoryHistory())
  await router.push(path)
  await router.isReady()
  const app = createSSRApp(App).use(router).provide('showDemo', demo)
  const body = await renderToString(app)
  const html = template
    .replace('<title>Casino</title>', `<title>${title}</title>${demo ? demoHead : ''}`)
    .replace('<div id="app"></div>', () => `<div id="app" inert>${body}</div>`)
  const name = demo ? 'demo' : path.slice(1) || 'index'
  await writeFile(`dist/${name}.html`, html)
}

export async function prerender() {
  const template = await readFile('dist/index.html', 'utf8')
  await writeFile('dist/player.html', template)
  for (const page of publicPages) await generate(template, page.path, page.meta.title)
  await generate(template, '/', demoTitle, true)
  const robots = 'User-Agent: *\nDisallow:\n'
  await writeFile('dist/robots.txt', robots)
  await writeFile('dist/demo-robots.txt', robots + `Sitemap: ${demoUrl}sitemap.xml\n`)
  await writeFile('dist/sitemap.xml', `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url><loc>${demoUrl}</loc></url>
</urlset>\n`)
}
