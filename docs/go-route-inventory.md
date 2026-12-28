# API route inventory

The [executable inventory](../apps/api-go/acceptance/routes.txt) lists the HTTP method, path and access group for all 241 routes. Run `./scripts/test-safe.sh --contracts` to match both directions and test authorization, reads and representative write workflows. Parameter names are normalized. PUT and PATCH remain separate.

The [historical middleware comparison](https://github.com/TsadaLabs/casino/blob/archive/laravel-reference/docs/go-route-inventory.md) is archived.

## Login sessions

Both `/api/admin` and `/api/player` expose the following authenticated operations. The caller must match the route's role. The API scopes all operations to the authenticated user. `POST /api/player/sessions` remains the game launch endpoint.

| Method and suffix | Result |
| --- | --- |
| `GET /auth/sessions` | Returns `data` with active session IDs as strings, device names, creation, last-use and expiry timestamps and the `current` flag. No bearer credentials or hashes are returned. |
| `DELETE /auth/sessions/{session}` | A numeric ID revokes another session for the same account. The literal `others` revokes all except the caller. Success returns 204. A missing or foreign ID returns 404. The current ID returns 422. |
| `POST /logout` | Revokes the caller's token and returns 204. A subsequent request with that token receives 401. |

## Game favorites

The [favorites API](save-game-plan.md#implementation) adds five player-only routes under `/api/player/favorites`. The list and membership checks are private and uncached. PUT and DELETE set the desired membership idempotently. The optional UI analytics endpoint accepts only list views and opens of a visible saved title.
