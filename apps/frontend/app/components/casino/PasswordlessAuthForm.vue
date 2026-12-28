<script setup lang="ts">
import { afterLogin } from '~/utils/favoriteReturn'
import { usePlayerAuth } from '~/composables/usePlayerAuth'
import { usePlayerWallets } from '~/composables/usePlayerWallets'
import { useCountryBlocking } from '~/composables/useCountryBlocking'
import { useCasinoState } from '~/composables/useCasinoState'
import { usePublicData } from '~/composables/usePublicData'
import { ref, computed, watch, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'

const router = useRouter()
const props = withDefaults(defineProps<{
  intent?: 'login' | 'register'
}>(), {
  intent: 'login',
})

type AuthConfigResponse = {
  data: {
    registration_flow: 'email' | 'phone'
  }
}

const { startPasswordlessAuth, verifyPasswordlessAuth, resendPasswordlessAuth, startOAuth } = usePlayerAuth()
const { hydrateWallets, fetchWallets } = usePlayerWallets()
const { blockFromError } = useCountryBlocking()
const { casinoName, squareLogoUrl } = useCasinoState()

const { data: authConfig, pending: isConfigLoading, error: configError } = usePublicData<AuthConfigResponse>('/api/public/auth/config')

const registrationFlow = computed(() => authConfig.value?.data.registration_flow ?? 'email')
const identifier = ref('')
const termsAccepted = ref(false)
const challengeId = ref('')
const maskedIdentifier = ref('')
const otpCode = ref('')
const step = ref<'identifier' | 'otp'>('identifier')
const isSubmitting = ref(false)
const isResending = ref(false)
const errorMessage = ref('')
const termsError = ref('')
const showRegisterSuggestion = ref(false)
const successMessage = ref('')
const resendAvailableInSeconds = ref(0)
const countdownTimer = ref<number | null>(null)

const identifierLabel = computed(() => registrationFlow.value === 'phone' ? 'Phone number' : 'Email address')
const identifierPlaceholder = computed(() => registrationFlow.value === 'phone' ? '0801 234 5678' : 'you@example.com')
const canResend = computed(() => resendAvailableInSeconds.value <= 0 && !isResending.value)
const pageTitle = computed(() => props.intent === 'register' ? 'Create your account' : 'Log in to TsadaBet')
const submitLabel = computed(() => props.intent === 'register' ? 'Register' : 'Log in')

const stopCountdown = () => {
  if (countdownTimer.value) {
    window.clearInterval(countdownTimer.value)
    countdownTimer.value = null
  }
}

const startCountdown = (seconds: number) => {
  stopCountdown()
  resendAvailableInSeconds.value = Math.max(0, seconds)

  if (resendAvailableInSeconds.value <= 0) {
    return
  }

  countdownTimer.value = window.setInterval(() => {
    resendAvailableInSeconds.value = Math.max(0, resendAvailableInSeconds.value - 1)

    if (resendAvailableInSeconds.value <= 0) {
      stopCountdown()
    }
  }, 1000)
}

const submitIdentifier = async () => {
  errorMessage.value = ''
  termsError.value = ''
  showRegisterSuggestion.value = false
  successMessage.value = ''

  if (props.intent === 'register' && !termsAccepted.value) {
    termsError.value = 'Confirm that you are 18+ and accept the Terms and Privacy Policy.'
    return
  }

  isSubmitting.value = true

  try {
    const response = await startPasswordlessAuth({
      intent: props.intent,
      identifier: identifier.value,
      ...(props.intent === 'register' ? { terms_accepted: termsAccepted.value } : {}),
      device_name: 'frontend-web',
    })

    challengeId.value = response.data.challenge_id
    maskedIdentifier.value = response.data.masked_identifier
    step.value = 'otp'
    successMessage.value = response.message
    startCountdown(response.data.resend_available_in_seconds)
  } catch (error: any) {
    if (!blockFromError(error)) {
      const consentError = error?.data?.errors?.terms_accepted?.[0]

      if (consentError) {
        termsError.value = consentError
      } else {
        errorMessage.value = error?.data?.errors?.identifier?.[0]
        ?? error?.data?.message
        ?? 'Unable to send verification code.'
      }
    }
  } finally {
    isSubmitting.value = false
  }
}

const verifyOtp = async () => {
  errorMessage.value = ''
  showRegisterSuggestion.value = false
  successMessage.value = ''
  isSubmitting.value = true

  try {
    const player = await verifyPasswordlessAuth({
      challenge_id: challengeId.value,
      code: otpCode.value,
    })

    if (player.wallets && player.wallets.length > 0) {
      hydrateWallets(player.wallets)
    } else {
      await fetchWallets()
    }

    await router.replace(afterLogin())
  } catch (error: any) {
    if (!blockFromError(error)) {
      const identifierError = error?.data?.errors?.identifier?.[0]
      errorMessage.value = identifierError
        ?? error?.data?.errors?.code?.[0]
        ?? error?.data?.errors?.challenge_id?.[0]
        ?? error?.data?.message
        ?? 'Verification failed.'
      showRegisterSuggestion.value = Boolean(identifierError) && props.intent === 'login'
    }
  } finally {
    isSubmitting.value = false
  }
}

const resendOtp = async () => {
  if (!canResend.value) {
    return
  }

  errorMessage.value = ''
  showRegisterSuggestion.value = false
  successMessage.value = ''
  isResending.value = true

  try {
    const response = await resendPasswordlessAuth(challengeId.value)
    successMessage.value = response.message
    startCountdown(response.data.resend_available_in_seconds)
  } catch (error: any) {
    errorMessage.value = error?.data?.errors?.challenge_id?.[0]
      ?? error?.data?.message
      ?? 'Unable to resend verification code.'
  } finally {
    isResending.value = false
  }
}

const changeIdentifier = () => {
  step.value = 'identifier'
  challengeId.value = ''
  maskedIdentifier.value = ''
  otpCode.value = ''
  errorMessage.value = ''
  successMessage.value = ''
  stopCountdown()
}

const signInWithSocial = (provider: 'google' | 'facebook') => {
  errorMessage.value = ''
  termsError.value = ''
  successMessage.value = ''

  if (props.intent === 'register' && !termsAccepted.value) {
    termsError.value = 'Confirm that you are 18+ and accept the Terms and Privacy Policy.'
    return
  }

  startOAuth(provider, props.intent, termsAccepted.value)
}

watch(termsAccepted, (accepted) => {
  if (accepted) {
    termsError.value = ''
  }
})

onUnmounted(stopCountdown)
</script>

<template>
  <main class="mx-auto flex min-h-[calc(100vh-8rem)] w-full max-w-md items-center px-4 py-10">
    <section class="w-full rounded-2xl border border-slate-800 bg-slate-900/80 p-6 shadow-2xl sm:p-8">
      <template v-if="step === 'identifier'">
        <h1 class="sr-only">{{ pageTitle }}</h1>
        <div v-if="squareLogoUrl" class="mb-5 flex justify-center">
          <img
            :src="squareLogoUrl"
            :alt="`${casinoName} logo`"
            class="h-40 w-40 object-contain"
          >
        </div>
        <form class="space-y-5" @submit.prevent="submitIdentifier">
          <div>
            <label for="auth-identifier" class="mb-1.5 block text-sm font-medium text-slate-200">{{ identifierLabel }}</label>
            <div
              class="flex overflow-hidden rounded-lg border border-slate-700 bg-slate-950 focus-within:border-emerald-400"
            >
              <span v-if="registrationFlow === 'phone'" class="flex items-center border-r border-slate-700 px-3 text-sm text-slate-300">+234</span>
              <input
                id="auth-identifier"
                v-model="identifier"
                :type="registrationFlow === 'phone' ? 'tel' : 'email'"
                :inputmode="registrationFlow === 'phone' ? 'numeric' : 'email'"
                :autocomplete="registrationFlow === 'phone' ? 'tel-national' : 'email'"
                :placeholder="identifierPlaceholder"
                class="min-w-0 flex-1 bg-transparent px-3 py-3 text-white outline-none placeholder:text-slate-600"
                required
              >
            </div>
          </div>

          <div v-if="props.intent === 'register'">
            <label class="flex items-start gap-3 text-sm text-slate-400">
              <input
                v-model="termsAccepted"
                type="checkbox"
                class="mt-0.5 h-4 w-4 rounded border-slate-600 bg-slate-950 text-emerald-500"
              >
              <span>
                I confirm that I am 18+ and accept the
                <RouterLink to="/rules/terms-and-conditions" class="text-emerald-400 hover:text-emerald-300">Terms</RouterLink>
                and
                <RouterLink to="/rules/privacy-policy" class="text-emerald-400 hover:text-emerald-300">Privacy Policy</RouterLink>.
              </span>
            </label>
            <p v-if="termsError" class="mt-2 text-sm text-rose-400" role="alert">
              {{ termsError }}
            </p>
          </div>

          <button
            type="submit"
            class="w-full rounded-lg bg-emerald-500 px-4 py-3 font-semibold text-slate-950 transition hover:bg-action-hover disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="isSubmitting || isConfigLoading || Boolean(configError)"
          >
            {{ isSubmitting ? 'Sending code...' : submitLabel }}
          </button>
        </form>

        <div class="my-5 flex items-center gap-3">
          <div class="h-px flex-1 bg-slate-800" />
          <span class="text-xs font-medium uppercase tracking-wide text-slate-500">or</span>
          <div class="h-px flex-1 bg-slate-800" />
        </div>

        <div class="grid grid-cols-2 gap-3">
          <button
            type="button"
            aria-label="Continue with Google"
            title="Continue with Google"
            class="rounded-lg border border-slate-700 px-4 py-2.5 font-semibold text-slate-200 transition hover:border-slate-500 hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="isSubmitting"
            @click="signInWithSocial('google')"
          >
            <svg aria-hidden="true" class="mx-auto h-6 w-6" viewBox="0 0 18 18" xmlns="http://www.w3.org/2000/svg">
              <path fill="#4285F4" d="M17.64 9.205c0-.638-.057-1.252-.164-1.841H9v3.481h4.844a4.14 4.14 0 0 1-1.797 2.716v2.258h2.909c1.702-1.567 2.684-3.878 2.684-6.614Z" />
              <path fill="#34A853" d="M9 18c2.43 0 4.467-.806 5.956-2.181l-2.909-2.258c-.806.54-1.835.859-3.047.859-2.344 0-4.328-1.585-5.037-3.714H.956v2.332A9 9 0 0 0 9 18Z" />
              <path fill="#FBBC05" d="M3.963 10.706A5.41 5.41 0 0 1 3.682 9c0-.592.102-1.168.281-1.706V4.962H.956A9 9 0 0 0 0 9c0 1.452.347 2.827.956 4.038l3.007-2.332Z" />
              <path fill="#EA4335" d="M9 3.58c1.322 0 2.508.454 3.441 1.346l2.581-2.581C13.463.892 11.425 0 9 0A9 9 0 0 0 .956 4.962l3.007 2.332C4.672 5.165 6.656 3.58 9 3.58Z" />
            </svg>
          </button>
          <button
            type="button"
            aria-label="Continue with Facebook"
            title="Continue with Facebook"
            class="rounded-lg border border-slate-700 px-4 py-2.5 font-semibold text-slate-200 transition hover:border-slate-500 hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="isSubmitting"
            @click="signInWithSocial('facebook')"
          >
            <svg aria-hidden="true" class="mx-auto h-6 w-6" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
              <circle cx="12" cy="12" r="12" fill="#1877F2" />
              <path fill="#fff" d="M13.52 20v-7.3h2.45l.37-2.85h-2.82V8.03c0-.83.23-1.39 1.41-1.39h1.51V4.1a20.2 20.2 0 0 0-2.2-.11c-2.18 0-3.67 1.33-3.67 3.77v2.1H8.1v2.84h2.47V20h2.95Z" />
            </svg>
          </button>
        </div>

        <p class="mt-5 text-center text-sm text-slate-400">
          <template v-if="props.intent === 'register'">
            Already have an account?
            <RouterLink to="/login" class="font-medium text-emerald-400 hover:text-emerald-300">Login</RouterLink>
          </template>
          <template v-else>
            New to TsadaBet?
            <RouterLink to="/register" class="font-medium text-emerald-400 hover:text-emerald-300">Register</RouterLink>
          </template>
        </p>
      </template>

      <template v-else>
        <h1 class="text-2xl font-bold text-white">Enter verification code</h1>
        <p class="mt-2 text-sm text-slate-400">We sent a 6-digit code to {{ maskedIdentifier }}.</p>

        <form class="mt-6 space-y-5" @submit.prevent="verifyOtp">
          <div>
            <label for="auth-otp" class="mb-1.5 block text-sm font-medium text-slate-200">Verification code</label>
            <input
              id="auth-otp"
              v-model="otpCode"
              type="text"
              inputmode="numeric"
              autocomplete="one-time-code"
              pattern="[0-9]{6}"
              maxlength="6"
              placeholder="123456"
              class="w-full rounded-lg border border-slate-700 bg-slate-950 px-4 py-3 text-center text-2xl tracking-[0.45em] text-white outline-none placeholder:text-slate-700 focus:border-emerald-400"
              required
            >
          </div>

          <button
            type="submit"
            class="w-full rounded-lg bg-emerald-500 px-4 py-3 font-semibold text-slate-950 transition hover:bg-action-hover disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="isSubmitting || otpCode.length !== 6"
          >
            {{ isSubmitting ? 'Verifying...' : 'Verify and continue' }}
          </button>
        </form>

        <div class="mt-4 flex items-center justify-between text-sm">
          <button type="button" class="text-slate-400 transition hover:text-white" @click="changeIdentifier">
            Change {{ registrationFlow === 'phone' ? 'number' : 'email' }}
          </button>
          <button
            type="button"
            class="text-emerald-400 transition hover:text-emerald-300 disabled:text-slate-600"
            :disabled="!canResend"
            @click="resendOtp"
          >
            {{ resendAvailableInSeconds > 0 ? `Resend in ${resendAvailableInSeconds}s` : (isResending ? 'Sending...' : 'Resend code') }}
          </button>
        </div>
      </template>

      <p v-if="configError" class="mt-5 rounded-lg border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-sm text-rose-300">
        Authentication is temporarily unavailable.
      </p>
      <p v-if="errorMessage" class="mt-5 rounded-lg border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-sm text-rose-300">
        {{ errorMessage }}
        <RouterLink
          v-if="showRegisterSuggestion"
          to="/register"
          class="ml-1 font-semibold text-emerald-300 hover:text-emerald-200"
        >
          Register
        </RouterLink>
      </p>
      <p v-if="successMessage" class="mt-5 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-sm text-emerald-300">
        {{ successMessage }}
      </p>
    </section>
  </main>
</template>
