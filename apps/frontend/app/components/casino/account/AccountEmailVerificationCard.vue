<script setup lang="ts">
const props = withDefaults(defineProps<{
  email?: string | null
  isEmailVerified: boolean
  canRequestEmailOtp: boolean
  isRequestingEmailOtp: boolean
  resendAvailableInSeconds: number
  emailVerificationFormOpen: boolean
  emailOtpCode: string
  isVerifyingEmailOtp: boolean
  emailVerificationMessage: string
  emailVerificationError: string
}>(), {
  email: null,
})

const emit = defineEmits<{
  requestEmailVerification: []
  verifyEmail: []
  'update:emailOtpCode': [value: string]
}>()

const onEmailOtpInput = (event: Event) => {
  const target = event.target as HTMLInputElement
  emit('update:emailOtpCode', target.value)
}
</script>

<template>
  <article class="rounded-xl border border-slate-800 bg-slate-950/60 p-4">
    <div class="flex items-start justify-between gap-3">
      <div>
        <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-400">Email</h2>
        <p class="mt-2 text-base text-white">{{ props.email ?? '-' }}</p>
      </div>
      <span
        class="shrink-0 rounded-full border px-2.5 py-1 text-xs font-semibold"
        :class="props.isEmailVerified
          ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-300'
          : 'border-amber-500/40 bg-amber-500/10 text-amber-200'"
      >
        {{ props.isEmailVerified ? 'Verified' : 'Unverified' }}
      </span>
    </div>

    <div v-if="!props.isEmailVerified" class="mt-4 space-y-3">
      <button
        type="button"
        :disabled="!props.canRequestEmailOtp"
        class="rounded-lg border border-emerald-500/50 bg-emerald-500/10 px-4 py-2 text-sm font-semibold text-emerald-200 transition hover:border-emerald-400 hover:bg-emerald-500/20 disabled:cursor-not-allowed disabled:opacity-60"
        @click="emit('requestEmailVerification')"
      >
        <span v-if="props.isRequestingEmailOtp">Sending...</span>
        <span v-else-if="props.resendAvailableInSeconds > 0">Resend code in {{ props.resendAvailableInSeconds }}s</span>
        <span v-else>Verify email</span>
      </button>

      <form v-if="props.emailVerificationFormOpen" class="space-y-3" @submit.prevent="emit('verifyEmail')">
        <div>
          <label for="account-email-otp" class="mb-1 block text-sm text-slate-300">Verification code</label>
          <input
            id="account-email-otp"
            :value="props.emailOtpCode"
            type="text"
            inputmode="numeric"
            pattern="[0-9]{6}"
            maxlength="6"
            required
            class="w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-slate-100 outline-none transition focus:border-emerald-400"
            @input="onEmailOtpInput"
          >
        </div>

        <button
          type="submit"
          :disabled="props.isVerifyingEmailOtp"
          class="rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 transition hover:bg-action-hover disabled:cursor-not-allowed disabled:opacity-60"
        >
          {{ props.isVerifyingEmailOtp ? 'Verifying...' : 'Submit code' }}
        </button>
      </form>

      <p v-if="props.emailVerificationMessage" class="text-sm text-emerald-400">
        {{ props.emailVerificationMessage }}
      </p>

      <p v-if="props.emailVerificationError" class="text-sm text-rose-400">
        {{ props.emailVerificationError }}
      </p>
    </div>
  </article>
</template>
