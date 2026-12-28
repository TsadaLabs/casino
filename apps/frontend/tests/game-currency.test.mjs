import assert from 'node:assert/strict'
import { test } from 'node:test'
import { preferredGameCurrency, sessionRate } from '../app/utils/gameCurrency.ts'

test('game currency is restricted to the catalog independently of the wallet', () => {
  const games = [{ id: 1, code: 'USD' }, { id: 2, code: 'NGN' }, { id: 3, code: 'EUR' }]
  assert.equal(preferredGameCurrency(games, 3, true), 2)
  assert.equal(preferredGameCurrency(games, 3, false), 3)
  assert.equal(preferredGameCurrency(games, 7, false), 1)
  assert.equal(preferredGameCurrency(games.slice(0, 1), 7, true), 1)
  assert.equal(preferredGameCurrency([], 7, true), null)
})

test('display the pinned quote without floating point conversion', () => {
  assert.equal(sessionRate('NGN', 'USDT', '1500.000000000000'), '1 USDT ≈ 1500 NGN')
  assert.equal(sessionRate('EUR', 'BTC', '0.000000000123'), '1 BTC ≈ 0.000000000123 EUR')
  assert.equal(sessionRate('NGN', 'NGN'), '')
})
