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
        <h2 class="text-lg font-semibold text-white">Payment Methods</h2>
        <p class="text-sm text-zinc-400">Enable or disable payment methods</p>
      </header>

      <div class="space-y-4 p-6">
        <div class="flex items-center justify-between">
          <div>
            <p class="text-sm font-medium text-zinc-300">Credit/Debit Cards</p>
            <p class="text-sm text-zinc-500">Visa, Mastercard, American Express</p>
          </div>
          <input type="checkbox" checked class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500">
        </div>

        <div class="h-px bg-zinc-800" />

        <div class="flex items-center justify-between">
          <div>
            <p class="text-sm font-medium text-zinc-300">Cryptocurrency</p>
            <p class="text-sm text-zinc-500">Bitcoin, Ethereum, USDT</p>
          </div>
          <input type="checkbox" checked class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500">
        </div>

        <div class="h-px bg-zinc-800" />

        <div class="flex items-center justify-between">
          <div>
            <p class="text-sm font-medium text-zinc-300">E-Wallets</p>
            <p class="text-sm text-zinc-500">PayPal, Skrill, Neteller</p>
          </div>
          <input type="checkbox" checked class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500">
        </div>

        <div class="h-px bg-zinc-800" />

        <div class="flex items-center justify-between">
          <div>
            <p class="text-sm font-medium text-zinc-300">Bank Transfer</p>
            <p class="text-sm text-zinc-500">Wire transfer</p>
          </div>
          <input type="checkbox" class="h-4 w-4 rounded border-zinc-700 bg-zinc-800 text-amber-500">
        </div>
      </div>
    </section>

    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="space-y-1 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Limits & Fees</h2>
        <p class="text-sm text-zinc-400">Configure transaction limits and fees</p>
      </header>

      <div class="space-y-4 p-6">
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div class="space-y-2">
            <label for="min-deposit" class="text-sm font-medium text-zinc-300">Min Deposit ($)</label>
            <input id="min-deposit" type="number" value="10" class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
          </div>
          <div class="space-y-2">
            <label for="max-deposit" class="text-sm font-medium text-zinc-300">Max Deposit ($)</label>
            <input id="max-deposit" type="number" value="10000" class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
          </div>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div class="space-y-2">
            <label for="min-withdrawal" class="text-sm font-medium text-zinc-300">Min Withdrawal ($)</label>
            <input id="min-withdrawal" type="number" value="20" class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
          </div>
          <div class="space-y-2">
            <label for="max-withdrawal" class="text-sm font-medium text-zinc-300">Max Withdrawal ($)</label>
            <input id="max-withdrawal" type="number" value="5000" class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
          </div>
        </div>

        <div class="space-y-2">
          <label for="withdrawal-fee" class="text-sm font-medium text-zinc-300">Withdrawal Fee (%)</label>
          <input id="withdrawal-fee" type="number" value="2" step="0.1" class="w-full rounded-md border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
        </div>

        <button type="button" class="rounded-md bg-amber-500 px-4 py-2 text-sm font-medium text-white hover:bg-amber-600">Save Changes</button>
      </div>
    </section>
    </div>
  </SettingsSectionLayout>
</template>
