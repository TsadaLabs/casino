<script setup lang="ts">
type Session = {
  id: string
  device_name: string
  current: boolean
  created_at: string
  last_used_at: string | null
  expires_at: string
}

const { token } = useAdminAuth()
const config = useRuntimeConfig()
const sessions = ref<Session[]>([])
const pending = ref(false)
const error = ref('')
const formatTime = (value: string) => new Date(value).toLocaleString()
const endpoint = '/api/admin/auth/sessions'

async function refresh(target?: string) {
  const current = token.value
  if (!current || pending.value) return
  const headers = { Authorization: `Bearer ${current}` }
  const baseURL = config.public.apiBaseUrl
  pending.value = true
  error.value = ''
  try {
    if (target) {
      await $fetch(`${endpoint}/${target}`, { baseURL, headers, method: 'DELETE', retry: 0 })
      if (current !== token.value) return
    }
    const result = await $fetch<{ data: Session[] }>(endpoint, { baseURL, headers, retry: 0 })
    if (current === token.value) sessions.value = result.data
  } catch (e: any) {
    if (current !== token.value) return
    error.value = e?.response?.status === 401
      ? 'This session has ended. Sign in again.'
      : 'Could not confirm active sessions. Refresh to check their status.'
    sessions.value = []
  } finally {
    pending.value = false
  }
}

onMounted(() => refresh())
</script>

<template>
  <section class="space-y-4 rounded-xl border border-zinc-800 bg-zinc-900 p-5 sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 class="text-lg font-semibold text-white">Active sessions</h2>
      <button type="button" class="text-sm text-zinc-300 hover:text-white disabled:opacity-50" :disabled="pending" @click="refresh()">
        {{ pending ? 'Updating…' : 'Refresh sessions' }}
      </button>
    </div>
    <p v-if="error" role="alert" class="text-sm text-rose-300">{{ error }}</p>
    <ul class="divide-y divide-zinc-800">
      <li v-for="session in sessions" :key="session.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
        <div class="min-w-0 space-y-1">
          <div class="flex flex-wrap items-center gap-2 text-sm font-medium">
            <span class="break-all text-zinc-100">{{ session.device_name || 'Web browser' }}</span>
            <span v-if="session.current" class="rounded bg-emerald-500/10 px-2 py-1 text-xs text-emerald-300">Current session</span>
          </div>
          <p class="text-xs text-zinc-400">Signed in {{ formatTime(session.created_at) }} · Expires {{ formatTime(session.expires_at) }}</p>
        </div>
        <button
          v-if="!session.current" type="button" :disabled="pending"
          class="text-sm font-medium text-rose-300 hover:text-rose-200 disabled:opacity-50"
          @click="refresh(session.id)"
        >End session</button>
      </li>
    </ul>
    <button
      v-if="sessions.length > 1" type="button" :disabled="pending"
      class="rounded-lg border border-zinc-700 px-3 py-2 text-sm text-zinc-200 hover:bg-zinc-800 disabled:opacity-50"
      @click="refresh('others')"
    >End other sessions</button>
  </section>
</template>
