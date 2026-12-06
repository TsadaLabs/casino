<script setup lang="ts">
import SettingsSectionLayout from '~/components/admin/SettingsSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})
</script>

<template>
  <SettingsSectionLayout>
    <div class="space-y-4">
      <section class="rounded-xl border border-zinc-800 bg-zinc-900">
        <header class="space-y-1 border-b border-zinc-800 p-6">
          <h2 class="text-lg font-semibold text-white">Platform Status</h2>
          <p class="text-sm text-zinc-400">Control platform availability</p>
        </header>

        <div class="space-y-4 p-6">
          <div class="flex items-center justify-between">
            <div>
              <p class="text-sm font-medium text-zinc-300">Maintenance Mode</p>
              <p class="text-sm text-zinc-500">Temporarily disable the platform</p>
            </div>
            <input type="checkbox" class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500">
          </div>

          <div class="h-px bg-zinc-800" />

          <div class="flex items-center justify-between">
            <div>
              <p class="text-sm font-medium text-zinc-300">New User Registration</p>
              <p class="text-sm text-zinc-500">Allow new users to register</p>
            </div>
            <input type="checkbox" checked class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500">
          </div>
        </div>
      </section>
    </div>
  </SettingsSectionLayout>
</template>
