import { createRouter, type RouterHistory, type RouteRecordRaw } from 'vue-router'
import { usePlayerAuth } from './composables/usePlayerAuth'
import { clearFavoriteGame } from './utils/favoriteReturn'
import Home from './pages/index.vue'

export const publicPages = [
  { path: '/', component: Home, meta: { title: 'Casino' } },
  { path: '/categories', component: () => import('./pages/categories/index.vue'), meta: { title: 'Categories' } },
  { path: '/publishers', component: () => import('./pages/publishers/index.vue'), meta: { title: 'Publishers' } },
  { path: '/promotions', component: () => import('./pages/promotions.vue'), meta: { title: 'Promotions' } },
]
const routes: RouteRecordRaw[] = [
  ...publicPages,
  { path: '/categories/:slug', component: () => import('./pages/categories/[slug].vue') },
  { path: '/publishers/:slug', component: () => import('./pages/publishers/[slug].vue') },
  {
    path: '/games/:slug', name: 'game', component: () => import('./pages/games/[slug].vue'),
    children: [
      { path: 'play', name: 'game-play', component: () => import('./pages/games/play.vue') },
    ],
  },
  { path: '/login', component: () => import('./pages/login.vue'), meta: { title: 'Login' } },
  { path: '/register', component: () => import('./pages/register.vue'), meta: { title: 'Register' } },
  { path: '/reset-password', redirect: '/login' },
  { path: '/auth/oauth/callback', component: () => import('./pages/auth/oauth/callback.vue') },
  {
    path: '/account', component: () => import('./pages/account.vue'),
    meta: { account: true, title: 'Account' },
    children: [
      { path: '', component: () => import('./pages/account/index.vue') },
      { path: 'favorites', component: () => import('./pages/account/favorites.vue'), meta: { title: 'Favorites' } },
      { path: 'payments', component: () => import('./pages/account/payments.vue') },
      { path: 'transactions', redirect: '/account/payments' },
      { path: 'bonuses', component: () => import('./pages/account/bonuses.vue') },
      { path: 'bets', component: () => import('./pages/account/bets.vue') },
    ],
  },
  { path: '/:pathMatch(.*)*', component: () => import('./pages/NotFound.vue'), meta: { title: 'Page not found' } },
]

export function playerRouter(history: RouterHistory) {
  const router = createRouter({
    history, routes,
    scrollBehavior: (_to, _from, saved) => saved ?? { top: 0 },
  })
  router.afterEach((to, _from, failure) => {
    if (!failure && typeof window !== 'undefined' && !['/login', '/register', '/auth/oauth/callback'].includes(to.path)) {
      clearFavoriteGame()
    }
  })
  router.beforeEach(async (to, from) => {
    // A fresh document has no pending launch. Never start a session from a link or reload.
    if (to.name === 'game-play' && (from.name !== 'game' || from.params.slug !== to.params.slug)) {
      return { name: 'game', params: { slug: to.params.slug }, replace: true }
    }
    if (to.name === 'game' && from.matched.length) to.meta.gameSource = from.path
    if (!to.meta.account) return
    const { isAuthenticated, refreshPlayer } = usePlayerAuth()
    if (from.matched.length && isAuthenticated.value) await refreshPlayer()
    if (!isAuthenticated.value) {
      return { path: '/login', query: { redirect: to.fullPath }, replace: true }
    }
  })
  return router
}
