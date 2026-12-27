<script setup lang="ts">
import { loadingPublicData, sharedResource } from '~/composables/usePublicData'
import { computed, ref, watchPostEffect } from 'vue'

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

const locale = typeof navigator === 'undefined' ? 'en' : navigator.language.split('-')[0]
const footer = sharedResource<FooterResponse>(`/api/public/footer?locale=${encodeURIComponent(locale)}`)
const sections = computed(() => footer.data.value?.data ?? [])
const sentinel = ref<HTMLElement>()

watchPostEffect((cleanup) => {
  if (!sentinel.value || footer.data.value || footer.error.value || loadingPublicData.value) return
  if (typeof IntersectionObserver === 'undefined') {
    void footer.start()
    return
  }
  const observer = new IntersectionObserver(([entry]) => {
    if (entry.isIntersecting) void footer.start()
  }, { rootMargin: '0px 0px 80px' })
  observer.observe(sentinel.value)
  cleanup(() => observer.disconnect())
})
</script>

<template>
  <!-- Observe the same top edge as the rendered footer, including its margin. -->
  <div v-if="!footer.data.value" ref="sentinel" class="mt-8" aria-hidden="true" />
  <footer v-if="sections.length" class="mt-8 border-t border-slate-800 bg-slate-950/90">
    <div class="mx-auto grid max-w-7xl gap-6 px-4 py-8 sm:px-6 lg:grid-cols-4 lg:px-8">
      <section v-for="section in sections" :key="section.id">
        <h4 class="mb-2 text-sm font-semibold">{{ section.title }}</h4>
        <ul class="space-y-1 text-sm text-slate-300">
          <li v-for="link in section.links" :key="link.id">
            <RouterLink
              v-if="link.link_type === 'internal'"
              :to="link.target"
              class="hover:text-emerald-300"
            >
              {{ link.label }}
            </RouterLink>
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
