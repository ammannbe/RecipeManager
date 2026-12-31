# 0023 – Show the login form to companion app guests instead of sending them to the provider

- Status: accepted
- Date: 2026-11-14
- Source: commit `d9829f22`, AGENTS.md "Companion App API (Shoppinglist)" (Trusted clients). Supersedes the guest redirect of [0011](0011-let-trusted-companion-apps-skip-the-approval-screen.md). Reconstructed on 2026-12-31 from git history and project docs.

## Context

[0011](0011-let-trusted-companion-apps-skip-the-approval-screen.md) sent guests of trusted clients straight to the OIDC provider. An unlinked account would then be linked by e-mail just by connecting the companion app, and accounts without an OIDC sign-in could not connect at all.

## Decision

Guests of trusted clients always get the login form, never the provider directly, and the password form is shown even with `AUTH_LOCAL_ENABLED=false` or the OIDC login enabled (`Login::connectsCompanionApp()`, detected from the intended `/oauth/authorize` URL). Linked accounts still sign in through the provider only.

## Consequences

Connecting needs one more click for users who are already signed in at the provider. Skipping the approval screen for trusted clients stays as in [0011](0011-let-trusted-companion-apps-skip-the-approval-screen.md).
