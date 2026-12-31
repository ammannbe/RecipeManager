# 0020 – Take access and admin rights of linked users from the AccountManager; unlinked admins stay

- Status: accepted
- Date: 2026-11-07
- Source: commit `b7a5b7e9` (body), commit `ab4c61e7`; AGENTS.md "Entitlements from the AccountManager". Reconstructed on 2026-12-31 from git history and project docs.

## Context

The AccountManager (phase 6a) manages which services a linked user may use and who is an admin there; Shoppinglist and Chorelist use the same design and names.

## Decision

`ENTITLEMENTS_DRIVER` and `AUTH_ADMIN_SOURCE` (both `local` by default). With `account-manager`, linked users get the stored snapshot (`user_entitlements`, fetched on OIDC sign-in, by webhook and daily); `suspended`, `requested` or `none` signs them out (web) or returns 403 (API, MCP). Admin checks always go through `User::isAdmin()` / `User::query()->admins()`, never `users.admin`; unlinked admins stay admins as emergency access. AccountManager down: the last state stays.

## Consequences

Never read `users.admin` directly. Passport tokens stay when access is blocked (access returns with the status). Users never synced have access but no features.
