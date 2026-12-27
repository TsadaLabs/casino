<script setup lang="ts">
definePageMeta({
  layout: 'dashboard',
})

type Provider = {
  id: number
  name: string
  display_name: string | null
  slug: string
  type: string
  is_active: boolean
}

const groupNames = new Map([
  ['game', 'Games'],
  ['catalog', 'Game catalog'],
  ['payment', 'Payments'],
  ['auth', 'Authentication'],
  ['email', 'Email'],
  ['tracking', 'Tracking'],
])

const providerDetails = new Map([
  ['slotegrator', { logo: 'slotegrator.png', style: 'bg-black p-2', description: 'Game aggregation' }],
  ['gamingdbx', { logo: 'gamingdbx.png', style: 'bg-white p-1', description: 'Game and studio metadata' }],
  ['dummy', { logo: 'beaker.svg', style: 'bg-violet-400/10 p-2', description: 'Test payments' }],
  ['cpay', { logo: 'cpay.png', style: '', description: 'Crypto payments' }],
  ['google-oauth', { logo: 'google.svg', style: 'bg-white p-2.5', description: 'Sign in with Google' }],
  ['facebook-oauth', { logo: 'facebook.svg', style: 'bg-white p-2', description: 'Sign in with Facebook' }],
  ['resend', { logo: 'resend.svg', style: 'bg-black', description: 'Transactional email' }],
  ['google-tag', { logo: 'google-tag.svg', style: 'bg-white p-2', description: 'Site analytics' }],
])

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const providers = ref<Provider[]>([])
const isLoading = ref(true)
const errorMessage = ref('')

const enabledCount = computed(() => providers.value.filter(provider => provider.is_active).length)

const groups = computed(() => {
  const byType = new Map<string, Provider[]>()
  for (const type of groupNames.keys()) byType.set(type, [])

  for (const provider of providers.value) {
    const items = byType.get(provider.type) ?? []
    items.push(provider)
    byType.set(provider.type, items)
  }

  return Array.from(byType, ([type, items]) => ({
    type,
    name: groupNames.get(type) ?? (type.replace(/[-_]/g, ' ') || 'Other'),
    items: items.map((provider) => {
      const details = providerDetails.get(provider.slug.toLowerCase())
      return {
        ...provider,
        logo: details?.logo ?? 'puzzle-piece.svg',
        logoStyle: details?.style ?? 'bg-zinc-800 p-2',
        description: provider.display_name?.trim() || details?.description || provider.slug,
      }
    }),
  })).filter(group => group.items.length > 0)
})

const loadProviders = async () => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<{ data: Provider[] }>('/api/admin/providers', {
      baseURL: config.public.apiBaseUrl,
      headers: authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined,
      query: { per_page: 100 },
    })

    providers.value = response.data ?? []
  } catch {
    errorMessage.value = 'Could not load providers. Check your connection or sign in again.'
  } finally {
    isLoading.value = false
  }
}

onMounted(loadProviders)
</script>

<template>
  <section class="@container space-y-3 [@media(min-height:800px)]:space-y-6">
    <header class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-2xl font-bold tracking-tight text-white">Providers</h1>
        <p v-if="!isLoading && !errorMessage && providers.length" class="mt-1 text-sm text-zinc-400">
          {{ enabledCount }} of {{ providers.length }} enabled
        </p>
      </div>
      <NuxtLink to="/providers/tsada-rgs" class="rounded-lg border border-zinc-700 px-4 py-2 text-sm font-medium text-amber-400 hover:border-amber-500">
        Tsada RGS catalog
      </NuxtLink>
    </header>

    <p v-if="isLoading" role="status" class="text-sm text-zinc-400">Loading providers…</p>
    <div
      v-else-if="errorMessage"
      role="alert"
      class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300"
    >
      {{ errorMessage }}
      <button type="button" class="font-medium underline underline-offset-4" @click="loadProviders">
        Try again
      </button>
    </div>
    <p v-else-if="!providers.length" role="status" class="text-sm text-zinc-400">No providers found.</p>

    <div v-else class="grid gap-4 @3xl:grid-cols-2 [@media(min-height:800px)]:gap-y-6">
      <section
        v-for="group in groups"
        :key="group.type"
        class="min-w-0 space-y-2 [@media(min-height:800px)]:space-y-3"
        :class="{ 'col-span-full': group.items.length > 1 }"
      >
        <h2 class="text-base font-semibold text-zinc-100 first-letter:uppercase">{{ group.name }}</h2>
        <ul class="grid gap-4" :class="{ '@3xl:grid-cols-2': group.items.length > 1 }">
          <li v-for="provider in group.items" :key="provider.id" class="@container min-w-0">
            <NuxtLink
              :to="provider.slug === 'tsada-rgs' ? '/providers/tsada-rgs' : `/providers/${provider.id}`"
              class="group grid h-full grid-cols-[auto_1fr_auto] items-center gap-x-3 gap-y-2 rounded-xl border border-zinc-800 bg-zinc-900 px-4 py-3 transition-colors hover:border-amber-500/50 hover:bg-zinc-800/60 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-500 @sm:grid-cols-[auto_1fr_auto_auto] @md:gap-x-4 @md:px-5 [@media(min-height:800px)]:py-5"
            >
              <img
                :src="`/providers/${provider.logo}`"
                alt=""
                class="size-11 rounded-xl object-contain"
                :class="provider.logoStyle"
              >
              <span class="min-w-0 [overflow-wrap:anywhere]">
                <span class="block font-semibold text-white group-hover:text-amber-400">{{ provider.name }}</span>
                <span class="mt-0.5 block text-sm text-zinc-400">{{ provider.description }}</span>
              </span>
              <span
                class="col-start-2 inline-flex items-center gap-1.5 justify-self-start rounded-full px-2.5 py-1 text-xs font-medium @sm:col-start-auto"
                :class="provider.is_active ? 'bg-emerald-500/10 text-emerald-400' : 'bg-zinc-800 text-zinc-300'"
              >
                <span class="size-1.5 rounded-full" :class="provider.is_active ? 'bg-emerald-400' : 'bg-zinc-500'" />
                {{ provider.is_active ? 'Enabled' : 'Disabled' }}
              </span>
              <img src="/providers/chevron-right.svg" alt="" class="col-start-3 row-start-1 size-5 @sm:col-auto @sm:row-auto">
            </NuxtLink>
          </li>
        </ul>
      </section>
    </div>
  </section>
</template>
