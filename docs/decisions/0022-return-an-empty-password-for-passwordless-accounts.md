# 0022 – Return an empty string as password hash for accounts without password

- Status: accepted
- Date: 2026-11-08
- Source: commit `1fc1f53d`, AGENTS.md "Linked accounts are SSO-only" (remember-me), tests `RememberLoginTest`. Reconstructed on 2026-12-31 from git history and project docs.

## Context

Linked (SSO-only) accounts have `password = null`. Laravel's `SessionGuard::userFromRecaller()` refuses users whose password is not a string, so linked users were signed out whenever the session expired despite the remember cookie.

## Decision

`User::getAuthPassword()` returns `''` instead of null. Same in Shoppinglist, Chorelist and AccountManager.

## Consequences

Looks wrong, is deliberate: do not "fix" it back to null. An empty hash never matches a password check, so it opens no password login.
