const key = 'tsada.favoriteReturn'

export function rememberFavoriteGame(slug: string) {
  try {
    sessionStorage.setItem(key, JSON.stringify({ slug, expires: Date.now() + 15 * 60_000 }))
  } catch {
    // Sign-in still works if the browser blocks tab storage.
  }
}

export function clearFavoriteGame() {
  try { sessionStorage.removeItem(key) } catch { /* Storage is unavailable. */ }
}

export function afterLogin() {
  try {
    const item = JSON.parse(sessionStorage.getItem(key) ?? 'null')
    if (item?.expires > Date.now() && typeof item.slug === 'string' && item.slug &&
        !/[/?#\\]/.test(item.slug) && item.slug !== '.' && item.slug !== '..') {
      return { name: 'game', params: { slug: item.slug } }
    }
  } catch {
    // Fall back to the lobby for expired or unreadable tab state.
  } finally {
    clearFavoriteGame()
  }
  return '/'
}
