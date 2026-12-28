<script setup lang="ts">
import { afterLogin } from '~/utils/favoriteReturn'
import { usePlayerAuth } from '~/composables/usePlayerAuth'
import { usePlayerWallets } from '~/composables/usePlayerWallets'
import { useCountryBlocking } from '~/composables/useCountryBlocking'
import { ref, computed, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'

const router = useRouter()
const route = useRoute()
const { exchangeOAuthCode } = usePlayerAuth()
const { hydrateWallets, fetchWallets } = usePlayerWallets()
const { blockFromError } = useCountryBlocking()

const isLoading = ref(true)
const errorMessage = ref('')
const intent = computed(() => route.query.intent === 'register' ? 'register' : 'login')
const backPath = computed(() => intent.value === 'register' ? '/register' : '/login')
const backLabel = computed(() => intent.value === 'register' ? 'Back to registration' : 'Back to login')

onMounted(async () => {
  const error = route.query.error
  const message = route.query.message
  const code = route.query.code

  if (typeof error === 'string' && error !== '') {
    errorMessage.value = typeof message === 'string' && message !== ''
      ? message
      : 'OAuth sign in failed.'
    isLoading.value = false
    return
  }

  if (typeof code !== 'string' || code === '') {
    errorMessage.value = 'OAuth callback is missing a verification code.'
    isLoading.value = false
    return
  }

  try {
    const user = await exchangeOAuthCode(code)

    if (user.wallets && user.wallets.length > 0) {
      hydrateWallets(user.wallets)
    } else {
      await fetchWallets()
    }

    await router.replace(afterLogin())
  } catch (caught: any) {
    if (blockFromError(caught)) {
      return
    }

    const codeError = caught?.data?.errors?.code?.[0]
    const providerError = caught?.data?.errors?.provider?.[0]
    errorMessage.value = codeError ?? providerError ?? caught?.data?.message ?? 'OAuth sign in failed.'
    isLoading.value = false
  }
})
</script>

<template>
  <main class="mx-auto flex min-h-[60vh] w-full max-w-md flex-col justify-center px-4 py-10 sm:px-6 lg:px-8">
    <div class="rounded-lg border border-slate-800 bg-slate-950/60 px-5 py-6">
      <h1 class="text-xl font-bold text-slate-100">
        Social sign in
      </h1>

      <p v-if="isLoading" class="mt-3 text-sm text-slate-400">
        Completing sign in...
      </p>

      <div v-else class="mt-4 space-y-4">
        <p class="text-sm text-rose-400">
          {{ errorMessage }}
        </p>

        <RouterLink
          :to="backPath"
          class="inline-flex w-full items-center justify-center rounded-lg bg-emerald-500 px-4 py-2 font-semibold text-slate-950 transition hover:bg-action-hover"
        >
          {{ backLabel }}
        </RouterLink>
      </div>
    </div>
  </main>
</template>
