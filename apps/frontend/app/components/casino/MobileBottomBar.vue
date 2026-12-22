<script setup lang="ts">
import { useRoute } from 'vue-router'

const route = useRoute()

const navItems = [
  {
    label: 'Home',
    to: '/',
    isActive: (path: string) => path === '/',
  },
  {
    label: 'Promotions',
    to: '/promotions',
    isActive: (path: string) => path.startsWith('/promotions'),
  },
]
</script>

<template>
  <nav
    class="fixed inset-x-0 bottom-0 z-40 border-t border-slate-800 bg-slate-950/95 px-3 pb-[calc(env(safe-area-inset-bottom)+0.5rem)] pt-2 backdrop-blur md:hidden"
    aria-label="Mobile bottom navigation"
  >
    <ul class="mx-auto grid max-w-md grid-cols-2 gap-2">
      <li v-for="item in navItems" :key="item.to">
        <RouterLink
          :to="item.to"
          class="flex flex-col items-center justify-center gap-1 rounded-lg px-3 py-2 text-xs font-medium transition"
          :class="item.isActive(route.path)
            ? 'bg-emerald-500/15 text-emerald-300'
            : 'text-slate-300 hover:bg-slate-800 hover:text-slate-100'"
        >
          <svg
            v-if="item.to === '/'"
            viewBox="0 0 24 24"
            class="h-5 w-5"
            fill="none"
            stroke="currentColor"
            stroke-width="1.8"
          >
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5 12 3l9 7.5" />
            <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 9.75V21h13.5V9.75" />
          </svg>

          <svg
            v-else
            viewBox="0 0 24 24"
            class="h-5 w-5"
            fill="none"
            stroke="currentColor"
            stroke-width="1.8"
          >
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 12h18" />
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v18" />
            <path stroke-linecap="round" stroke-linejoin="round" d="M6.5 6.5h.01M17.5 6.5h.01M6.5 17.5h.01M17.5 17.5h.01" />
          </svg>

          <span>{{ item.label }}</span>
        </RouterLink>
      </li>
    </ul>
  </nav>
</template>
