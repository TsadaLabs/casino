<script setup lang="ts">
import AppFooter from '~/components/casino/AppFooter.vue'
import AppHeader from '~/components/casino/AppHeader.vue'
import CountryBlockedModal from '~/components/casino/CountryBlockedModal.vue'
import MobileBottomBar from '~/components/casino/MobileBottomBar.vue'

type CountryAccessResponse = {
  data?: {
    is_allowed?: boolean
    country_code?: string | null
    error_code?: string | null
    error_description?: string | null
    incident_id?: string | null
    branding?: {
      name?: string | null
      square_logo_url?: string | null
    }
  }
}

const config = useRuntimeConfig()
const { isBlocked, block } = useCountryBlocking()

if (import.meta.server) {
  const requestHeaders = useRequestHeaders(['cf-ipcountry'])
  const countryHeader = requestHeaders['cf-ipcountry']

  try {
    const response = await $fetch<CountryAccessResponse>('/api/public/country-access', {
      baseURL: config.apiInternalBaseUrl,
      headers: typeof countryHeader === 'string' && countryHeader.length > 0
        ? { 'CF-IPCountry': countryHeader }
        : undefined,
    })

    if (response?.data?.is_allowed === false) {
      block({
        incidentId: response.data.incident_id ?? null,
        message: response.data.error_description ?? null,
        countryCode: response.data.country_code ?? null,
        brandName: response.data.branding?.name ?? null,
        squareLogoUrl: response.data.branding?.square_logo_url ?? null,
      })
    }
  } catch (error) {
    console.warn('SSR country-access check failed', error)
  }
}

const casinoState = isBlocked.value ? null : await useCasinoState()
const casinoName = computed(() => casinoState?.casinoName.value ?? 'TSADACASINO')
const horizontalLogoUrl = computed(() => casinoState?.horizontalLogoUrl.value ?? null)
</script>

<template>
  <div class="min-h-screen bg-slate-950 text-slate-100">
    <CountryBlockedModal v-if="isBlocked" />

    <template v-else>
      <div class="pb-20 md:pb-0">
        <AppHeader :name="casinoName" :horizontal-logo-url="horizontalLogoUrl" />
        <slot />
        <AppFooter />
      </div>
      <MobileBottomBar />
    </template>
  </div>
</template>
