<script setup lang="ts">
import { computed, ref } from 'vue'

const { categories, publishers, gameSections, lobbySettings } = await useCasinoState()

const searchQuery = ref('')

const hasSearch = computed(() => searchQuery.value.trim().length > 0)
</script>

<template>
  <main class="pb-6">
    <CasinoBanners />
    <CasinoSearchBar v-model="searchQuery" />
    <CasinoSearchResults
      v-if="hasSearch"
      :query="searchQuery"
    />
    <CasinoLobby
      v-else
      :categories="categories"
      :publishers="publishers"
      :game-sections="gameSections"
      :lobby-settings="lobbySettings"
    />
  </main>
</template>
