import { computed, shallowRef, toValue, watchEffect, type MaybeRefOrGetter } from 'vue'
import { ofetch } from 'ofetch'
import { config } from '../config.ts'
import { useCountryBlocking } from './useCountryBlocking.ts'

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
      clearTimeout(timeout)
      signal?.removeEventListener('abort', cancel)
      if (!signal?.aborted) pending.value = false
    }
  }
  return { data, error, pending, status, load }
}

// Shared public data is loaded once per document, outside component lifetimes.
export function sharedResource<T>(path: string) {
  const state = resource<T>()
  let request: Promise<void> | undefined
  return { ...state, start: () => request ??= state.load(path) }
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
