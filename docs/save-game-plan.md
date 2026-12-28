# Save Game in Tsada Casino

Implementation of [game page task 2](game-page-todo.md). The feature is a private bookmark for a title. It stores no game progress, stake, wallet, currency or session. Saving requires no launch, deposit or wager.

## What a player can do

1. On the [game details page](../apps/frontend/app/pages/games/%5Bslug%5D.vue), tap **♡ Save Game** beside the game information. Use a 44 px heart button with an accessible name, a visible focus ring and `aria-pressed`. Keep the title readable and the launch controls separate.
2. Show **♥ Saved** after confirmation, with a link to **Account → Favorites**. A second tap removes the game. Offer **Undo** after removal. Disable repeat taps while the request is pending. On ambiguous network failure, fetch the actual state before offering a retry.
3. For guests, offer sign-in and a way to dismiss the prompt. Return to the game after passwordless or OAuth login and let the player confirm the save. Other sign-ins continue to the lobby. Keep only an internal game slug for up to 15 minutes in the tab, resolve it via the router and clear it on success, cancellation or expiry. Never accept an arbitrary return URL.
4. Provide a minimal private list at `/account/favorites` with newest saves first, removal and an empty state linking to the catalog. Selecting a game opens its details. The player chooses Demo or Play separately.

## Where to reuse it

| Surface | Behavior | Phase |
| --- | --- | --- |
| Game details and account | Save, find and remove across devices | Task 2 |
| Lobby and mobile menu | Show a Favorites row only when it has visible titles. Link See all and the menu to the same list. | Implemented |
| Search, categories and publisher pages | Add a saved filter and a heart on [GameCard](../apps/frontend/app/components/game/GameCard.vue). Make it a sibling of the card link so a save never navigates. | Later |
| Recently played and demo exit | Let the player pin a title from history or the restored details page. Keep automatic history separate from deliberate saves. | Later |
| Discovery | Offer an optional “More from this studio” row based on current saves. Exclude saved titles and remove the reason when the last matching save disappears. | Later |
| Operator reports | Aggregate unique savers, removals and unavailable titles to spot catalog gaps. Keep individual lists private. | Later |

## Implementation

- [x] **Storage.** Add a numbered main PostgreSQL migration and register it in [the migration registry](../apps/api-go/internal/schema/migrate.go). Create `player_game_favorites(user_id, game_id, created_at)` with a composite primary key, foreign keys to users and games, and an index on `(user_id, created_at DESC, game_id DESC)`. Use the local game ID so renaming a title keeps it saved. Cascade hard deletes and test catalog clearing. Pausing a title preserves its bookmark. Never relink by name.
- [x] **Private API.** Register GETs in [private reads](../apps/api-go/internal/readapi/identity.go) and mutations in [commands](../apps/api-go/internal/commands/runtime.go). Require authenticated player role, derive the user from the actor, preserve country and account restrictions, rate limit writes and use private, no-store responses. Update the route inventory and contracts. Keep public catalog payloads and caches independent of the player.
- [x] **Visibility.** Apply current catalog visibility before pagination and membership lookup. Reject new saves for hidden titles. Omit unavailable titles from discovery. Let the owner remove a stale bookmark by ID without revealing hidden metadata. A save never grants access. Keep all provider, country, device, currency and mode checks at launch.
- [x] **Events.** Record each actual transition in the same transaction as the row change. Verify automation isolation before release.
- [x] **Player UI.** Use a shared `useGameFavorites` composable scoped to the verified player. Clear on logout, account switch or 401. Ignore late responses from previous sessions. Revalidate on focus and after a change. Keep launch usable during a favorites outage. Reuse [account routing](../apps/frontend/app/router.ts).

| Endpoint under `/api/player` | Contract |
| --- | --- |
| `GET /favorites?cursor=…&per_page=…` | Visible game summaries and save times. Stable cursor on save time and game ID. |
| `GET /favorites/status?game_ids=12,34` | Return the saved subset of up to 50 visible IDs. Batch cards and use the same read for a single game. |
| `PUT /favorites/{game_id}` | Insert on conflict do nothing. Return `saved: true`. Repeating preserves the original save time. |
| `DELETE /favorites/{game_id}` | Delete only the actor's row. Return `saved: false` even when already absent. |
| `POST /favorites/events` | Optional UI signal. Accept a UUID `request_id`, an allowed `event_type` and a positive `game_id` for opens. Success returns 204. |

The write endpoints accept an optional `surface` query parameter. Saves and removals share a limit of 60 requests per minute per account. UI signals have an independent 60 per minute limit.

## Lobby carousel

**Settings → Lobby** controls the personal row. The [additive migration](../apps/api-go/internal/schema/main_012.sql) enables it by default in position 2 below search, after the standard category menu. Position is one-based (1–100), with larger positions appended after the last block. The default limit is 10 games (1–20). Disable the row here to roll it back without affecting bookmarks or the account page. Reload the lobby to refresh public configuration.

The [row](../apps/frontend/app/components/casino/FavoritesRow.vue) fetches the newest available saves from the private endpoint with `per_page`. Only the settings belong in the public home response. Guests, active search results, failed reads and empty lists take no carousel space. Swipe or use the desktop arrows to browse. Open details to choose a mode, or use **See all** or the signed-in mobile menu to manage saves in the account.

## Event contract

| Event | When to emit | Use |
| --- | --- | --- |
| `game.favorite.added` | Server insert returned a new row | Adoption, source and save cohorts |
| `game.favorite.removed` | Server delete returned an owned row after an explicit action | Removal, undo analysis and preference invalidation |
| `favorites.viewed` | Optional UI analytics, once per visible list or row per view | Measure actual exposure, excluding prefetch |
| `favorites.game.opened` | Optional UI analytics, after navigating from a saved item to its details | Measure rediscovery without requiring a launch |
| `favorites.see_all.clicked` | Optional UI analytics, on See all in the lobby row | Measure intent to open the full list |
| `game.launch.success` | Existing server event when the provider session is created | Optional downstream measure. Use `session_type` to separate modes. Desktop demos start on page entry, so a demo session alone does not indicate deliberate play. |

Use the existing event envelope with server UUID, UTC timestamp, authenticated user ID and source `player_favorites`. Store the game ID, schema version and an allowlisted surface such as `game_details`, `favorites`, `lobby`, `search` or `unknown` in the details. Derive publisher ID from the catalog if needed. Treat the surface as an analytics hint. Do not send personal details, balances, launch URLs or access tokens. A failed request, duplicate write, catalog pause or cascade produces no player action event. Undo is a new transition. Use current rows for membership and distinct users for adoption.

**Automation boundary.** The [worker](../apps/api-go/internal/commands/delivery.go) accepts rules with no event type and can issue bonuses. All five favorites events are stored in `events` without `rules` or `broadcast` deliveries. Rule history queries exclude these types, including for counts and inactivity checks. The [admin event list](../apps/api-go/internal/readapi/admin_rules.go) discovers recorded types. The rule editor filters out analytics-only events and the API rejects these trigger types. If automation is added later, require explicit event selection, allow only approved non-financial actions, and recheck current membership before applying a delayed action. Never infer the current number of favorites by counting additions.

**Optional analytics.** The [public visit endpoint](../apps/api-go/internal/commands/visit.go) remains anonymous. The authenticated UI endpoint records account list views, lobby exposure (at least half of the track visible in a foreground tab, once per mount), See all clicks and saved-game opens from `account`, `lobby` or `search`. Lobby events include `visible_games_count` for the entire available row after the cap, including cards reached by scrolling. Lobby opens also include the one-based `position`. It verifies ownership and visibility on opens. Events have source `favorites_ui` and are deduplicated by player and request UUID. The scheduler removes these three UI signal types after 35 days in bounded batches. Save and removal events use the normal event history.

The UI sends these signals only when tracking is enabled. The API also requires tracking configuration. Both respect Do Not Track and Global Privacy Control. No list is sent to advertising services. The [existing launch result](../apps/api-go/internal/commands/demo.go) for an authenticated success includes server-derived `is_favorite` and accepts an optional `entry_point` hint of `game_details`, `favorites` (account), `lobby_favorites` or `search`. Attribution never changes launch authorization.

## Future retention experiment

**Hypothesis.** A returning player who has saved a title can find it faster, including on another device. Start with the private list and a lobby shortcut. Keep any future availability alert separate and explicitly requested per title. Cancel it on removal, recheck eligibility and preferences at delivery, send at most once per availability change and suppress it during breaks or self-exclusion. No automated win-back after losses or inactivity, wagering incentives or automatic launches.

- **Adoption** = unique players who saved at least once divided by unique eligible signed-in players who saw the control in the same period. Instrument control exposure before reporting this rate.
- **Seven-day reuse** = first-time savers who opened a title they still had saved from Favorites on days 1–7 after their first save, divided by all first-time savers with seven complete follow-up days. Use UTC calendar days and count each player once.
- **Incremental effect of task 3** = randomly assign eligible savers by account before the next visit to list only or list plus lobby row. Compare seven-day reuse and time to find a saved title. Track D7 and D30 authenticated returns separately across all assigned accounts, including non-returners. Use a verified visit signal in both groups, never a wager or login alone. Wait for complete windows. Comparing savers to non-savers alone cannot establish causality.
- **Guardrails** = accidental removals and undo, API errors, hidden-title leaks, navigation time and preference violations. Do not optimize spend, losses or session length.

## Verification and rollout

- Run `./scripts/test-safe.sh` for isolated migration, route, concurrency, rollback, cross-account, visibility, pagination, event and rule history checks. The [HTTP contracts](../apps/api-go/acceptance/favorites_test.go) use a disposable database.
- In the frontend Compose service run `npm test`, `npm run typecheck` and `npm run build`. Verify guest return, refresh, account changes, failed requests, narrow screens, keyboard access and independent launch controls with synthetic fixtures.
- Install the additive [main migration](../apps/api-go/internal/schema/main_011.sql) and private API before serving the new UI. No backfill is required. Monitor error rates and duplicate events. To disable the feature, revert the UI and disable the new writes while retaining rows and event exclusions. Older binaries check exact migration history. Use the operator's matching pre-upgrade snapshot for a full rollback, accounting for any writes since the snapshot.
