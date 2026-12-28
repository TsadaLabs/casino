# Player application

Vue 3, Vue Router, Vite and Tailwind CSS power the player. The release image serves static files on port 3000 with nginx. Node 22 runs during development and the build.

## Local checks

From the repository root, after the [local setup](../../README.md), run these commands.

```sh
docker compose -f docker-compose.yml -f docker-compose.override.yml exec frontend npm run typecheck
docker compose -f docker-compose.yml -f docker-compose.override.yml exec frontend npm test
docker compose -f docker-compose.yml -f docker-compose.override.yml exec frontend npm run build
./scripts/test-go-release.sh
```

The last command boots the release images with disposable data. It checks static HTML, caching, restricted countries, search, deep links, the wallet dialog and sign-out in Chromium.

## How a release works

1. Vite bundles the client, then compiles a build-only [renderer](app/prerender.ts). The renderer runs Vue with a memory router. It generates the home, categories, publishers and promotions pages without connecting to an operator database or API. The demo home, canonical URL, robots file and sitemap are limited to the official demo host.
2. [Generation](scripts/generate.mjs) precompresses JS and CSS with gzip and checks the initial import graph against budgets of 70,000 JS bytes and 20,000 CSS bytes after Brotli compression. The budgets exclude lazy chunks, artwork, API payloads and third-party scripts.
3. At container startup [player.sh](../../docker/frontend/player.sh) inserts the public API and WebSocket settings into the generated HTML. The existing Compose variable names remain compatible with the signed release template. The internal tracking token only determines whether visit tracking is enabled. The script discards the token before starting nginx. Never put private values in public settings.
4. [nginx](../../docker/frontend/default.conf) serves the generated documents and routes known account, auth and catalog detail URLs to a client entry. Missing assets return 404. Keep these routes in sync with [Vue Router](app/router.ts).
5. The static shell stays inactive until the Go API returns a country decision. A failed check offers a retry. Catalog items, banners and branding come from the live API, so changing them does not require a new frontend release. Search, wallet providers and authenticated presence load on demand. The authenticated API and anonymous game launch perform their own access checks.

When tracking is configured, the player records anonymous visits after the country check. The API accepts only the configured player origin, limits requests per IP and records allowlisted attribution fields and the referring origin. The browser uses host-only visitor and session cookies. OAuth callbacks skip tracking. The separate internal bootstrap endpoint still requires its internal token.

## Player themes

Open **Settings → Appearance** in the dashboard to edit the dark and light palettes independently. Each palette has nine colors for backgrounds, panels, raised surfaces, borders, primary and secondary text, actions, button text and links. Use the picker or enter a six-digit hex value. The preview and contrast warnings update before saving. Reset affects only the selected palette. Save both palettes with **Save themes**.

The default is **Auto**, which follows the device color scheme and reacts to changes while the page is open. If switching is enabled, signed-in players can choose **Auto**, **Light** or **Dark** under **Account → Info → Theme**. The browser stores each player's choice separately on that device. Signing out restores the operator default. Disabling switching hides the control and ignores stored choices until switching is enabled again.

The player receives the appearance with the uncached access check before mounting. Visible tabs refresh the palette on the next access check, normally within a minute. [Theme mappings](theme.ts) retain Tailwind opacity modifiers and the original dark styles when the dark palette is unchanged. The settings apply to the player interface and notices. Embedded games, uploaded artwork and the dashboard keep their own colors.

## Game navigation

On desktop, opening or reloading `/games/:slug` starts Real Play for signed-in players when wallet play is available. Guests and players opening demo-only games start in Demo when supported. Starting a session does not place a wager. Use the toolbar to switch modes. Changing the demo currency starts another demo. Currency is locked during wallet play. Redirect-only providers require a separate click to leave the page. Fullscreen expands only the game. Press Escape to return to the toolbar.

Tsada RGS Real Play waits for the selected header wallet before starting on desktop. Switching wallets keeps the current session open with its original wallet. To change the wallet or game currency, choose End session, make the selection and choose Real Play in the toolbar.

Touch devices, narrow screens and short landscape windows use the launch card. Play and Demo push `/games/:slug/play` with an in-memory request. A provider that requires top-level navigation replaces the play route with its launch URL. Back and Close return to details with the chosen currency. Forward, reload and direct visits to the play route never create a session. The card remembers the fullscreen preference on the device when storage is available. Fullscreen fills the browser viewport without casino controls. Use browser Back to return to game details.

The layout is chosen on entry so resizing or rotating the device keeps the iframe running. The player keeps provider URLs out of Vue Router history and web storage. If a provider adds history entries inside the iframe, the browser can traverse those first. The casino does not intercept swipe gestures.

## Cloudflare

The [example Cache Rules](../../infra/cloudflare/player-cache-rules.json) target separate player, API and WebSocket hostnames. Replace the example names with the installation's public hostnames. Use proxied DNS and preserve the original host. Merge these rules into the existing zone's `http_request_cache_settings` phase after reviewing rule order. Keep the other zone rules intact. See [Cloudflare Cache Rules](https://developers.cloudflare.com/cache/how-to/cache-rules/create-api/).

Respect the origin cache headers. Hashed assets have a one-year lifetime, public artwork has one hour and documents require revalidation. The example bypasses edge caching for HTML, API and WebSocket traffic. Keep the cache key scoped to the hostname. The ingress must overwrite client IP and country headers as described in the [runtime guide](../../docs/go-runtime.md).

After a release, check two GET requests to the same hashed JS file for a cache hit. Verify that the country decision is private and uncached and that a missing chunk returns 404. Keep old hashed files available during a rolling update so open sessions can finish loading lazy routes.
