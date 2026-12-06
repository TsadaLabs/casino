<script setup lang="ts">
import { ref } from 'vue'
import { useDemoMode } from '~/composables/useDemoMode'

const email = ref('')
const password = ref('')
const pending = ref(false)
const errorMessage = ref('')

const { login } = useAdminAuth()
const { isDemoModeEnabled } = useDemoMode()

const submit = async () => {
  pending.value = true
  errorMessage.value = ''

  try {
    await login({
      email: email.value,
      password: password.value,
      device_name: 'admin-web',
    })

    await navigateTo('/')
  } catch (error: any) {
    errorMessage.value = error?.data?.errors?.email?.[0] ?? 'Login failed.'
  } finally {
    pending.value = false
  }
}
</script>

<template>
  <main class="flex min-h-screen items-center justify-center bg-slate-100 px-4 py-10">
    <section class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8">
      <div class="text-center">
        <p class="text-sm font-medium uppercase tracking-wide text-slate-500">TSADA</p>
        <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900">Admin Login</h1>
        <p class="mt-1 text-sm text-slate-600">Sign in to access the dashboard</p>
      </div>

      <form class="mt-8 space-y-5" @submit.prevent="submit">
        <div>
          <label for="email" class="mb-2 block text-sm font-medium text-slate-700">Email</label>
        <input
          id="email"
          v-model="email"
          type="email"
          required
            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-slate-900 outline-none transition focus:border-slate-500"
            placeholder="admin@tsadalabs.com"
        >
        </div>

        <div>
          <label for="password" class="mb-2 block text-sm font-medium text-slate-700">Password</label>
          <input
            id="password"
            v-model="password"
            type="password"
            required
            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-slate-900 outline-none transition focus:border-slate-500"
            placeholder="••••••••"
          >
        </div>

        <p v-if="errorMessage" class="rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">
          {{ errorMessage }}
        </p>

        <button
          type="submit"
          :disabled="pending"
          class="w-full rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-60"
        >
          {{ pending ? 'Signing in...' : 'Sign in' }}
        </button>
      </form>

      <p v-if="isDemoModeEnabled" class="mt-6 text-center text-sm text-slate-600">
        No admin account yet?
        <NuxtLink to="/register" class="font-semibold text-slate-900 underline-offset-2 hover:underline">
          Register in demo mode
        </NuxtLink>
      </p>
    </section>
  </main>
</template>
