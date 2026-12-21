type Provider = {
  id: number
  slug: string
  is_active: boolean
  credential_configured?: boolean
  config?: { gamingdbx?: { api_key_configured?: boolean } }
}
type Run = {
  id: number
  status: 'queued' | 'running' | 'cancelling' | 'cancelled' | 'completed' | 'failed'
  mode: 'full' | 'incremental'
  processed_items: number
  total_items: number
  progress_percent: number
  created_at: string
  last_error?: string
  meta?: {
    resource?: string
    created_games?: number
    matched_games?: number
    catalog_games?: number
    full_import_done?: boolean
    catalog_studios?: number
    catalog_categories?: number
    with_covers?: number
    uncategorized?: number
  }
}
type Manifest = { games_count: number, studios_count: number, has_snapshot_cursor: boolean }

export function useCatalogSync() {
  const config = useRuntimeConfig()
  const { authHeader } = useAdminAuth()
  const endpoint = '/api/admin/providers/gamingdbx'
  const request = () => ({ baseURL: config.public.apiBaseUrl, headers: authHeader.value, retry: 0 })
  const provider = ref<Provider>()
  const runs = ref<Run[]>([])
  const preview = ref<Manifest>()
  const busy = ref(true)
  const error = ref('')
  const ready = computed(() => provider.value?.is_active && (provider.value.credential_configured || provider.value.config?.gamingdbx?.api_key_configured))
  const current = computed(() => runs.value[0])
  const active = computed(() => ['queued', 'running', 'cancelling'].includes(current.value?.status ?? ''))
  const summary = computed(() => runs.value.find(run => run.status === 'completed' && run.meta?.full_import_done)?.meta)
  const stage = computed(() => {
    if (current.value?.status === 'queued') return 'Waiting for worker'
    if (current.value?.status === 'cancelling') return 'Stopping after this page'
    if (current.value?.meta?.resource === 'studios') return 'Importing studios'
    if (current.value?.meta?.resource === 'games') return 'Importing games, categories and covers'
    return 'Applying catalog changes'
  })
  const metrics = computed(() => [
    { label: 'Games', value: summary.value?.catalog_games, to: '/games' },
    { label: 'Studios', value: summary.value?.catalog_studios, to: '/games/publishers' },
    { label: 'Categories', value: summary.value?.catalog_categories, to: '/games/categories' },
    { label: 'Games with covers', value: summary.value?.with_covers, to: '/games' },
  ])
  let timer: ReturnType<typeof setTimeout> | undefined
  let disposed = false

  async function refresh() {
    clearTimeout(timer)
    error.value = ''
    busy.value = true
    try {
      const [providers, history] = await Promise.all([
        $fetch<{ data: Provider[] }>('/api/admin/providers', { ...request(), query: { per_page: 100 } }),
        $fetch<{ data: Run[] }>(endpoint + '/sync-runs', { ...request(), query: { per_page: 10 } }),
      ])
      provider.value = providers.data.find(item => item.slug === 'gamingdbx')
      runs.value = history.data
      if (active.value || !ready.value) preview.value = undefined
      if (!disposed && active.value) timer = setTimeout(refresh, 3000)
    } catch {
      error.value = 'Could not load catalog status. Refresh to try again.'
    } finally {
      busy.value = false
    }
  }

  async function perform(action: 'preview' | 'full' | 'incremental' | 'cancel') {
    clearTimeout(timer)
    busy.value = true
    error.value = ''
    try {
      if (action === 'preview') {
        const response = await $fetch<{ data: Manifest }>(endpoint + '/test', { ...request(), method: 'POST' })
        if (!response.data.has_snapshot_cursor || response.data.games_count == null || response.data.studios_count == null) {
          throw new Error('Incomplete manifest')
        }
        preview.value = response.data
        return
      }
      const cancel = action === 'cancel'
      await $fetch(endpoint + '/sync-runs' + (cancel ? `/${current.value?.id}/cancel` : ''), {
        ...request(), method: 'POST', body: cancel ? undefined : { mode: action },
      })
      preview.value = undefined
      await refresh()
    } catch (e: any) {
      if (e?.statusCode === 409 || action === 'cancel') await refresh()
      error.value = action === 'preview' ? 'Could not read the GamingDBX catalog. Check the saved connection.' : e?.data?.message ?? 'Could not update the import. Refresh and try again.'
    } finally {
      busy.value = false
    }
  }

  function stop() {
    disposed = true
    clearTimeout(timer)
  }

  return { provider, runs, preview, busy, error, ready, current, active, summary, stage, metrics, refresh, perform, stop }
}
