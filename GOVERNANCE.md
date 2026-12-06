# Governance

TsadaLabs Casino is founder-led and maintainer-driven. The founder serves as the initial steward. The core engineering team, consisting of the founder and any appointed maintainers, owns the technical direction, reviews changes and manages releases. Community contributors and operators can participate without membership.

## Decisions and roadmap

Open an issue describing the operator or player need, affected components and alternatives. For architectural changes, obtain maintainer feedback before implementation. A maintainer summarizes the decision, trade-offs and any follow-up in the issue or pull request so later contributors can understand the outcome.

Priorities reflect financial integrity, security, responsible gambling, value across operators, compatibility, available engineering time and the cost of maintaining a change. Sponsors can influence priorities by explaining use cases and funding engineering. Maintainers retain final technical authority. They may decline or revise a funded proposal. Prefer an upstream improvement shared by operators or a modular provider-specific extension where the requirements diverge. [Commercial participation](COMMERCIAL.md)

Issues are the working record of proposals. A maintainer can identify work as accepted, deferred or declined with a reason. A proposal, sponsorship discussion or roadmap entry carries no delivery date unless explicitly agreed separately.

## Reviews, releases and deprecation

Maintainers review correctness, permissions, tests, migrations, operational impact and rights to contributed material. They can request changes or decline a pull request. Contributors should be able to trace a decision to a recorded technical reason. [Contribution guide](CONTRIBUTING.md)

A release maintainer selects a reviewed revision, checks migrations, runs the guarded tests and affected application builds, reviews notices and records changes in the [changelog](CHANGELOG.md). Review the [image publication workflow](.github/workflows/publish-release.yml) before creating a version tag. Each operator decides when to deploy a release. For a public release, publish the corresponding source and upgrade notes alongside any distributed artifacts.

Prefer an additive transition for API, database and integration changes. Record the replacement and migration path when announcing a deprecation. Explain removals in release notes. The pre-1.0 series has no guaranteed deprecation window. Urgent security fixes may shorten a transition, with details published once safe.

## Disagreements and future maintainers

Ask the reviewer to record the unresolved trade-off. Another maintainer can review it when available. If discussion does not resolve a technical dispute, the founder records the final decision and what new evidence could reopen it. Conduct and vulnerability reports follow their respective private processes. [Conduct](CODE_OF_CONDUCT.md) · [Security](SECURITY.md)

The founder may appoint additional maintainers after a record of careful reviews, sound security judgment and sustained maintenance. Record the appointment, area of responsibility and access granted. Review permissions on a role change and revoke them on departure. Future membership programs do not confer maintainership or ownership.
