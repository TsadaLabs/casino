<script setup lang="ts">
import { ofetch } from 'ofetch'
import { config } from '~/config'
import { useCountryBlocking } from '~/composables/useCountryBlocking'
import { ref, computed, onBeforeUnmount, nextTick } from 'vue'

type SupportedCountry = {
  id: number
  code: string
  name: string
}

type SupportedCountriesResponse = {
  data?: SupportedCountry[]
}

const { details } = useCountryBlocking()
const countriesDialog = ref<HTMLElement | null>(null)
const countriesTrigger = ref<HTMLButtonElement | null>(null)
const isCountriesOpen = ref(false)
const isCountriesLoading = ref(false)
const hasLoadedCountries = ref(false)
const countriesError = ref('')
const countrySearch = ref('')
const supportedCountries = ref<SupportedCountry[]>([])
const isIncidentCopied = ref(false)
let copyResetTimer: ReturnType<typeof setTimeout> | null = null

const detectedCountryName = computed(() => {
  const countryCode = details.value.countryCode

  if (!countryCode) {
    return null
  }

  try {
    const countryName = new Intl.DisplayNames(['en'], { type: 'region' }).of(countryCode)

    return countryName || countryCode
  } catch {
    return countryCode
  }
})

const detectedCountry = computed(() => {
  if (!details.value.countryCode) {
    return null
  }

  return detectedCountryName.value === details.value.countryCode
    ? details.value.countryCode
    : `${detectedCountryName.value} (${details.value.countryCode})`
})

const heading = computed(() => {
  return detectedCountryName.value
    ? `Service unavailable in ${detectedCountryName.value}`
    : `Service unavailable in your region`
})

const description = computed(() => {
  return detectedCountryName.value
    ? `We're sorry, but we can't offer our services in ${detectedCountryName.value} at this time.`
    : details.value.message
})

const filteredCountries = computed(() => {
  const search = countrySearch.value.trim().toLowerCase()

  if (!search) {
    return supportedCountries.value
  }

  return supportedCountries.value.filter((country) => {
    return country.name.toLowerCase().includes(search)
      || country.code.toLowerCase().includes(search)
  })
})

const loadSupportedCountries = async (force = false) => {
  if ((hasLoadedCountries.value && !force) || isCountriesLoading.value) {
    return
  }

  isCountriesLoading.value = true
  countriesError.value = ''

  try {
    const response = await ofetch<SupportedCountriesResponse>('/api/public/countries/supported', {
      baseURL: config.apiBaseUrl,
    })

    supportedCountries.value = Array.isArray(response?.data) ? response.data : []
    hasLoadedCountries.value = true
  } catch {
    countriesError.value = 'We could not load the supported countries. Please try again.'
  } finally {
    isCountriesLoading.value = false
  }
}

const openCountries = async () => {
  isCountriesOpen.value = true
  countrySearch.value = ''
  await nextTick()
  countriesDialog.value?.focus()
  await loadSupportedCountries()
}

const closeCountries = async () => {
  isCountriesOpen.value = false
  await nextTick()
  countriesTrigger.value?.focus()
}

const refreshLocation = () => {
  window.location.reload()
}

const copyIncidentId = async () => {
  if (!details.value.incidentId) {
    return
  }

  try {
    await navigator.clipboard.writeText(details.value.incidentId)
    isIncidentCopied.value = true

    if (copyResetTimer) {
      clearTimeout(copyResetTimer)
    }

    copyResetTimer = setTimeout(() => {
      isIncidentCopied.value = false
    }, 2000)
  } catch {
    isIncidentCopied.value = false
  }
}

onBeforeUnmount(() => {
  if (copyResetTimer) {
    clearTimeout(copyResetTimer)
  }
})

const trapCountriesFocus = (event: KeyboardEvent) => {
  const dialog = countriesDialog.value

  if (!dialog) {
    return
  }

  const focusable = Array.from(dialog.querySelectorAll<HTMLElement>(
    'button:not([disabled]), input:not([disabled]), [href], [tabindex]:not([tabindex="-1"])',
  ))
  const first = focusable[0]
  const last = focusable[focusable.length - 1]

  if (!first || !last) {
    return
  }

  if (event.shiftKey && document.activeElement === first) {
    event.preventDefault()
    last.focus()
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault()
    first.focus()
  }
}
</script>

<template>
  <div class="fixed inset-0 z-[100] grid min-h-screen place-items-center overflow-y-auto country-screen p-4 sm:p-6">
    <section role="dialog" aria-modal="true" aria-labelledby="country-block-title" :aria-hidden="isCountriesOpen ? 'true' : undefined" class="w-full max-w-2xl rounded-3xl border border-slate-700/70 bg-slate-900/90 p-5 text-left shadow-2xl shadow-slate-950/60 backdrop-blur sm:p-8">
      <header class="flex items-center gap-4 sm:gap-5">
        <div class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-slate-700 bg-slate-950 shadow-lg shadow-slate-950/50 sm:h-20 sm:w-20">
          <img
            v-if="details.squareLogoUrl"
            :src="details.squareLogoUrl"
            :alt="`${details.brandName} logo`"
            class="h-full w-full object-contain p-1.5"
          >
          <span v-else class="text-2xl font-bold text-emerald-400">
            {{ details.brandName.slice(0, 1).toUpperCase() }}
          </span>
        </div>

        <div class="min-w-0">
          <p class="text-xs font-semibold uppercase tracking-[0.2em] text-emerald-300">
            Access restricted
          </p>
          <h1 id="country-block-title" class="mt-1.5 text-2xl font-bold leading-tight text-white sm:text-3xl">
            {{ heading }}
          </h1>
          <p class="mt-2 text-sm leading-6 text-slate-300 sm:text-base">
            {{ description }}
          </p>
        </div>
      </header>

      <div v-if="detectedCountry" class="mt-5 flex items-center gap-3 rounded-2xl border border-slate-700 bg-slate-950/70 px-4 py-3">
        <div class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-emerald-500/10 text-emerald-300">
          <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" class="h-5 w-5" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s6-5.1 6-11a6 6 0 1 0-12 0c0 5.9 6 11 6 11Z" />
            <circle cx="12" cy="10" r="2.25" />
          </svg>
        </div>
        <div>
          <p class="text-xs font-medium uppercase tracking-wider text-slate-500">
            Detected location
          </p>
          <p class="mt-0.5 font-semibold text-white">
            {{ detectedCountry }}
          </p>
        </div>
      </div>

      <div class="mt-4 flex flex-col gap-3 rounded-2xl border border-amber-400/20 bg-amber-400/5 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <p class="text-sm font-semibold text-amber-200">Using a VPN or proxy?</p>
          <p class="mt-0.5 text-sm leading-5 text-slate-300">
            Turn it off so we can verify your actual location.
          </p>
        </div>
        <button
          type="button"
          class="inline-flex min-h-10 shrink-0 items-center justify-center rounded-xl border border-amber-300/30 bg-amber-300/10 px-4 py-2 text-sm font-semibold text-amber-100 transition hover:border-amber-200/50 hover:bg-amber-300/15 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-200"
          @click="refreshLocation"
        >
          Refresh location
        </button>
      </div>

      <div class="mt-4 flex flex-col gap-3 rounded-2xl border border-emerald-400/20 bg-emerald-500/5 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <p class="text-sm font-semibold text-white">Available in supported regions</p>
          <p class="mt-0.5 text-sm leading-5 text-slate-400">Check whether the service is available in another country.</p>
        </div>
        <button
          ref="countriesTrigger"
          type="button"
          class="inline-flex min-h-10 shrink-0 items-center justify-center rounded-xl border border-emerald-400/40 bg-emerald-500/10 px-4 py-2 text-sm font-semibold text-emerald-200 transition hover:border-emerald-300 hover:bg-emerald-500/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300"
          @click="openCountries"
        >
          View supported countries
        </button>
      </div>

      <footer class="mt-5 border-t border-slate-800 pt-4">
        <p class="text-sm leading-5 text-slate-400">
          Think this is a mistake? Contact support and share the reference ID.
        </p>

        <div v-if="details.incidentId" class="mt-3 flex items-center gap-3 rounded-xl bg-slate-950/60 px-3 py-2.5">
          <div class="min-w-0 flex-1">
            <p class="text-[0.6875rem] font-medium uppercase tracking-wider text-slate-500">Reference ID</p>
            <p class="mt-0.5 truncate font-mono text-xs text-slate-400" :title="details.incidentId">
              {{ details.incidentId }}
            </p>
          </div>
          <button
            type="button"
            class="inline-flex min-h-9 shrink-0 items-center justify-center rounded-lg border border-slate-700 px-3 py-1.5 text-xs font-semibold text-slate-300 transition hover:border-slate-500 hover:bg-slate-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300"
            @click="copyIncidentId"
          >
            {{ isIncidentCopied ? 'Copied' : 'Copy' }}
          </button>
        </div>
        <p aria-live="polite" class="sr-only">
          {{ isIncidentCopied ? 'Reference ID copied to clipboard.' : '' }}
        </p>
      </footer>
    </section>

    <div
      v-if="isCountriesOpen"
      class="fixed inset-0 z-[110] grid place-items-center overflow-y-auto bg-slate-950/85 p-4 backdrop-blur-sm"
      @click.self="closeCountries"
    >
      <section
        ref="countriesDialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="supported-countries-title"
        tabindex="-1"
        class="flex max-h-[min(44rem,calc(100vh-2rem))] w-full max-w-2xl flex-col rounded-3xl border border-slate-700 bg-slate-900 shadow-2xl outline-none"
        @keydown.esc="closeCountries"
        @keydown.tab="trapCountriesFocus"
      >
        <header class="flex items-start justify-between gap-4 border-b border-slate-800 px-5 py-5 text-left sm:px-6">
          <div>
            <h2 id="supported-countries-title" class="text-xl font-bold text-white">
              Supported countries
            </h2>
            <p class="mt-1 text-sm leading-5 text-slate-400">
              Availability may change based on local regulations.
            </p>
          </div>
          <button
            type="button"
            aria-label="Close supported countries"
            class="grid h-10 w-10 shrink-0 place-items-center rounded-xl border border-slate-700 text-slate-300 transition hover:border-slate-500 hover:bg-slate-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300"
            @click="closeCountries"
          >
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" class="h-5 w-5" stroke="currentColor" stroke-width="1.8">
              <path stroke-linecap="round" d="m6 6 12 12M18 6 6 18" />
            </svg>
          </button>
        </header>

        <div class="min-h-0 flex-1 px-5 py-5 sm:px-6">
          <label for="supported-country-search" class="sr-only">Search supported countries</label>
          <div class="relative">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-500" stroke="currentColor" stroke-width="1.8">
              <circle cx="11" cy="11" r="6" />
              <path stroke-linecap="round" d="m16 16 4 4" />
            </svg>
            <input
              id="supported-country-search"
              v-model="countrySearch"
              type="search"
              placeholder="Search by country or code"
              class="w-full rounded-xl border border-slate-700 bg-slate-950 py-3 pl-10 pr-4 text-sm text-white outline-none placeholder:text-slate-600 focus:border-emerald-400 focus:ring-1 focus:ring-emerald-400"
            >
          </div>

          <div class="mt-4 flex items-center justify-between text-xs text-slate-500">
            <span>{{ filteredCountries.length }} countries</span>
            <span v-if="countrySearch">Filtered results</span>
          </div>

          <div class="mt-3 max-h-[min(25rem,calc(100vh-16rem))] overflow-y-auto pr-1">
            <div v-if="isCountriesLoading" class="grid min-h-40 place-items-center text-sm text-slate-400">
              Loading supported countries…
            </div>

            <div v-else-if="countriesError" class="grid min-h-40 place-items-center text-center">
              <div>
                <p class="text-sm text-rose-300">{{ countriesError }}</p>
                <button type="button" class="mt-3 text-sm font-semibold text-emerald-300 hover:text-emerald-200" @click="loadSupportedCountries(true)">
                  Try again
                </button>
              </div>
            </div>

            <div v-else-if="filteredCountries.length" class="grid gap-2 sm:grid-cols-2">
              <div
                v-for="country in filteredCountries"
                :key="country.id"
                class="flex items-center justify-between gap-3 rounded-xl border border-slate-800 bg-slate-950/60 px-3 py-2.5 text-left"
              >
                <span class="truncate text-sm font-medium text-slate-200">{{ country.name }}</span>
                <span class="rounded-md bg-slate-800 px-2 py-1 text-xs font-semibold text-slate-400">{{ country.code }}</span>
              </div>
            </div>

            <div v-else class="grid min-h-40 place-items-center text-sm text-slate-500">
              No matching countries found.
            </div>
          </div>
        </div>
      </section>
    </div>
  </div>
</template>

<style scoped>
.country-screen {
  background: radial-gradient(circle at top, rgb(var(--casino-accent, 16 185 129) / .12), transparent 38%),
    linear-gradient(rgb(var(--casino-background, 2 6 23)), rgb(var(--casino-surface, 15 23 42)));
}
</style>
