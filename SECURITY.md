# Reporting a vulnerability

In the repository's **Security** tab, use **Report a vulnerability** if the button is available. This opens a private report for the maintainers. If it is absent, use a private contact method a project maintainer lists on their verified GitHub profile. If no private route is listed, ask the maintainers in Issues only how to establish a private contact. Withhold the subject, affected endpoint, evidence and all technical details until a private channel is confirmed. [GitHub private reporting guide](https://docs.github.com/en/code-security/security-advisories/guidance-on-reporting-and-writing-information-about-vulnerabilities/privately-reporting-a-security-vulnerability)

Include the affected version or commit, component, security boundary, expected behavior, observed impact and a minimal sanitized example from an installation you control. State whether the issue depends on a configuration, concurrent request or replayed event. Never send production credentials, tokens, payment secrets, customer information, unredacted financial records or live callback payloads, even in private. Use synthetic records and redact logs and screenshots before attaching them.

## Areas of particular concern

- **Wallets and ledgers.** Balance manipulation, mismatched cash and bonus entries, incorrect currency precision or reconciliation differences between payments, transactions and ledger entries.
- **Payments and games.** Duplicate settlement, races, broken idempotency, unauthorized withdrawals, forged provider callbacks, incorrect rollbacks or bonus abuse.
- **Identity and administration.** Authentication bypass, privilege escalation, access to another player, missing admin authorization or exposure of personal data through APIs, media or logs.
- **Configuration and operations.** Leaked secrets, access to internal endpoints, weakened country or responsible gambling controls, or accidental disclosure in images and deployment artifacts.

Maintainers assess the impact privately, coordinate a fix and agree with the reporter on a safe disclosure point. A public advisory can then identify affected revisions, mitigations and the fixed version. Reports may identify any tag or current revision. There is no published support window, guaranteed response time or announced bounty program. Use [community support](SUPPORT.md) for non-sensitive questions.
