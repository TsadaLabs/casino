# Contributing to TsadaLabs Casino

Use GitHub Issues for ordinary bugs and proposals. For bugs, include the version or commit, environment, smallest reproducible case, expected and actual results, and sanitized logs. For a feature, describe the need, current workaround and value to other operators. Vulnerabilities and suspected financial or personal-data exposures belong in the [private security process](SECURITY.md).

Discuss major architectural changes with maintainers before implementation. Describe alternatives, affected APIs, database connections, queue jobs and upgrade costs. Identify sponsorship where relevant. Maintainers record the technical decision under [governance](GOVERNANCE.md).

## From branch to pull request

1. Create a focused topic branch from `main`. Release maintainers push `v*` tags to publish container images.
2. Make one independently reviewable change. Write a short imperative commit subject. Recent history uses both plain subjects and scoped prefixes such as `feat:`. Put the reason for a non-obvious choice in the commit or pull request.
3. Follow the surrounding Laravel and Nuxt patterns. Use the API EditorConfig and Pint conventions for PHP, Vue single-file components and existing composables for UI behavior. Keep business rules in the API and reuse existing services. Keep credentials, production data and unrelated generated files out of the patch.
4. Run the relevant checks below. Update setup, API or operator documentation in English for behavior and configuration changes. Add a changelog entry for a user-visible change and preserve third-party attribution.
5. Open a pull request against the default branch. Link the issue, explain architecture and upgrade impact, identify security and financial risks, and report the checks run and their results. Provide sanitized UI evidence when helpful. Maintainers review the diff and may request changes or decline it. Submission does not guarantee acceptance.

## Tests, migrations and compatibility

Run application commands in Docker. Use `./scripts/test-safe.sh --filter=TestName` during development and `./scripts/test-safe.sh` for the API suite. Build each affected Nuxt app and check its changed flow locally. Report any check that could not run. Include regression tests for changed financial, authorization, validation and retry behavior. Use synthetic data. [Commands and domain conventions](AGENTS.md)

Add a timestamped migration for schema changes. Use the correct connection for main and Slotegrator tables and `apps/api/database/settings` for Spatie settings migrations. Account for existing records, uniqueness and old workers running during rollout. Document backfills, deployment order, data loss risks and recovery steps. Where rollback cannot restore data, say so. Preserve existing API fields, status codes, provider callback contracts and queued payloads unless an explicitly reviewed transition changes them.

Use integer minor units and currency precision. Route financial writes through existing ledger and settlement services. Preserve locking, transaction boundaries, replay protection, audit records and reconciliation links. Review authentication, admin permissions, webhook validation, country restrictions and responsible gambling controls for affected paths.

## Publishing updater-compatible releases

Stable tags use `vMAJOR.MINOR.PATCH`. Before tagging, move the notes to a dated `## MAJOR.MINOR.PATCH - YYYY-MM-DD` changelog section. Review the minimum supported source version in the release workflow and raise it for upgrades that require an intermediate version. Changes to the Compose files require an operator-managed setup upgrade.

The official workflow requires the protected Actions secret `RELEASE_SIGNING_KEY` containing a PEM RSA private key. Restrict signing to trusted maintainers and protected release tags. Distribute the corresponding public key independently to operators and verify its fingerprint before enabling installs. Never commit the private key. Provision a replacement public key on the host before switching signing keys.

The workflow runs the operator, API and admin tests, publishes four version-labelled images, signs the manifest containing the immutable image digests, Compose checksums and release notes, and publishes the GitHub release after both assets are uploaded. An unsigned release is informational only. Rehearse upgrades and failure recovery on disposable copies of both databases before release.

## AI assistance and contribution rights

AI-assisted contributions are welcome. Understand every change, inspect generated code and dependencies, test the implementation, and take responsibility for its correctness and security. Remove unrelated changes. Submit only work you have the right to contribute and identify material from other sources with its licence and notices.

Submit original work for distribution under the project's [AGPL-3.0-only licence](LICENSE). The proposed [individual and corporate CLA](CLA.md) is under review. A pull request does not establish a separate commercial grant or acceptance of the draft. If a CLA is adopted, maintainers will publish the terms and explicit acceptance procedure. See the [code of conduct](CODE_OF_CONDUCT.md).
