# 0024 – Send each mirrored announcement at most once, and only while it is recent

- Status: accepted
- Date: 2026-11-14
- Source: commits `a93d62a4` (body), `4591e04b` (body); AGENTS.md "Announcements from the AccountManager". Reconstructed on 2026-12-31 from git history and project docs.

## Context

Announcements come from the AccountManager (`ANNOUNCEMENTS_DRIVER=account-manager`) by incremental sync, a daily full sync and webhook; they go out as in-app bell/banner, Web Push and e-mail.

## Decision

- Copies deleted upstream or missing in a full list get `withdrawn_at` (hidden, never deleted), so they are not sent again when they come back.
- Push and e-mail are claimed once per announcement and channel (`*_dispatched_at`, atomic update) and only within `ANNOUNCEMENTS_SEND_MAX_AGE_DAYS` (7) after `publish_at`, so switching the driver on does not mail old news.
- Each batch inserts the user into `announcement_deliveries` before sending (never twice, also with overlapping runs or retries).
- E-mail consent is one setting `users.announcement_emails` (`all` | `maintenance` default | `none`), same name and window as Shoppinglist and Chorelist (`4591e04b` replaced two toggles).

## Consequences

Push without VAPID keys is not claimed and goes out once configured, within the window. A later fix of an announcement's text is not re-sent.
