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
        <h2 class="text-lg font-semibold text-white">Email Notifications</h2>
        <p class="text-sm text-zinc-400">Configure email notification preferences</p>
      </header>

      <div class="space-y-4 p-6">
        <div class="flex items-center justify-between">
          <div>
            <p class="text-sm font-medium text-zinc-300">New User Registration</p>
            <p class="text-sm text-zinc-500">Notify when a new user registers</p>
          </div>
          <input type="checkbox" checked class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500">
        </div>

        <div class="h-px bg-zinc-800" />

        <div class="flex items-center justify-between">
          <div>
            <p class="text-sm font-medium text-zinc-300">Large Transactions</p>
            <p class="text-sm text-zinc-500">Notify for transactions over $5,000</p>
          </div>
          <input type="checkbox" checked class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500">
        </div>

        <div class="h-px bg-zinc-800" />

        <div class="flex items-center justify-between">
          <div>
            <p class="text-sm font-medium text-zinc-300">Security Alerts</p>
            <p class="text-sm text-zinc-500">Notify about security events</p>
          </div>
          <input type="checkbox" checked class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500">
        </div>

        <div class="h-px bg-zinc-800" />

        <div class="flex items-center justify-between">
          <div>
            <p class="text-sm font-medium text-zinc-300">System Updates</p>
            <p class="text-sm text-zinc-500">Notify about system updates</p>
          </div>
          <input type="checkbox" class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500">
        </div>

        <div class="h-px bg-zinc-800" />

        <div class="space-y-2">
          <label for="admin-email" class="text-sm font-medium text-zinc-300">Admin Email</label>
          <input id="admin-email" type="email" value="admin@royalcasino.com" class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
        </div>

        <button type="button" class="rounded-md bg-amber-500 px-4 py-2 text-sm font-medium text-white hover:bg-amber-600">Save Changes</button>
      </div>
    </section>

    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="space-y-1 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Push Notifications</h2>
        <p class="text-sm text-zinc-400">Configure push notification settings</p>
      </header>

      <div class="space-y-4 p-6">
        <div class="flex items-center justify-between">
          <div>
            <p class="text-sm font-medium text-zinc-300">Promotional Notifications</p>
            <p class="text-sm text-zinc-500">Send promotional offers to users</p>
          </div>
          <input type="checkbox" checked class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500">
        </div>

        <div class="h-px bg-zinc-800" />

        <div class="flex items-center justify-between">
          <div>
            <p class="text-sm font-medium text-zinc-300">Game Updates</p>
            <p class="text-sm text-zinc-500">Notify users about new games</p>
          </div>
          <input type="checkbox" checked class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500">
        </div>
      </div>
    </section>
    </div>
  </SettingsSectionLayout>
</template>
