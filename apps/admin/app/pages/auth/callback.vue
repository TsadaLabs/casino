<script setup lang="ts">
const errorMessage = 'Email-link verification is no longer supported. Please register and verify using the OTP code from your email.'
</script>

<template>
  <main class="flex min-h-screen items-center justify-center bg-slate-100 px-4 py-10">
    <section class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 text-center">
      <p class="text-sm font-medium uppercase tracking-wide text-slate-500">TSADA</p>
      <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900">Sign In Required</h1>

      <div class="mt-6 space-y-4">
        <p class="rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">
          {{ errorMessage }}
        </p>

        <NuxtLink to="/register" class="inline-block rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800">
          Go to registration
        </NuxtLink>
      </div>
    </section>
  </main>
</template>
