<script setup lang="ts">
import { ref } from 'vue'

export type SiteNotice = {
  mode: 'maintenance' | 'coming_soon'
  headline: string
  accent: string
  message: string
  footer: string
  branding: { name: string; horizontal_logo_url?: string; square_logo_url?: string }
}

const { page } = defineProps<{ page: SiteNotice }>()
const soon = page.mode === 'coming_soon'
const label = soon ? 'Coming soon' : 'Maintenance'
const brand = page.branding.name
const logo = ref(page.branding.horizontal_logo_url)
const image = ref(page.branding.square_logo_url)
document.title = brand + ' · ' + label

function retry() {
  window.location.reload()
}
</script>

<template>
  <div class="notice">
    <header>
      <img v-if="logo" :src="logo" :alt="brand" @error="logo = undefined">
      <strong v-else>{{ brand }}</strong>
      <span>{{ label }}</span>
    </header>
    <main :class="{ solo: !image }">
      <section>
        <h1>{{ page.headline || (soon ? 'Coming soon.' : 'We’ll be back soon.') }}<em v-if="page.accent">{{ page.accent }}</em></h1>
        <p v-if="page.message || !soon">{{ page.message || 'We’re making some updates. Please try again in a few minutes.' }}</p>
        <button v-if="!soon" type="button" @click="retry">Try again</button>
      </section>
      <figure v-if="image">
        <img :src="image" alt="" @error="image = undefined">
      </figure>
    </main>
    <footer>
      <span>{{ page.footer || brand }}</span>
      <a href="https://tsadalabs.com/">By TsadaLabs</a>
    </footer>
  </div>
</template>

<style scoped>
.notice {
  display: flex;
  flex-direction: column;
  min-height: 100svh;
  color: rgb(var(--casino-text, 255 241 213));
  background: rgb(var(--casino-background, 25 11 37));
  font: 500 16px/1.4 system-ui, sans-serif;
  overflow-wrap: anywhere;
}
header, main, footer { width: min(88%, 1160px); margin: auto; }
header, footer { display: flex; align-items: center; justify-content: space-between; gap: 1em; padding: 26px 0; }
header strong { font: italic 1000 clamp(21px, 3vw, 33px)/1 system-ui; letter-spacing: -.034em; }
header img { max-width: 48%; max-height: 50px; }
header span { flex: none; font-size: 12px; font-weight: 800; letter-spacing: .1em; text-transform: uppercase; border: 1px solid rgb(var(--casino-border, 126 101 145)); border-radius: 40px; padding: .75em 1.3em; }
main { flex: 1; display: grid; grid-template-columns: minmax(0, 1.17fr) minmax(0, 1fr); align-items: center; gap: 3vw; padding: 4vh 0; }
main.solo { display: flex; justify-content: center; text-align: center; }
h1 { font: 900 clamp(35px, 5.25vw, 70px)/1.02 system-ui; letter-spacing: -.035em; }
em { display: block; color: rgb(var(--casino-link, 193 255 30)); font-style: normal; }
p { font-size: clamp(18px, 1.65vw, 25px); max-width: 36ch; margin-top: 1.5em; letter-spacing: -.022em; white-space: pre-line; }
.solo p { margin-inline: auto; }
button { color: rgb(var(--casino-on_accent, 25 11 37)); background: rgb(var(--casino-accent, 193 255 30)); border-radius: 99px; margin-top: 1.7em; padding: .8em 1.6em; font-weight: 800; }
figure { position: relative; isolation: isolate; }
figure::before { content: ''; position: absolute; inset: 8% 1% 3%; z-index: -1; border-radius: 50%; background: rgb(var(--casino-raised, 153 43 232)); transform: rotate(-12deg); }
figure img { width: 100%; aspect-ratio: 1; object-fit: contain; transform: rotate(4deg); }
footer { color: rgb(var(--casino-muted, 210 191 220)); border-top: 1px solid rgb(var(--casino-border, 70 48 83)); font-size: 14px; }
a { white-space: nowrap; text-decoration: underline; text-underline-offset: 3px; }
@media (max-width: 740px) {
  main { grid-template-columns: 100%; text-align: center; gap: 28px; align-content: center; }
  figure { width: min(72%, 310px); margin: 0 auto; grid-row: 1; }
  h1 { font-size: clamp(30px, 10vw, 72px); }
  p { margin: 1.2em auto 0; font-size: 17px; }
  footer { font-size: 12px; flex-direction: column; text-align: center; }
  header span { font-size: 10px; }
}
</style>
