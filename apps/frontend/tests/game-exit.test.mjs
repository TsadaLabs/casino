import assert from 'node:assert/strict'
import { test } from 'node:test'
import { gameOrigin, isGameExit } from '../app/utils/gameExit.ts'

test('Game exit requires the current player window, trusted origin and close event', () => {
  const player = {}
  const origin = gameOrigin('https://play.example.invalid/r/game/')
  const event = { source: player, origin, data: { type: 'igsp:close' } }
  assert.equal(isGameExit(event, player, origin), true)
  for (const change of [{source: {}}, {origin: 'null'}, {origin: origin + '.evil.invalid'}, {data: null}, {data: {type: 'close'}}]) {
    assert.equal(isGameExit({...event, ...change}, player, origin), false)
  }
  assert.equal(isGameExit({...event,source:null}, null, origin), false)
  assert.equal(isGameExit(event, player, null), false)
})

test('Game exit never trusts opaque or malformed launch URLs', () => {
  for (const value of ['null', 'javascript:void(0)', '//example.invalid', 'http://example.invalid/', 'https://x@y.invalid']) {
    assert.equal(gameOrigin(value), null)
  }
  assert.equal(gameOrigin('http://127.0.0.1:18090/r/game/'), 'http://127.0.0.1:18090')
})
