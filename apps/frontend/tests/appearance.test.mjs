import assert from 'node:assert/strict'
import { test } from 'node:test'
import { configureAppearance, selectThemeProfile, useAppearance } from '../app/composables/useAppearance.ts'

test('profile choices stay separate, respect operator controls and reset on logout', () => {
  const values = new Map()
  const colors = new Map()
  const root = {
    dataset: {},
    style: {
      setProperty: (key, value) => colors.set(key, value),
      removeProperty: key => colors.delete(key),
    },
  }
  globalThis.document = { documentElement: root }
  globalThis.window = { matchMedia: () => ({ matches: false, addEventListener() {} }) }
  globalThis.localStorage = {
    getItem: key => values.get(key),
    setItem: (key, value) => values.set(key, value),
  }

  const settings = { mode: 'auto', allow_switch: true, light: { accent: '#5b21b6' } }
  configureAppearance(settings)
  const { preference, canSwitch } = useAppearance()
  selectThemeProfile(10)
  assert.equal(preference.value, 'auto')
  assert.equal(colors.get('--casino-accent'), '91 33 182')
  preference.value = 'dark'
  assert.equal(colors.has('--casino-accent'), false)
  selectThemeProfile(20)
  assert.equal(preference.value, 'auto')
  preference.value = 'light'
  selectThemeProfile(10)
  assert.equal(root.dataset.theme, 'dark')

  configureAppearance({ ...settings, mode: 'light', allow_switch: false })
  assert.equal(canSwitch.value, false)
  assert.equal(root.dataset.theme, 'light')
  preference.value = 'auto'
  configureAppearance(settings)
  assert.equal(preference.value, 'dark')
  selectThemeProfile(undefined)
  assert.equal(preference.value, 'auto')
  assert.equal(root.dataset.theme, 'light')
})
