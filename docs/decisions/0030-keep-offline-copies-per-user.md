# 0030 – Keep offline copies per user and delete other users' copies at once

- Status: accepted
- Date: 2026-12-23
- Source: PR #18 (commit `e511ae71`), AGENTS.md "Offline reading (service worker)" (Per user). Reconstructed on 2026-12-31 from git history and project docs.

## Context

Offline copies are plain HTML pages, possibly of private recipes, on a device that several people may use.

## Decision

Caches are per user (`rm-pages-<key>`/`rm-photos-<key>`, key = HMAC of the user id with `APP_KEY`, `guest` for guests), announced by `X-Offline-User` and `<meta name="offline-user">`. Whenever a response or page names another user (sign-in, sign-out, other account, session ended, access blocked), the worker deletes every other user's caches. A 403/404/410 online drops the stored copy and its photos.

## Alternatives considered

- Keep local data when access is blocked, as Shoppinglist does – rejected here: the copies are plain pages of possibly private recipes.

## Consequences

Offline, the last user's copies stay readable on the device until another user is seen or the kill switch runs.
