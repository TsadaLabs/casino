<script setup lang="ts">
import { lobbyBootstrap } from '~/composables/useBootstrap'
import { ref, computed, onBeforeUnmount, onMounted, watch } from 'vue'
import type { PublicBootstrapBanner } from '~/composables/useBootstrap'

const AUTOPLAY_INTERVAL_MS = 5000

void lobbyBootstrap.start()

const current = ref(0)
let autoplayTimer: number | undefined

const banners = computed(() => lobbyBootstrap.data.value?.data?.banners?.placements?.home_carousel ?? [])
const hasBanners = computed(() => banners.value.length > 0)
const maxIndex = computed(() => Math.max(banners.value.length - 1, 0))

const trackStyle = computed(() => ({
  marginLeft: `-${current.value * 100}%`
}))

const slideStyle = computed(() => ({
  flexBasis: '100%'
}))

const next = () => {
  if (maxIndex.value === 0) {
    current.value = 0
    return
  }

  current.value = current.value >= maxIndex.value ? 0 : current.value + 1
}

const prev = () => {
  if (maxIndex.value === 0) {
    current.value = 0
    return
  }

  current.value = current.value <= 0 ? maxIndex.value : current.value - 1
}

const restartAutoplay = () => {
  if (autoplayTimer) {
    window.clearInterval(autoplayTimer)
  }

  if (maxIndex.value > 0) {
    autoplayTimer = window.setInterval(next, AUTOPLAY_INTERVAL_MS)
  }
}

const goNext = () => {
  if (maxIndex.value === 0) {
    return
  }

  next()
  restartAutoplay()
}

const goPrev = () => {
  if (maxIndex.value === 0) {
    return
  }

  prev()
  restartAutoplay()
}

const bannerHref = (banner: PublicBootstrapBanner): string | null => {
  if (banner.link_type === 'none') {
    return null
  }

  if (banner.link_type === 'bonus') {
    return '/promotions'
  }

  if (banner.link_type === 'game' && banner.link_target) {
    return `/games/${banner.link_target}`
  }

  if (banner.link_type === 'category' && banner.link_target) {
    return `/categories/${banner.link_target}`
  }

  return banner.link_target
}

const isExternalBanner = (banner: PublicBootstrapBanner): boolean => banner.link_type === 'external'

onMounted(() => {
  restartAutoplay()
})

onBeforeUnmount(() => {
  if (autoplayTimer) {
    window.clearInterval(autoplayTimer)
  }
})

watch([banners, maxIndex], () => {
  current.value = Math.min(current.value, maxIndex.value)

  restartAutoplay()
})
</script>

<template>
  <section v-if="hasBanners" class="mx-auto max-w-7xl px-4 pt-4 sm:px-6 lg:px-8">
    <div class="relative">
      <div class="overflow-hidden">
        <div
          class="flex w-full transition-[margin-left] duration-500 ease-out"
          :style="trackStyle"
        >
          <article
            v-for="(banner, index) in banners"
            :key="banner.id"
            class="shrink-0"
            :style="slideStyle"
          >
            <div class="relative aspect-[4/3] overflow-hidden rounded-2xl border border-slate-800 bg-slate-900 sm:aspect-[2/1] lg:aspect-[5/2]">
              <picture class="block h-full w-full">
                <source v-if="banner.mobile_image_url" media="(max-width: 639px)" :srcset="banner.mobile_image_url">
                <img
                  :src="banner.image_url"
                  :loading="index === 0 ? 'eager' : 'lazy'"
                  :fetchpriority="index === 0 ? 'high' : 'low'"
                  :alt="banner.title"
                  class="h-full w-full object-cover object-[65%_center]"
                >
              </picture>

              <div class="absolute inset-0 flex items-center px-5 py-4 sm:px-8 lg:px-12 xl:px-16">
                <div class="max-w-[62%] sm:max-w-md lg:max-w-[460px]">
                  <h2 class="text-2xl font-bold leading-tight text-[#fff] [text-shadow:0_2px_12px_rgba(0,0,0,0.95)] sm:text-3xl lg:text-5xl">
                    {{ banner.title }}
                  </h2>
                  <p v-if="banner.subtitle" class="mt-2 text-sm leading-snug text-[#f1f5f9] [text-shadow:0_2px_10px_rgba(0,0,0,0.95)] sm:text-base lg:mt-3 lg:text-xl">
                    {{ banner.subtitle }}
                  </p>

                  <a
                    v-if="banner.cta_label && bannerHref(banner) && isExternalBanner(banner)"
                    :href="bannerHref(banner) ?? undefined"
                    class="mt-4 inline-flex min-h-11 items-center justify-center rounded-lg bg-emerald-400 px-5 py-2 text-sm font-semibold text-slate-950 transition hover:bg-emerald-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300 focus-visible:ring-offset-2 focus-visible:ring-offset-slate-950 sm:mt-5 sm:min-h-12 sm:px-6 sm:text-base"
                    rel="noopener noreferrer"
                  >
                    {{ banner.cta_label }}
                  </a>

                  <RouterLink
                    v-else-if="banner.cta_label && bannerHref(banner)"
                    :to="bannerHref(banner) ?? '/'"
                    class="mt-4 inline-flex min-h-11 items-center justify-center rounded-lg bg-emerald-400 px-5 py-2 text-sm font-semibold text-slate-950 transition hover:bg-emerald-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300 focus-visible:ring-offset-2 focus-visible:ring-offset-slate-950 sm:mt-5 sm:min-h-12 sm:px-6 sm:text-base"
                  >
                    {{ banner.cta_label }}
                  </RouterLink>

                  <span
                    v-else-if="banner.cta_label"
                    class="mt-4 inline-flex min-h-11 items-center justify-center rounded-lg bg-emerald-400 px-5 py-2 text-sm font-semibold text-slate-950 sm:mt-5 sm:min-h-12 sm:px-6 sm:text-base"
                  >
                    {{ banner.cta_label }}
                  </span>
                </div>
              </div>
            </div>
          </article>
        </div>
      </div>

      <button
        v-if="maxIndex > 0"
        type="button"
        aria-label="Previous banner"
        class="absolute left-3 top-1/2 z-10 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full border border-slate-700 bg-slate-950/80 text-xl leading-none text-white shadow-lg transition hover:border-emerald-400 hover:bg-slate-900 disabled:cursor-not-allowed disabled:opacity-40"
        @click="goPrev"
      >
        ‹
      </button>

      <button
        v-if="maxIndex > 0"
        type="button"
        aria-label="Next banner"
        class="absolute right-3 top-1/2 z-10 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full border border-slate-700 bg-slate-950/80 text-xl leading-none text-white shadow-lg transition hover:border-emerald-400 hover:bg-slate-900 disabled:cursor-not-allowed disabled:opacity-40"
        @click="goNext"
      >
        ›
      </button>
    </div>
  </section>
</template>
