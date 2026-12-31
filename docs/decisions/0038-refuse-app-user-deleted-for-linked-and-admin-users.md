# 0038 – Refuse `app_user.deleted` for linked users, admins and mismatched addresses

- Status: accepted
- Date: 2026-12-26
- Source: PR #23 (commits `93443047`, `b24119a5`, `ee7b0772`), AGENTS.md "Users reported to the AccountManager", README "Installation". Reconstructed on 2026-12-31 from git history and project docs.

## Context

With `ACCOUNT_MANAGER_REPORT_USERS`, a moderator or admin of the AccountManager can delete a reported local user of this app.

## Decision

Applied synchronously (the AccountManager waits 10 s, no retries). Refused with 409 in this order: `mismatch` (an e-mail is given and is not the user's), `linked` (users with `oidc_sub` are deleted only by `user.deleted` of the person), `protected` (every admin: an unlinked admin is the emergency password access, so the last admin is covered too). The event id is claimed first, so a repeated event never deletes; a refused or failed event is released. Deletion reuses `UserDeletion` with `shared_content` like `user.deleted` ([0028](0028-let-the-deleting-admin-choose-for-shared-cookbooks.md)), sends no mails and logs only user and event id.

## Consequences

Admins and linked users can never be deleted through `app_user.deleted`. Users in the trash are deleted for good too.
