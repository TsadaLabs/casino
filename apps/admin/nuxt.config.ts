import tailwindcss from '@tailwindcss/vite'

// https://nuxt.com/docs/api/configuration/nuxt-config
export default defineNuxtConfig({
  compatibilityDate: '2025-07-15',
  devtools: { enabled: true },
  css: ['~/assets/css/main.css'],
  vite: {
    plugins: [tailwindcss()],
    server: {
      allowedHosts: ['admin.tsadacasino.local'],
      watch: {
        usePolling: true,
        interval: 300,
      },
    },
  },
  runtimeConfig: {
    apiInternalBaseUrl: process.env.NUXT_API_INTERNAL_BASE_URL || 'http://api',
    public: {
      apiBaseUrl: process.env.NUXT_PUBLIC_API_BASE_URL || 'http://localhost:8080',
      reverbHost: process.env.NUXT_PUBLIC_REVERB_HOST || 'reverb.tsadacasino.local',
      reverbPort: Number(process.env.NUXT_PUBLIC_REVERB_PORT || 80),
      reverbScheme: process.env.NUXT_PUBLIC_REVERB_SCHEME || 'http',
      reverbAppKey: process.env.NUXT_PUBLIC_REVERB_APP_KEY || 'tsada-local-key',
      demoModeEnabled: false,
      bookingUrl: process.env.NUXT_PUBLIC_BOOKING_URL || 'mailto:hello@tsadalabs.com?subject=Book%20a%20call',
    },
  },
})
