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
        <h2 class="text-lg font-semibold text-white">API Keys</h2>
        <p class="text-sm text-zinc-400">Manage API keys for third-party integrations</p>
      </header>

      <div class="space-y-4 p-6">
        <div class="space-y-2">
          <label for="api-key" class="text-sm font-medium text-zinc-300">Public API Key</label>
          <div class="flex gap-2">
            <input id="api-key" type="text" value="pk_live_1234567890abcdef" readonly class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
            <button type="button" class="rounded-md border border-zinc-700 px-4 py-2 text-sm text-zinc-300 hover:bg-zinc-800">Copy</button>
          </div>
        </div>

        <div class="space-y-2">
          <label for="secret-key" class="text-sm font-medium text-zinc-300">Secret API Key</label>
          <div class="flex gap-2">
            <input id="secret-key" type="password" value="sk_live_abcdef1234567890" readonly class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
            <button type="button" class="rounded-md border border-zinc-700 px-4 py-2 text-sm text-zinc-300 hover:bg-zinc-800">Show</button>
          </div>
        </div>

        <button type="button" class="rounded-md bg-amber-500 px-4 py-2 text-sm font-medium text-white hover:bg-amber-600">Generate New Keys</button>
      </div>
    </section>

    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="space-y-1 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Webhooks</h2>
        <p class="text-sm text-zinc-400">Configure webhook endpoints</p>
      </header>

      <div class="space-y-4 p-6">
        <div class="space-y-2">
          <label for="webhook-url" class="text-sm font-medium text-zinc-300">Webhook URL</label>
          <input id="webhook-url" type="url" placeholder="https://your-domain.com/webhook" class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
        </div>

        <div class="flex items-center justify-between">
          <div>
            <p class="text-sm font-medium text-zinc-300">Enable Webhooks</p>
            <p class="text-sm text-zinc-500">Receive real-time event notifications</p>
          </div>
          <input type="checkbox" class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500">
        </div>

        <button type="button" class="rounded-md bg-amber-500 px-4 py-2 text-sm font-medium text-white hover:bg-amber-600">Save Webhook</button>
      </div>
    </section>

    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="space-y-1 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Rate Limiting</h2>
        <p class="text-sm text-zinc-400">Configure API rate limits</p>
      </header>

      <div class="space-y-4 p-6">
        <div class="space-y-2">
          <label for="rate-limit" class="text-sm font-medium text-zinc-300">Requests per minute</label>
          <input id="rate-limit" type="number" value="100" class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
        </div>

        <button type="button" class="rounded-md bg-amber-500 px-4 py-2 text-sm font-medium text-white hover:bg-amber-600">Update Limits</button>
      </div>
    </section>
    </div>
  </SettingsSectionLayout>
</template>
