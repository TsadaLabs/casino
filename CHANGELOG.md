# Changelog

Changes are grouped by impact following [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). Public releases follow [Semantic Versioning](https://semver.org/).

## Unreleased

### Added

- A repeatable `casino setup` command for a single Ubuntu operator server, with PostgreSQL, automatic HTTPS, persistent configuration and scheduled database backups.
- Stable update notifications, signed release manifests and owner-confirmed immediate or scheduled updates for managed installations. The initial upgrade requires a manual installation and a trusted release public key. See [Dashboard updates](README.md#dashboard-updates).

## 0.1.0 - 2026-12-06

First public release of TsadaLabs Casino.

### Added

- Durable Cpay webhook inbox and public payment-method metadata.
- GamingDBX catalog integration, publisher management and primary game image selection.
- Passwordless player authentication and configurable branding.
- Open-source licence, contribution and governance documents, third-party notices and GitHub issue and pull request templates.

### Changed

- Wallet selection precedes provider selection for withdrawals.
- Improved country availability and blocked-country presentation.
- Version tags publish API, player, admin and nginx images to GHCR. Each operator controls its own rollout.

### Fixed

- The operator dashboard receives withdrawal amounts in major currency units when listing or opening a request.

### Installation and upgrades

- For a new installation, follow the setup in the [README](README.md). The production Compose file accepts `IMAGE_REGISTRY=ghcr.io/tsadalabs` and `IMAGE_TAG=v0.1.0`.
- When upgrading a development installation, back up the platform and Slotegrator databases and preserve the existing `APP_KEY`. Rehearse the migrations on copies of both databases. The image migration backfills game artwork and changes its storage layout. Stop old workers before migrating and start the matching release workers afterward.

## 0.0.34 - 2026-03-15

### Changed

- Updated development and production Compose configuration.

Versions `v0.0.1` through `v0.0.34` belong to the earlier development history.
