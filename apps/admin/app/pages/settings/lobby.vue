<script setup lang="ts">
import SettingsSectionLayout from '~/components/admin/SettingsSectionLayout.vue'

definePageMeta({ layout: 'dashboard' })

type LobbySettings = {
  favorites_enabled: boolean
  favorites_order: number
  favorites_games_limit: number
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const settings = ref<LobbySettings>()
const busy = ref(true)
const error = ref('')
const saved = ref(false)

async function request(save = false) {
  busy.value = true
  error.value = ''
  saved.value = false
  try {
    const response = await $fetch<{ data: LobbySettings }>('/api/admin/settings/lobby', {
      baseURL: config.public.apiBaseUrl,
      headers: authHeader.value,
      method: save ? 'PUT' : 'GET',
      body: save ? settings.value : undefined,
    })
    settings.value = response.data
    saved.value = save
  } catch (cause: any) {
    error.value = cause?.data?.message ?? 'Could not update lobby settings. Please try again.'
  } finally {
    busy.value = false
  }
}

onMounted(() => request())
</script>

<template>
  <SettingsSectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="space-y-1 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Lobby favorites</h2>
        <p class="text-sm text-zinc-400">Show signed-in players their most recently saved games. The row stays hidden when no titles are available.</p>
      </header>
      <form class="space-y-5 p-6" @submit.prevent="request(true)" @input="saved = false">
        <fieldset v-if="settings" class="space-y-5" :disabled="busy">
          <label class="flex items-center gap-3 text-sm font-medium text-zinc-100">
            <input v-model="settings.favorites_enabled" type="checkbox" class="size-4 accent-amber-500">
            Show Favorites in the lobby
          </label>
          <div class="grid gap-5 sm:grid-cols-2">
            <label class="space-y-2 text-sm text-zinc-200">
              <span>Favorites position</span>
              <input v-model.number="settings.favorites_order" type="number" min="1" max="100" step="1" required
                class="block w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 focus:border-amber-500 focus:outline-none">
              <span class="block text-xs text-zinc-400">Count rows below search, starting at 1. Positions beyond the last row append Favorites.</span>
            </label>
            <label class="space-y-2 text-sm text-zinc-200">
              <span>Maximum games</span>
              <input v-model.number="settings.favorites_games_limit" type="number" min="1" max="20" step="1" required
                class="block w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 focus:border-amber-500 focus:outline-none">
              <span class="block text-xs text-zinc-400">Show 1 to 20 games. See all opens the full list in the player’s account.</span>
            </label>
          </div>
        </fieldset>
        <p v-else-if="busy" role="status" class="text-sm text-zinc-400">Loading lobby settings…</p>
        <div class="flex flex-wrap items-center justify-end gap-4">
          <p v-if="error" role="alert" class="mr-auto text-sm text-rose-300">{{ error }}</p>
          <p v-if="saved" role="status" class="mr-auto text-sm text-emerald-300">Lobby settings saved.</p>
          <button v-if="settings" type="submit" :disabled="busy"
            class="rounded-md bg-amber-500 px-4 py-2 text-sm font-semibold text-zinc-950 hover:bg-amber-400 disabled:opacity-60">
            {{ busy ? 'Saving…' : 'Save settings' }}
          </button>
          <button v-else-if="!busy" type="button" class="text-sm text-amber-400" @click="request()">Retry</button>
        </div>
      </form>
    </section>
  </SettingsSectionLayout>
</template>
