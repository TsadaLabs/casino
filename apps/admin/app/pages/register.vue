<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'

const email = ref('')
const password = ref('')
const otpCode = ref('')
const registrationPending = ref(false)
const otpPending = ref(false)
const resendPending = ref(false)
const errorMessage = ref('')
const otpErrorMessage = ref('')
const step = ref<'register' | 'otp'>('register')
const resendCountdown = ref(0)
let resendTimer: ReturnType<typeof setInterval> | null = null

const { register, verifyOtp, resendOtp } = useAdminAuth()

const startResendCountdown = (seconds: number) => {
  if (resendTimer) {
    clearInterval(resendTimer)
    resendTimer = null
  }

  resendCountdown.value = Math.max(0, seconds)

  if (resendCountdown.value === 0) {
    return
  }

  resendTimer = setInterval(() => {
    resendCountdown.value = Math.max(0, resendCountdown.value - 1)

    if (resendCountdown.value === 0 && resendTimer) {
      clearInterval(resendTimer)
      resendTimer = null
    }
  }, 1000)
}

const parseCooldownFromError = (error: any): number => {
  return Number(error?.data?.meta?.resend_available_in_seconds ?? 0)
}

onBeforeUnmount(() => {
  if (resendTimer) {
    clearInterval(resendTimer)
    resendTimer = null
  }
})

const submit = async () => {
  registrationPending.value = true
  errorMessage.value = ''

  try {
    const response = await register({
      email: email.value,
      password: password.value,
      device_name: 'admin-web',
    })

    step.value = 'otp'
    otpCode.value = ''
    otpErrorMessage.value = ''
    startResendCountdown(response.data.resend_available_in_seconds)
  } catch (error: any) {
    errorMessage.value =
      error?.data?.errors?.email?.[0] ??
      error?.data?.errors?.password?.[0] ??
      error?.data?.message ??
      'Registration failed.'
  } finally {
    registrationPending.value = false
  }
}

const submitOtp = async () => {
  otpPending.value = true
  otpErrorMessage.value = ''

  try {
    await verifyOtp({
      email: email.value,
      code: otpCode.value,
      device_name: 'admin-web',
    })

    await navigateTo('/')
  } catch (error: any) {
    otpErrorMessage.value =
      error?.data?.errors?.code?.[0] ??
      error?.data?.message ??
      'Verification failed.'
  } finally {
    otpPending.value = false
  }
}

const resendCode = async () => {
  resendPending.value = true
  otpErrorMessage.value = ''

  try {
    const response = await resendOtp({
      email: email.value,
    })

    startResendCountdown(response.data.resend_available_in_seconds)
  } catch (error: any) {
    const cooldown = parseCooldownFromError(error)

    if (cooldown > 0) {
      startResendCountdown(cooldown)
    }

    otpErrorMessage.value =
      error?.data?.errors?.email?.[0] ??
      error?.data?.message ??
      'Failed to resend verification code.'
  } finally {
    resendPending.value = false
  }
}

const isSubmitDisabled = computed(() => {
  return registrationPending.value
})

const isOtpSubmitDisabled = computed(() => {
  return otpPending.value || otpCode.value.trim().length !== 6
})

const isResendDisabled = computed(() => {
  return resendPending.value || resendCountdown.value > 0
})
</script>

<template>
  <main class="flex min-h-screen items-center justify-center bg-slate-100 px-4 py-10">
    <section class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8">
      <div class="text-center">
        <p class="text-sm font-medium uppercase tracking-wide text-slate-500">TSADA</p>
        <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900">
          {{ step === 'register' ? 'Admin Registration' : 'Verify Email' }}
        </h1>
        <p class="mt-1 text-sm text-slate-600">
          {{ step === 'register' ? 'Create an admin account for demo mode' : 'Enter the 6-digit code sent to your email' }}
        </p>
      </div>

      <form v-if="step === 'register'" class="mt-8 space-y-5" @submit.prevent="submit">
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
            minlength="8"
            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-slate-900 outline-none transition focus:border-slate-500"
            placeholder="••••••••"
          >
        </div>

        <p v-if="errorMessage" class="rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">
          {{ errorMessage }}
        </p>

        <button
          type="submit"
          :disabled="isSubmitDisabled"
          class="w-full rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-60"
        >
          {{ registrationPending ? 'Creating account...' : 'Continue' }}
        </button>
      </form>

      <form v-else class="mt-8 space-y-5" @submit.prevent="submitOtp">
        <p class="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">
          We sent a verification code to {{ email }}.
        </p>

        <div>
          <label for="otp" class="mb-2 block text-sm font-medium text-slate-700">Verification code</label>
          <input
            id="otp"
            v-model="otpCode"
            type="text"
            inputmode="numeric"
            pattern="[0-9]*"
            maxlength="6"
            required
            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-center text-lg tracking-[0.35em] text-slate-900 outline-none transition focus:border-slate-500"
            placeholder="000000"
          >
        </div>

        <p v-if="otpErrorMessage" class="rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">
          {{ otpErrorMessage }}
        </p>

        <button
          type="submit"
          :disabled="isOtpSubmitDisabled"
          class="w-full rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-60"
        >
          {{ otpPending ? 'Verifying...' : 'Verify and sign in' }}
        </button>

        <button
          type="button"
          :disabled="isResendDisabled"
          class="w-full rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60"
          @click="resendCode"
        >
          {{ resendPending ? 'Sending...' : resendCountdown > 0 ? `Resend in ${resendCountdown}s` : 'Resend code' }}
        </button>

        <button
          type="button"
          class="w-full text-sm font-medium text-slate-600 underline-offset-2 hover:underline"
          @click="step = 'register'"
        >
          Change email
        </button>
      </form>

      <p class="mt-6 text-center text-sm text-slate-600">
        Already have an account?
        <NuxtLink to="/login" class="font-semibold text-slate-900 underline-offset-2 hover:underline">
          Back to login
        </NuxtLink>
      </p>
    </section>
  </main>
</template>
