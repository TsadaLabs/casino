<script setup lang="ts">
import { computed, ref } from 'vue'
import { demoUrl, isTsadaDemo } from '#shared/tsadaDemo'

const showDemo = isTsadaDemo(useRequestURL().hostname)
if (showDemo) {
  const title = 'Online Casino Software Demo | TsadaBet by TsadaLabs'
  const description = 'Explore the TsadaBet player lobby, see how TsadaLabs Casino works and review the source code and setup guide for this self-hosted iGaming platform.'
  useHead({ link: [{ rel: 'canonical', href: demoUrl }] })
  useSeoMeta({
    title, description, ogTitle: title, ogDescription: description,
    ogUrl: demoUrl, ogType: 'website', ogSiteName: 'TsadaBet',
  })
}

const { categories, publishers, gameSections, lobbySettings } = await useCasinoState()

const searchQuery = ref('')

const hasSearch = computed(() => searchQuery.value.trim().length > 0)
</script>

<template>
  <main class="pb-6">
    <header v-if="showDemo" class="mx-auto max-w-7xl px-4 pt-4 sm:px-6 lg:px-8">
      <div class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900 bg-cover bg-center md:bg-[url('/banners/banner-3.svg')]">
        <div class="bg-gradient-to-r from-slate-900 via-slate-900 to-transparent px-5 py-6 sm:px-9 sm:py-9">
          <p class="text-xs font-semibold uppercase tracking-widest text-emerald-300">TsadaBet by TsadaLabs</p>
          <h1 class="mt-2 text-2xl font-bold tracking-tight sm:text-4xl">Open-source casino platform demo</h1>
          <p class="mt-3 max-w-lg text-sm leading-6 text-slate-300 sm:text-base">
            Explore the player lobby and see how it connects to the operator dashboard and wallet ledger.
            Please use test data only and do not send funds.
          </p>
          <div class="mt-5 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm font-semibold">
            <a href="https://tsadalabs.com/products/open-source-casino" class="rounded-lg bg-emerald-400 px-4 py-3 text-slate-950 hover:bg-emerald-300">Explore the platform</a>
            <a href="https://github.com/TsadaLabs/casino" class="py-3 text-emerald-300 hover:underline">View source on GitHub ↗</a>
          </div>
        </div>
      </div>
    </header>
    <CasinoBanners />
    <CasinoSearchBar v-model="searchQuery" />
    <CasinoSearchResults
      v-if="hasSearch"
      :query="searchQuery"
    />
    <CasinoLobby
      v-else-if="!showDemo || categories.length || publishers.length || gameSections.length"
      :categories="categories"
      :publishers="publishers"
      :game-sections="gameSections"
      :lobby-settings="lobbySettings"
    />
    <section v-if="showDemo" class="mx-auto max-w-7xl px-4 pt-8 text-sm leading-6 text-slate-300 sm:px-6 lg:px-8">
      <h2 class="text-lg font-semibold text-slate-100">How the demo works</h2>
      <p v-if="!gameSections.length" class="mt-2">There are currently no games on display in this lobby.</p>
      <p class="mt-2 max-w-3xl">
        TsadaBet runs on <a class="text-emerald-300 hover:underline" href="https://tsadalabs.com/">TsadaLabs</a>
        Casino. Operators choose which games, providers and promotions appear here.
        The <a class="text-emerald-300 hover:underline" href="https://tsadalabs.com/docs/casino">setup guide</a>
        explains how to run your own copy and connect the Nuxt lobby to the Laravel API.
      </p>
    </section>
  </main>
</template>
