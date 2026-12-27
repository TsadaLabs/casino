<script setup lang="ts">
definePageMeta({ layout: 'dashboard' })

type Game = {
  id: number
  name: string
  studio: string
  thumbnail: string
  has_demo: boolean
  available: boolean
  is_active: boolean
  currencies: string[]
  rtp?: string
}
type Catalog = {
  configured: boolean
  operator?: string
  player_origin?: string
  test_wallet?: boolean
  games?: Game[]
}
type Action = 'test' | 'sync' | 'publish' | 'pause' | 'load'
const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const catalog = ref<Catalog>()
const busy = ref<Action>()
const notice = ref('')
const error = ref('')
const selected = ref<number[]>([])
const filter = ref('')
const games = computed(() => catalog.value?.games ?? [])
const visible = computed(() => games.value.filter(g => [g.name, g.studio].some(s => s.toLowerCase().includes(filter.value.trim().toLowerCase()))))
const published = computed(() => games.value.filter(g => g.is_active).length)
const canPublish = (g: Game) => g.available && g.currencies.length && (g.has_demo || catalog.value?.test_wallet)
const selectable = computed(() => visible.value.filter(g => g.is_active || canPublish(g)))
const chosen = computed(() => selectable.value.filter(g => selected.value.includes(g.id)))
const all = computed(() => selectable.value.length > 0 && chosen.value.length === selectable.value.length)
watch(filter, () => { selected.value = [] })

async function run(action: Action) {
  if (busy.value) return
  busy.value = action
  error.value = notice.value = ''
  const baseURL = config.public.apiBaseUrl
  const headers = authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined
  const path = '/api/admin/providers/tsada-rgs'
  try {
    if (action === 'test') {
      const { data } = await $fetch<{ data: { studios: number, games: number } }>(path + '/test', { method: 'POST', baseURL, headers })
      notice.value = `Catalog verified · ${data.studios} studios · ${data.games} games`
      return
    }
    const ids = chosen.value.filter(g => g.is_active === (action === 'pause')).map(g => g.id)
    const { data } = await $fetch<{ data: Catalog }>(action === 'load' ? path : path + '/' + action, {
      method: action === 'load' ? 'GET' : 'POST',
      baseURL,
      headers,
      body: action === 'publish' || action === 'pause' ? { game_ids: ids } : undefined,
    })
    catalog.value = data
    selected.value = []
    if (action === 'sync') notice.value = 'Catalog synced. New games start as drafts.'
    if (action === 'publish' || action === 'pause') notice.value = `${ids.length} games ${action === 'pause' ? 'paused' : 'published'}.`
  }
  catch (e: unknown) {
    error.value = (e as { data?: { message?: string } }).data?.message || 'Could not load the catalog. Check the connection and try again.'
  }
  finally {
    busy.value = undefined
  }
}
onMounted(() => run('load'))
</script>

<template>
  <section class="space-y-5 text-sm text-zinc-300">
    <NuxtLink to="/providers" class="text-zinc-400 hover:text-white">← Providers</NuxtLink>
    <header class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold tracking-tight text-white">Tsada RGS</h1>
        <p v-if="catalog?.configured" class="mt-1 break-all text-zinc-400">
          {{ catalog.operator }} · {{ catalog.player_origin }} · {{ catalog.test_wallet ? 'Test funds' : 'Demo only' }}
        </p>
      </div>
      <div v-if="catalog?.configured" class="flex gap-2">
        <button class="secondary" :disabled="!!busy" @click="run('test')">{{ busy === 'test' ? 'Testing…' : 'Test connection' }}</button>
        <button class="primary" :disabled="!!busy" @click="run('sync')">{{ busy === 'sync' ? 'Syncing…' : 'Sync catalog' }}</button>
      </div>
    </header>
    <p v-if="error" role="alert" class="text-rose-300">{{ error }} <button class="underline" @click="run('load')">Reload</button></p>
    <p v-if="notice" role="status" class="text-emerald-300">{{ notice }}</p>
    <p v-if="busy === 'load'" role="status">Loading catalog…</p>
    <div v-else-if="catalog && !catalog.configured" class="rounded-xl border border-zinc-800 bg-zinc-900 p-5">
      <h2 class="mb-2 font-semibold text-white">Sandbox connection required</h2>
      Configure <code>CASINO_IGSP_FILE</code> on the API server and restart the API before importing games.
    </div>
    <template v-else-if="catalog?.configured">
      <p v-if="!games.length" class="rounded-xl border border-dashed border-zinc-700 p-8 text-center">
        No games imported. Test the connection, then sync the catalog to review drafts.
      </p>
      <div v-else class="rounded-xl border border-zinc-800 bg-zinc-900">
        <div class="flex flex-wrap items-center gap-3 p-4">
          <input v-model="filter" type="search" aria-label="Filter games" placeholder="Search title or studio" class="min-w-0 flex-auto rounded-lg border border-zinc-700 bg-zinc-950 px-3 py-2">
          <span>{{ published }} of {{ games.length }} live</span>
          <button class="secondary" :disabled="!!busy || !chosen.some(g => g.is_active)" @click="run('pause')">Pause</button>
          <button class="primary" :disabled="!!busy || !chosen.some(g => !g.is_active)" @click="run('publish')">Publish</button>
        </div>
        <label class="flex items-center gap-3 bg-zinc-800/60 px-4 py-2 text-xs">
          <input type="checkbox" :checked="all" :disabled="!!busy || !selectable.length" @change="selected = all ? [] : selectable.map(g => g.id)">
          Select available games · {{ chosen.length }} selected
        </label>
        <label v-for="g in visible" :key="g.id" class="flex flex-wrap items-center gap-3 border-t border-zinc-800 px-4 py-3 hover:bg-zinc-800/40">
          <input v-model="selected" type="checkbox" :value="g.id" :disabled="!!busy || (!g.is_active && !canPublish(g))">
          <img :src="g.thumbnail" alt="" loading="lazy" referrerpolicy="no-referrer" class="size-12 rounded-lg object-cover">
          <span class="min-w-32 flex-1">
            <strong class="block text-white">{{ g.name }}</strong>
            <span class="text-xs text-zinc-400">{{ g.studio }}<template v-if="g.rtp"> · {{ +(Number(g.rtp) * 100).toFixed(2) }}% RTP</template></span>
          </span>
          <span class="text-xs">{{ g.currencies.join(', ') || 'No compatible currency' }}</span>
          <span class="w-24 text-right font-medium" :class="g.is_active ? 'text-emerald-300' : 'text-zinc-400'">
            {{ g.is_active ? 'Live' : !g.available ? 'Withdrawn' : !canPublish(g) ? 'Unavailable' : 'Draft' }}
          </span>
        </label>
        <p v-if="!visible.length" class="p-5 text-center">No matching games.</p>
      </div>
    </template>
  </section>
</template>

<style scoped>
button.primary, button.secondary { border-radius: .5rem; padding: .5rem 1rem; font-weight: 600; cursor: pointer; }
.primary { background: #fbbf24; color: #18181b; }
.secondary { border: 1px solid #52525b; color: white; }
button:disabled { opacity: .45; cursor: default; }
button:enabled:hover { filter: brightness(1.1); }
input[type=checkbox] { accent-color: #fbbf24; width: 1rem; height: 1rem; }
</style>
