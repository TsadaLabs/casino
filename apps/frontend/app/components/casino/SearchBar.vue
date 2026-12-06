<script setup lang="ts">
const modelValue = defineModel<string>({
  default: '',
})
</script>

<template>
  <section class="mx-auto max-w-7xl px-4 pt-4 sm:px-6 lg:px-8">
    <div class="rounded-xl border border-slate-800 bg-slate-900 p-3">
      <label for="home-search" class="mb-2 block text-xs uppercase tracking-wider text-slate-400">Search games</label>
      <input
        id="home-search"
        type="text"
        v-model="modelValue"
        placeholder="Search by game or provider"
        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm outline-none ring-emerald-400 placeholder:text-slate-500 focus:ring-2"
      />
    </div>
  </section>
</template>
