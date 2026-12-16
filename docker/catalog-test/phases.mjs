import assert from 'node:assert/strict'

const phase = process.argv[2]
for (const path of ['games?search=routing', 'home']) {
  const response = await fetch('http://catalog-router-test:8088/api/public/' + path)
  if (phase === 'draining' || phase === 'closed') {
    assert.equal(response.status, 503)
    assert.equal(response.headers.get('Retry-After'), '60')
    assert.match(response.headers.get('Cache-Control'), /no-store/)
    assert.equal(response.headers.get('X-Test-Backend'), null)
    continue
  }
  assert.equal(response.status, 200)
  const rollback = phase === 'rollback-games' && path.startsWith('games')
  assert.equal(response.headers.get('X-Test-Backend'), rollback ? 'laravel' : 'go')
  const { data } = await response.json()
  const game = path === 'home' ? data.categories[0].games[0] : data[0]
  assert.equal(game.name, 'Catalog routing fixture')
}
console.log('PASS ' + phase)
