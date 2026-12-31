# 0006 – Serve recipe photos from a private disk through an authorized route

- Status: accepted
- Date: 2026-09-13
- Source: commit `7c0bc1e9`, `UPGRADE.md` "Photo URLs changed", AGENTS.md "General Rules". Reconstructed on 2026-12-31 from git history and project docs.

## Context

Photos were served straight from `public/storage`, so images of non-public recipes were readable by anyone who knew the URL.

## Decision

Photos live on the private `recipes` disk (`storage/app/private/recipes`) and are served by an authorized route that applies the same visibility rule as the recipe and only accepts filenames the recipe actually stores. Never move them back under `public/`.

## Alternatives considered

- Keep the public symlinked directory – rejected: leaks photos of private recipes.

## Consequences

Old `/storage/recipes/...` links stopped working. Every photo request boots the app. A migration moved the files (re-runnable; `migrate:rollback` moves them back).
