# Go API transition plan

The [original plan and decisions](https://github.com/TsadaLabs/casino/blob/archive/laravel-reference/docs/go-transition-plan.md) remain in the reference branch. The current [Go installation guide](go-runtime.md) and [checkpoint log](go-migration-log.md) supersede earlier PHP comparison and rollout commands.

Use `./scripts/test-safe.sh` to check the [route contracts](../apps/api-go/acceptance/routes.txt), unit tests, isolated database scenarios and recovery. No load comparison or historical import is planned.
