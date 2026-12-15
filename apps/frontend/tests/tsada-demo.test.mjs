import assert from 'node:assert/strict'
import { test } from 'node:test'
import { demoUrl, isTsadaDemo } from '../shared/tsadaDemo.ts'

test('only the official demo host gets the banner, canonical and sitemap', () => {
  assert.equal(isTsadaDemo(new URL(demoUrl).hostname), true)
  for (const host of ['', 'play.example.com', 'tsadabet.com.example.com', 'other.tsadabet.com', 'localhost']) {
    assert.equal(isTsadaDemo(host), false)
  }
})
