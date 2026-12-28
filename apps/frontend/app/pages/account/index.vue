<script setup lang="ts">
import { ofetch } from 'ofetch'
import { config } from '~/config'
import { usePlayerAuth } from '~/composables/usePlayerAuth'
import { ref, computed, onMounted, onUnmounted } from 'vue'
import AccountThemeCard from '~/components/casino/account/AccountThemeCard.vue'
import ActiveSessions from '~/components/casino/account/ActiveSessions.vue'
import AccountEmailVerificationCard from '~/components/casino/account/AccountEmailVerificationCard.vue'
import AccountRankProgressCard from '~/components/casino/account/AccountRankProgressCard.vue'

type RankSummary = {
  id: number
  code: string
  name: string
  threshold_xp: number
  avatar_path?: string | null
}

type PlayerRankProgress = {
  lifetime_xp: number
  rank_assigned_at: string | null
  current_rank: RankSummary | null
  next_rank: RankSummary | null
  xp_into_rank: number
  xp_to_next_rank: number | null
  rank_span_xp: number | null
}

type PlayerRankResponse = {
  data: PlayerRankProgress
}

const {
  player,
  authHeader,
  requestAccountEmailVerificationOtp,
  verifyAccountEmailOtp,
} = usePlayerAuth()

const isRequestingEmailOtp = ref(false)
const isVerifyingEmailOtp = ref(false)
const emailOtpCode = ref('')
const emailVerificationFormOpen = ref(false)
const emailVerificationError = ref('')
const emailVerificationMessage = ref('')
const resendAvailableInSeconds = ref(0)
const countdownTimer = ref<number | null>(null)
const rankProgress = ref<PlayerRankProgress | null>(null)

const isEmailVerified = computed(() => Boolean(player.value?.email_verified_at))
const canRequestEmailOtp = computed(() => !isEmailVerified.value && resendAvailableInSeconds.value <= 0 && !isRequestingEmailOtp.value)
const nextRank = computed(() => rankProgress.value?.next_rank ?? null)
const lifetimeXp = computed(() => rankProgress.value?.lifetime_xp ?? player.value?.rank?.lifetime_xp ?? 0)
const xpIntoRank = computed(() => rankProgress.value?.xp_into_rank ?? 0)
const xpToNextRank = computed(() => rankProgress.value?.xp_to_next_rank ?? null)
const rankSpanXp = computed(() => rankProgress.value?.rank_span_xp ?? null)
const rankProgressPercent = computed(() => {
  const span = rankSpanXp.value
  if (!span || span <= 0) {
    return 100
  }

  return Math.max(0, Math.min(100, Math.round((xpIntoRank.value / span) * 100)))
})
const progressLabel = computed(() => {
  if (!nextRank.value || xpToNextRank.value === null) {
    return 'Max rank reached'
  }

  return `${xpToNextRank.value.toLocaleString()} XP to ${nextRank.value.name}`
})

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

const fetchRankProgress = async () => {
  try {
    const headers = authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined

    const response = await ofetch<PlayerRankResponse>('/api/player/ranks/me', {
      baseURL: config.apiBaseUrl,
      headers,
    })

    rankProgress.value = response.data
  } catch {
    rankProgress.value = null
  }
}

const requestEmailVerification = async () => {
  if (!canRequestEmailOtp.value) {
    return
  }

  isRequestingEmailOtp.value = true
  emailVerificationError.value = ''
  emailVerificationMessage.value = ''

  try {
    const response = await requestAccountEmailVerificationOtp()

    emailVerificationFormOpen.value = true
    emailVerificationMessage.value = response.message
    startCountdown(response.data.resend_available_in_seconds)
  } catch (error: any) {
    const cooldown = Number(error?.data?.meta?.resend_available_in_seconds ?? 0)
    if (cooldown > 0) {
      startCountdown(cooldown)
    }

    emailVerificationError.value = error?.data?.errors?.email?.[0] ?? error?.data?.message ?? 'Failed to send verification code.'
  } finally {
    isRequestingEmailOtp.value = false
  }
}

const verifyEmail = async () => {
  isVerifyingEmailOtp.value = true
  emailVerificationError.value = ''
  emailVerificationMessage.value = ''

  try {
    await verifyAccountEmailOtp(emailOtpCode.value)

    emailOtpCode.value = ''
    emailVerificationFormOpen.value = false
    emailVerificationMessage.value = 'Email verified.'
    stopCountdown()
    resendAvailableInSeconds.value = 0
  } catch (error: any) {
    emailVerificationError.value = error?.data?.errors?.code?.[0] ?? error?.data?.message ?? 'Verification failed. Please try again.'
  } finally {
    isVerifyingEmailOtp.value = false
  }
}

onMounted(async () => {
  await fetchRankProgress()
})

onUnmounted(() => {
  stopCountdown()
})

</script>

<template>
  <div class="space-y-4">
    <AccountRankProgressCard
      :progress-label="progressLabel"
      :rank-progress-percent="rankProgressPercent"
      :lifetime-xp="lifetimeXp"
      :rank-name="player?.rank?.current_rank?.name ?? null"
      :next-rank-name="nextRank?.name ?? null"
    />

    <AccountEmailVerificationCard
      v-if="player?.email"
      :email="player?.email ?? null"
      :is-email-verified="isEmailVerified"
      :can-request-email-otp="canRequestEmailOtp"
      :is-requesting-email-otp="isRequestingEmailOtp"
      :resend-available-in-seconds="resendAvailableInSeconds"
      :email-verification-form-open="emailVerificationFormOpen"
      :email-otp-code="emailOtpCode"
      :is-verifying-email-otp="isVerifyingEmailOtp"
      :email-verification-message="emailVerificationMessage"
      :email-verification-error="emailVerificationError"
      @request-email-verification="requestEmailVerification"
      @verify-email="verifyEmail"
      @update:email-otp-code="emailOtpCode = $event"
    />
    <AccountThemeCard />
    <ActiveSessions />
  </div>
</template>
