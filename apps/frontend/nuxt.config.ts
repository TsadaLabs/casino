// https://nuxt.com/docs/api/configuration/nuxt-config
export default defineNuxtConfig({
  compatibilityDate: '2025-07-15',
  devtools: { enabled: true },
  modules: ['@nuxtjs/tailwindcss'],
  css: ['~/assets/css/main.css'],
  runtimeConfig: {
    apiInternalBaseUrl: process.env.API_INTERNAL_BASE_URL || 'http://api:8000',
    tracking: {
      bootstrapPath: process.env.TRACKING_BOOTSTRAP_PATH || '/api/internal/frontend-tracking/bootstrap',
      bootstrapTimeoutMs: Number(process.env.TRACKING_BOOTSTRAP_TIMEOUT_MS || 1200),
      internalToken: process.env.NUXT_TRACKING_INTERNAL_TOKEN || process.env.TRACKING_INTERNAL_TOKEN || '',
      cookieDomain: process.env.TRACKING_COOKIE_DOMAIN || '',
      visitorCookieTtlSeconds: Number(process.env.TRACKING_VISITOR_COOKIE_TTL_SECONDS || 31536000),
      sessionCookieTtlSeconds: Number(process.env.TRACKING_SESSION_COOKIE_TTL_SECONDS || 0),
    },
    public: {
      apiBaseUrl: process.env.NUXT_PUBLIC_API_BASE_URL || 'http://api.tsadacasino.local:8080',
      reverbHost: process.env.NUXT_PUBLIC_REVERB_HOST || 'reverb.tsadacasino.local',
      reverbPort: Number(process.env.NUXT_PUBLIC_REVERB_PORT || 80),
      reverbScheme: process.env.NUXT_PUBLIC_REVERB_SCHEME || 'http',
      reverbAppKey: process.env.NUXT_PUBLIC_REVERB_APP_KEY || 'tsada-local-key',
      demoModeEnabled: false,
    },
  },
  vite: {
    server: {
      allowedHosts: ['app.tsadacasino.local', 'localhost', '127.0.0.1']
    }
  }
})
