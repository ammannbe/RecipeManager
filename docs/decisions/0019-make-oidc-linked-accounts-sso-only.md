# 0019 – Make accounts linked to the OIDC sign-in SSO-only

- Status: accepted
- Date: 2026-11-07
- Source: commit `2dff6eaa` (body), migration `2026_11_13_090000_remove_local_login_from_linked_accounts`, AGENTS.md "Linked accounts are SSO-only", README "Installation". Reconstructed on 2026-12-31 from git history and project docs.

## Context

With the optional OIDC login (`6d446daf`), a linked account kept its local password and could still sign in with it. Reason for making them SSO-only: Not recorded.

## Decision

A linked account (`oidc_sub` set) signs in through the provider only. Linking removes the password, rotates the remember token, deletes reset tokens and ends other sessions; linking from the profile needs the current password first. Local login and password reset refuse linked accounts with "This account is connected to :provider". Unlinking needs a fresh OIDC sign-in (15 min) and a new password. All rules live in `App\Auth\OidcAccount`; `UserObserver` refuses a password on a linked account. At least one admin stays unlinked as emergency password access; `users:unlink-oidc` is the way back.

## Alternatives considered

- Generic "wrong credentials" message for linked accounts – not chosen: the message only reveals "linked or not" for existing addresses, which registration and the reset page reveal anyway; unknown addresses keep Filament's message and the login stays rate limited.

## Consequences

Already linked users had to sign in once more after the migration. Passkeys/MFA would have to be cleared in `link()` if they are ever added.
