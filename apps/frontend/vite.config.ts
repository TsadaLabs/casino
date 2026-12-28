import { fileURLToPath } from 'node:url'
import { defineConfig } from 'vite'
import { playerTheme } from './theme'
import vue from '@vitejs/plugin-vue'
import tailwind from 'tailwindcss'
import autoprefixer from 'autoprefixer'

export default defineConfig(({ isSsrBuild }) => ({
  plugins: [
    vue(),
    {
      name: 'player-development-config',
      apply: 'serve',
      transformIndexHtml() {
        const env = process.env
        return [{
          tag: 'meta',
          attrs: {
            name: 'player',
            'data-api': env.NUXT_PUBLIC_API_BASE_URL ?? '',
            'data-host': env.NUXT_PUBLIC_REVERB_HOST ?? '',
            'data-port': env.NUXT_PUBLIC_REVERB_PORT ?? '',
            'data-scheme': env.NUXT_PUBLIC_REVERB_SCHEME ?? '',
            'data-key': env.NUXT_PUBLIC_REVERB_APP_KEY ?? '',
            'data-demo': env.NUXT_PUBLIC_DEMO_MODE_ENABLED ?? 'false',
          },
        }]
      },
    },
  ],
  resolve: { alias: { '~': fileURLToPath(new URL('./app', import.meta.url)) } },
  css: { postcss: { plugins: [tailwind({ theme: { extend: playerTheme }, content: ['./app/**/*.{ts,vue}'] }), autoprefixer()] } },
  server: { allowedHosts: ['app.tsadacasino.local'], strictPort: true },
  build: { copyPublicDir: !isSsrBuild, manifest: !isSsrBuild },
}))
