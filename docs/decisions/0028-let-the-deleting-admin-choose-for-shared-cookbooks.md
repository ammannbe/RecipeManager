# 0028 – Delete shared cookbooks of a deleted user by default; let the deleting admin choose a hand-over

- Status: accepted
- Date: 2026-12-23
- Source: PR #17 (commits `208d5d0c`, `96a5f522`), README "Installation" (`USER_DELETION_SHARED_HANDOVER`), AGENTS.md "Entitlements from the AccountManager" (`user.deleted`, shared cookbooks, admin deletion). Reconstructed on 2026-12-31 from git history and project docs.

## Context

Deleting a user (`App\Services\UserDeletion`, e.g. on the AccountManager's `user.deleted`) force deleted all their cookbooks, also those other people or households use.

## Decision

Mode per deletion: a valid choice of the deleting admin wins (`shared_content` of `user.deleted`, or the radio of «Konto endgültig löschen» on the author page), otherwise `USER_DELETION_SHARED_HANDOVER` (default `delete`). `transfer` hands a live cookbook somebody else has access to over to an heir ranked by highest grant, personal membership before household access, longest access, lowest user id. Public alone is no access; private cookbooks and recipes are always deleted.

## Alternatives considered

- Always hand over, or always delete – not chosen; the default stays `delete`. Reason for that default: Not recorded.

## Consequences

Missing or invalid `shared_content` silently falls back to the setting. The delete dialog shows the counts per mode (`UserDeletion::summary()`).
