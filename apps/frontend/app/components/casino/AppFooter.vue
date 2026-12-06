<script setup lang="ts">
type FooterLink = {
  id: number
  label: string
  link_type: 'internal' | 'external' | 'email'
  target: string
  href: string
  sort_order: number
}

type FooterSection = {
  id: number
  title: string
  sort_order: number
  links: FooterLink[]
}

type FooterResponse = {
  data: FooterSection[]
}

const config = useRuntimeConfig()
const requestHeaders = useRequestHeaders(['accept-language'])

const fallbackSections: FooterSection[] = [
  {
    id: 1,
    title: 'Navigation',
    sort_order: 1,
    links: [
      { id: 11, label: 'Casino', link_type: 'internal', target: '/', href: '/', sort_order: 1 },
      { id: 12, label: 'Live Casino', link_type: 'internal', target: '/live-casino', href: '/live-casino', sort_order: 2 },
      { id: 13, label: 'Promotions', link_type: 'internal', target: '/promotions', href: '/promotions', sort_order: 3 },
      { id: 14, label: 'VIP Club', link_type: 'internal', target: '/vip-club', href: '/vip-club', sort_order: 4 },
    ],
  },
  {
    id: 2,
    title: 'Rules',
    sort_order: 2,
    links: [
      { id: 21, label: 'Terms & Conditions', link_type: 'internal', target: '/rules/terms-and-conditions', href: '/rules/terms-and-conditions', sort_order: 1 },
      { id: 22, label: 'Fair Play Policy', link_type: 'internal', target: '/rules/fair-play-policy', href: '/rules/fair-play-policy', sort_order: 2 },
      { id: 23, label: 'Privacy Policy', link_type: 'internal', target: '/rules/privacy-policy', href: '/rules/privacy-policy', sort_order: 3 },
    ],
  },
  {
    id: 3,
    title: 'Responsible Gambling',
    sort_order: 3,
    links: [
      { id: 31, label: 'Self-Exclusion', link_type: 'internal', target: '/responsible-gambling/self-exclusion', href: '/responsible-gambling/self-exclusion', sort_order: 1 },
      { id: 32, label: 'Deposit Limits', link_type: 'internal', target: '/responsible-gambling/deposit-limits', href: '/responsible-gambling/deposit-limits', sort_order: 2 },
      { id: 33, label: 'Support Resources', link_type: 'internal', target: '/responsible-gambling/support-resources', href: '/responsible-gambling/support-resources', sort_order: 3 },
    ],
  },
  {
    id: 4,
    title: 'Social & Support',
    sort_order: 4,
    links: [
      { id: 41, label: 'X (Twitter)', link_type: 'external', target: 'https://x.com', href: 'https://x.com', sort_order: 1 },
      { id: 42, label: 'Telegram', link_type: 'external', target: 'https://t.me', href: 'https://t.me', sort_order: 2 },
      { id: 43, label: 'Live Chat 24/7', link_type: 'external', target: 'https://t.me/tsadacasino', href: 'https://t.me/tsadacasino', sort_order: 3 },
      { id: 44, label: 'support@tsadacasino.local', link_type: 'email', target: 'support@tsadacasino.local', href: 'mailto:support@tsadacasino.local', sort_order: 4 },
    ],
  },
]

const sections = ref<FooterSection[]>(fallbackSections)

const currentLocale = () => {
  if (import.meta.server) {
    const header = requestHeaders['accept-language'] || 'en'
    const first = header.split(',')[0]?.trim() || 'en'
    return first.split('-')[0].toLowerCase()
  }

  if (import.meta.client) {
    const locale = document.documentElement.lang || navigator.language || 'en'
    return locale.split('-')[0].toLowerCase()
  }

  return 'en'
}

const { data: footerResponse } = await useAsyncData<FooterResponse>(
  `footer.${currentLocale()}`,
  () =>
    $fetch<FooterResponse>('/api/public/footer', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      query: {
        locale: currentLocale(),
      },
    }),
  {
    server: true,
    default: () => ({ data: fallbackSections }),
  },
)

if (Array.isArray(footerResponse.value?.data) && footerResponse.value.data.length > 0) {
  sections.value = footerResponse.value.data
}
</script>

<template>
  <footer class="mt-8 border-t border-slate-800 bg-slate-950/90">
    <div class="mx-auto grid max-w-7xl gap-6 px-4 py-8 sm:px-6 lg:grid-cols-4 lg:px-8">
      <section v-for="section in sections" :key="section.id">
        <h4 class="mb-2 text-sm font-semibold">{{ section.title }}</h4>
        <ul class="space-y-1 text-sm text-slate-300">
          <li v-for="link in section.links" :key="link.id">
            <NuxtLink
              v-if="link.link_type === 'internal'"
              :to="link.target"
              class="hover:text-emerald-300"
            >
              {{ link.label }}
            </NuxtLink>
            <a
              v-else
              :href="link.href"
              class="hover:text-emerald-300"
              :target="link.link_type === 'external' ? '_blank' : undefined"
              :rel="link.link_type === 'external' ? 'noopener noreferrer' : undefined"
            >
              {{ link.label }}
            </a>
          </li>
        </ul>
      </section>
    </div>
  </footer>
</template>
