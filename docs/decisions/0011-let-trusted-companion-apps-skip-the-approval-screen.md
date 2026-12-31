# 0011 – Let trusted companion apps skip the OAuth approval screen

- Status: superseded by [0023](0023-show-the-login-form-to-companion-app-guests.md) (guest redirect only; skipping the approval stays accepted)
- Date: 2026-11-01
- Source: commit `5219bb6b` (AGENTS.md diff, `App\Models\OAuthClient`, `bootstrap/app.php`). Reconstructed on 2026-12-31 from git history and project docs.

## Context

Own companion apps (Shoppinglist) connect through Passport and showed the approval screen to every user on the first connect.

## Decision

`PASSPORT_TRUSTED_CLIENTS` (comma-separated client IDs): these clients skip the approval screen for verified users. Originally, with the OIDC login enabled, their guests went straight to `/auth/oidc/redirect` (`redirectGuestsTo`) so connecting needed no input when the user was already signed in at the provider; that part was reversed in [0023](0023-show-the-login-form-to-companion-app-guests.md).

## Alternatives considered

- Approval screen for every client – kept for all clients not listed. Reason for skipping it for own apps: Not recorded.

## Consequences

Only list clients you operate yourself: a trusted client gets tokens without the user seeing what is requested.
