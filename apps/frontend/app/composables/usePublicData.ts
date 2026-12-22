import { computed, shallowReactive, shallowRef, toValue, watchEffect, type MaybeRefOrGetter } from 'vue'
import { ofetch } from 'ofetch'
import { config } from '../config.ts'
import { useCountryBlocking } from './useCountryBlocking.ts'

// A short loading placeholder must not trigger the footer before the page expands.
const activeRequests = shallowReactive(new Set<AbortController>())
export const loadingPublicData = computed(() => activeRequests.size > 0)

function resource<T>() {
  const data = shallowRef<T>()
  const error = shallowRef<unknown>()
  const pending = shallowRef(true)
  const status = computed(() => pending.value ? 'pending' : error.value ? 'error' : 'success')

  async function load(path: string, query?: Record<string, unknown>, signal?: AbortSignal) {
    pending.value = true
    error.value = undefined
    data.value = undefined
    const controller = new AbortController()
    activeRequests.add(controller)
    const cancel = () => controller.abort()
    const timeout = setTimeout(cancel, 10000)
    signal?.addEventListener('abort', cancel, { once: true })
    try {
      const result = await ofetch<T>(path, {
        baseURL: config.apiBaseUrl, query, retry: 0, signal: controller.signal,
      })
      if (!signal?.aborted) data.value = result
    } catch (cause) {
      if (!signal?.aborted) {
        useCountryBlocking().blockFromError(cause)
        error.value = cause
      }
    } finally {
      activeRequests.delete(controller)
      clearTimeout(timeout)
      signal?.removeEventListener('abort', cancel)
      if (!signal?.aborted) pending.value = false
    }
  }
  return { data, error, pending, status, load }
}

// Shared resources survive route changes. Only successful responses get a lifetime.
export function sharedResource<T>(path: string, ttlMs = Infinity) {
  const state = resource<T>()
  let request: Promise<void> | undefined
  let expires = 0

  async function start() {
    if (typeof window === 'undefined' || Date.now() < expires) return
    request ??= state.load(path).then(() => {
      request = undefined
      if (!state.error.value) expires = Date.now() + ttlMs
    })
    return request
  }

  return { ...state, start }
}

export function usePublicData<T>(
  path: MaybeRefOrGetter<string>,
  query?: MaybeRefOrGetter<Record<string, unknown>>,
) {
  const state = resource<T>()
  if (!import.meta.env.SSR) {
    watchEffect((cleanup) => {
      const controller = new AbortController()
      cleanup(() => controller.abort())
      void state.load(toValue(path), toValue(query), controller.signal)
    })
  }
  return state
}
