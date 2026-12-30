# Connect Tsada Casino to a Tsada RGS sandbox

Tsada Casino is an open-source casino platform. Tsada RGS is an open-source remote game server for slots and instant games. The optional iGSP Tsada adapter connects one sandbox operator to the catalog, launch API, round journal and Casino wallet. Use synthetic accounts and test funds only. Leave the configuration unset to keep the integration off.

[Follow the round](https://tsadalabs.com/igsp?utm_source=github&utm_medium=referral&utm_campaign=igsp&utm_content=casino_setup) · [iGSP integration guide](https://tsadalabs.github.io/igsp/integration-guide.html) · [Wallet API](https://tsadalabs.github.io/igsp/platforms.html) · [Tsada RGS docs](https://tsadalabs.com/docs/rgs)

The iGSP 2.0 draft describes the installed `igsp-tsada-v1` profile. Keep the HTTP prefix `/igsp/v1` on both sides.

## Server setup

1. Back up both services, then install the updated applications and apply the normal migrations. Casino migration `main_010.sql` stores provider mappings, sessions, player aliases, replay protection and wallet receipts in the main database. Apply `main_013.sql` before starting the new API. Stop older API instances first because the player alias key changes. Keep the existing slots database for Slotegrator.
2. Follow the [RGS sandbox setup](https://github.com/TsadaLabs/rgs/blob/main/docs/tsada-casino-integration.ru.md). Select the approved games and register the exact casino lobby URL and iframe parent origin. Provide private HTTPS connectivity in both directions. Use trusted certificates and preserve the signed authority including any nonstandard port, the path, query and body. Synchronize clocks. The signature lifetime is 30 seconds.
3. Route only `POST /igsp/v1/wallet` from the RGS peer to the Casino API over private ingress. Preserve Host, Content-Type, Content-Digest, X-Operator-ID, Signature and Signature-Input. Disable request and response body logging and avoid logging launch paths. Keep this callback off public browser ingress. For player requests configure trusted proxies that replace incoming country headers with the resolved `CF-IPCountry`. Missing or restricted countries block launch.
4. Set `CASINO_IGSP_FILE` for the API process to a read-only JSON file outside the source tree. With the updated host operator use `CASINO_IGSP_FILE=/run/casino/igsp.json` in the private operator settings and provision `bridge/igsp.json` with read access limited to the API service identity. Do not put keys in Compose, the dashboard or the browser. Restart the API. Malformed configuration stops startup.

| JSON field | Value |
| --- | --- |
| `operator`, `key_id` | Same identifiers as RGS, e.g. `test-casino` and `sandbox-v1` |
| `launch_key`, `wallet_key` | Two distinct random keys, each at least 64 bytes encoded as standard Base64. Provision the same pair on both services through the deployment secret store |
| `endpoint` | Private HTTPS origin for signed RGS requests, e.g. `https://rgs.internal.example:8082` |
| `api_origin` | Exact public HTTPS origin that serves one-time RGS launch URLs and covers |
| `player_origin` | Exact public HTTPS origin of the RGS player. Allow this and the launch origin in the casino frame policy |
| `lobby_url` | Complete registered HTTPS return URL, including any trailing slash |
| `test_wallet` | Boolean, defaults to false. Enable only on an isolated test installation without payment or withdrawal connections |
| `test_rates` | Optional synthetic quotes in game units per wallet unit. For example, `{"USDT/NGN":"1500","USDT/USD":"1","USDT/EUR":"0.9"}`. Values are positive decimal strings. These examples are fictitious. |

Origins have no path or trailing slash. The profile uses tags `sandbox.<operator>.launch` and `sandbox.<operator>.wallet`. The two servers use one active pair. Drain rounds before changing operator identities or keys.

## Publish and verify

- In **Providers → Tsada RGS catalog** choose **Test connection**. It verifies both signed catalog endpoints without changing the Casino catalog. Test callback delivery separately with a synthetic player.
- Choose **Sync catalog**. A complete snapshot imports studios, games, thumbnails, categories and compatible enabled currencies. Game currencies require two decimal places. The funds wallet keeps its own precision. New titles are drafts. Withdrawn or incompatible titles are paused. Sync preserves local pauses and edited titles. Run sync again after assignment or currency changes.
- Select drafts and choose **Publish**. Launch a game from its normal lobby card in an allowed country. Demo uses the RGS balance. With the explicit test wallet option, signed-in players can use an existing synthetic funds wallet. The existing session API calls that mode `real`. This setting never creates or funds a wallet. Returning from the embedded player updates the displayed balance.
- Verify the bet and transaction history after a win, refund and loss. A retry of a transaction with the same payload returns its original receipt. Changing the payload produces a conflict. The wallet supports one debit and at most one win or full refund per round. A loss is closed only after the signed RGS round history confirms the sole applied debit. An unavailable or ambiguous result stays open for rechecking.

The dashboard uses authenticated `GET /api/admin/providers/tsada-rgs` and POST actions `/test`, `/sync`, `/publish` and `/pause` below this path. Publication actions accept a JSON object with `game_ids`, an array of local game IDs. Sessions keep the existing public and player routes. The browser receives a one-time URL and the trusted player origin. Casino does not persist the one-time URL.

## Choose separate wallet and game currencies

1. Assign NGN to the relevant RGS games. In **Settings → Currencies**, add Nigerian Naira (`NGN`, symbol ₦, precision 2) with **Enabled** checked. Leave **Automatic wallets** off and sync the catalog again. Players can use a USDT wallet for an NGN game. If NGN already existed before migration 014, check its [wallet settings](go-runtime.md#currency-and-wallet-creation) first.
2. Configure a test quote for each supported pair or supply current quotes in `exchange_rates`. A configured pair takes precedence and remains fixed until the API reloads its configuration. Otherwise Casino uses the newest direct or reverse quote up to one hour old. It never infers parity. Missing or invalid quotes block the launch with HTTP 422.
3. Select the funds wallet in the site header. The game page lists only currencies from that game’s catalog entry. Changing the header wallet applies to the next launch. An active session keeps its original wallet. For `POST /api/player/sessions`, send the game's `currency_id` and optionally `wallet_currency_id` for a Tsada RGS test wallet session. Omitting the latter selects a matching wallet. The server checks ownership, availability and game policy. The response includes both codes and a display quote (`game_per_wallet`) for converted sessions. Demo uses only the game currency.

The game sees two-decimal game amounts. Casino pins the exact ratio for the session and records both amounts in receipts. New debits expire after two hours. A new launch fetches a new quote. Separate funding wallets get separate resume identities for the same game currency.

The displayed game balance rounds down, capped at the protocol maximum. Stakes below one wallet minor unit are rejected. Other stakes round to the nearest wallet minor unit, with ties rounded up. Fractional wins accumulate per wallet to 18 decimal places until whole minor units can be posted. Refunds reverse the exact original debit. Accepted rounds settle using their original session even after expiry. Check the resulting stake sizes against wallet precision before enabling a pair.

## Recovery

Pause titles before maintenance. Keep both services, private routes, database backups and signing keys available while outstanding bets settle. Pausing blocks new launches and debits while allowing retries and credits for accepted bets. Review unclosed bets and compare their round IDs with the RGS journal. Never edit balances directly. After all obligations are resolved remove the file setting and restart the API. Retain the additive tables and audit history. Catalog clearing is blocked while RGS session history exists.

Run `./scripts/test-safe.sh` for the disposable database suite and `./scripts/test-safe.sh --contracts` for HTTP contracts with a synthetic HTTPS peer. See the [RGS profile](https://github.com/TsadaLabs/rgs/blob/main/api/igsp.yaml) for wire formats.
