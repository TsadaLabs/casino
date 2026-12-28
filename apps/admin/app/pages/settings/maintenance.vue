<script setup lang="ts">
import SettingsSectionLayout from '~/components/admin/SettingsSectionLayout.vue'

definePageMeta({ layout: 'dashboard' })

const modes = [
  { value: 'open', label: 'Open', description: 'Show the casino as usual.' },
  { value: 'coming_soon', label: 'Coming soon', description: 'Show a launch announcement.' },
  { value: 'maintenance', label: 'Maintenance', description: 'Show an update with a retry button.' },
] as const
type Notice = {
  mode: typeof modes[number]['value']
  headline: string
  accent: string
  message: string
  footer: string
}
const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const form = ref<Notice>()
const active = ref<Notice['mode']>()
const busy = ref(true)
const error = ref('')
const saved = ref(false)
const status = computed(() => modes.find(mode => mode.value === active.value)?.label)
const soon = computed(() => form.value?.mode === 'coming_soon')

async function request(save = false) {
  busy.value = true
  error.value = ''
  saved.value = false
  try {
    const { data } = await $fetch<{ data: Notice }>('/api/admin/settings/maintenance', {
      baseURL: config.public.apiBaseUrl,
      headers: authHeader.value,
      method: save ? 'PUT' : 'GET',
      body: save ? form.value : undefined,
    })
    active.value = data.mode
    form.value = data
    saved.value = save
  } catch (cause: any) {
    error.value = cause?.data?.message ?? 'Could not update site status. Please try again.'
  } finally {
    busy.value = false
  }
}

onMounted(() => request())
</script>

<template>
  <SettingsSectionLayout>
    <form class="rounded-xl border border-zinc-800 bg-zinc-900" @submit.prevent="request(true)" @input="saved = false">
      <header class="space-y-2 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Player site</h2>
        <p v-if="status" class="text-sm text-zinc-300">Current status: <strong>{{ status }}</strong></p>
        <p class="text-sm text-zinc-400">Coming soon and Maintenance replace every player page and pause player API access. Administrators can still sign in here.</p>
      </header>
      <fieldset v-if="form" :disabled="busy" class="space-y-6 p-6 text-sm text-zinc-200">
        <div class="grid gap-3 lg:grid-cols-3">
          <label v-for="mode in modes" :key="mode.value" class="cursor-pointer rounded-lg border p-4" :class="form.mode === mode.value ? 'border-amber-500 bg-amber-500/5' : 'border-zinc-700'">
            <input v-model="form.mode" :value="mode.value" type="radio" name="mode" class="mr-2 accent-amber-500">
            <strong>{{ mode.label }}</strong>
            <span class="mt-1 block text-zinc-400">{{ mode.description }}</span>
          </label>
        </div>
        <div v-if="form.mode !== 'open'" class="space-y-4">
          <p>The page uses your site name and images from <NuxtLink class="text-amber-400 underline" to="/settings/branding">Branding</NuxtLink>. Reopening keeps this text for next time.</p>
          <div class="grid gap-4 md:grid-cols-2">
            <label>Headline
              <input v-model="form.headline" type="text" maxlength="80" :placeholder="soon ? 'Coming soon.' : 'We’ll be back soon.'">
            </label>
            <label>Highlighted line
              <input v-model="form.accent" type="text" maxlength="80" placeholder="Optional">
            </label>
          </div>
          <label>Message
            <textarea v-model="form.message" rows="3" maxlength="320" :placeholder="soon ? 'Optional' : 'We’re making some updates. Please try again in a few minutes.'" />
          </label>
          <label>Footer
            <input v-model="form.footer" type="text" maxlength="160" placeholder="Site name">
          </label>
        </div>
      </fieldset>
      <footer class="flex flex-wrap items-center gap-4 border-t border-zinc-800 p-6 text-sm">
        <button type="submit" class="rounded-lg bg-amber-400 px-4 py-2 font-semibold text-zinc-950 disabled:opacity-50" :disabled="busy || !form">
          {{ busy ? 'Please wait…' : 'Save site status' }}
        </button>
        <span v-if="saved" role="status" class="text-emerald-400">Site status saved.</span>
        <span v-if="error" role="alert" class="text-red-400">{{ error }}</span>
        <button v-if="!form && error" type="button" class="text-white underline" @click="request()">Retry</button>
      </footer>
    </form>
  </SettingsSectionLayout>
</template>

<style scoped>
label { display: block; }
input[type=text], textarea {
  display: block;
  width: 100%;
  margin-top: .5rem;
  padding: .7rem;
  background: #18181b;
  border: 1px solid #52525b;
  border-radius: .5rem;
}
</style>
