import { readFile, readdir, writeFile } from 'node:fs/promises'
import { brotliCompressSync, gzipSync } from 'node:zlib'
import { prerender } from '../.cache/ssg/prerender.js'

await prerender()
const manifest = JSON.parse(await readFile('dist/.vite/manifest.json', 'utf8'))
const entry = manifest['index.html']
const initial = new Set()
function collect(chunk) {
  if (initial.has(chunk.file)) return
  initial.add(chunk.file)
  for (const css of chunk.css ?? []) initial.add(css)
  for (const key of chunk.imports ?? []) collect(manifest[key])
}
collect(entry)

const size = { js: 0, css: 0 }
for (const file of await readdir('dist/assets')) {
  const ext = file.split('.').pop()
  if (!Object.hasOwn(size, ext)) continue
  const path = 'assets/' + file
  const data = await readFile('dist/' + path)
  await writeFile('dist/' + path + '.gz', gzipSync(data, { level: 9 }))
  if (initial.has(path)) size[ext] += brotliCompressSync(data).length
}
console.log('Initial Brotli bytes', size)
if (size.js > 70000 || size.css > 20000) throw new Error('Initial asset budget exceeded')
