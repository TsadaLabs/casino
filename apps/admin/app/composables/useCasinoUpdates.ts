type UpdateAction = 'set_channel' | 'check' | 'prepare' | 'install' | 'cancel'
type UpdateReport = {
  current: string | null
  channel: 'stable' | 'preview'
  can_change_channel: boolean
  phase: string
  available: boolean
  owner: boolean
  compatible: boolean
  error?: string
  checked_at?: number
  scheduled_at?: number
  plan?: string
  migrations?: number
  release?: { version: string, id?: string, verified: boolean, notes?: string, minimum?: string }
  history: Array<{ current: string, target: string, actor: number, result: string, finished_at: number, message?: string, backup?: string }>
}

export const useCasinoUpdates = () => {
  const { authHeader, token } = useAdminAuth()
  const config = useRuntimeConfig()
  const report = useState<UpdateReport | null>('casino-update-report', () => null)
  const error = useState('casino-update-error', () => '')
  const sending = useState('casino-update-sending', () => false)
  const deploying = computed(() => ['downloading', 'draining', 'backup', 'backed_up', 'migrating', 'starting', 'health', 'rollback'].includes(report.value?.phase ?? ''))
  const busy = computed(() => sending.value || deploying.value || ['checking', 'preparing'].includes(report.value?.phase ?? ''))

  async function request(action?: UpdateAction, body?: Record<string, unknown>) {
    const session = token.value
    if (sending.value || !session) return
    const previous = report.value
    if (action) sending.value = true
    try {
      const result = await $fetch<{ data: UpdateReport }>('/api/admin/settings/updates' + (action ? '/' + action : ''), {
        baseURL: config.public.apiBaseUrl,
        headers: { ...authHeader.value, Accept: 'application/json' },
        method: action ? 'POST' : 'GET',
        body,
        retry: 0,
        timeout: 8000,
      })
      if (token.value !== session || (!action && (sending.value || previous !== report.value))) return
      report.value = result.data
      if (action) error.value = ''
      return result.data
    } catch (e: any) {
      if (token.value !== session || (!action && (sending.value || previous !== report.value))) return
      if (action) error.value = e?.data?.message ?? 'Request interrupted. Check the deployment status before retrying.'
      else if (!deploying.value && previous?.phase !== 'scheduled') report.value = null
    } finally {
      if (action) sending.value = false
    }
  }

  return { report, error, busy, deploying, request }
}
