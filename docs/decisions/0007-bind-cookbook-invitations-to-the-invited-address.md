# 0007 – Share cookbooks per user with grants; bind invitations to the invited address

- Status: accepted
- Date: 2026-09-13
- Source: commit `3da6e52f`, `UPGRADE.md` (14-day expiry). Reconstructed on 2026-12-31 from git history and project docs.

## Context

Cookbooks are shared by e-mail with other users, who need different rights.

## Decision

Grants `read`, `create`, `update`, `delete` and `admin` per member; they apply to the recipes inside, `admin` also covers the cookbook itself; the owner holds every grant implicitly. Known addresses are added at once, unknown ones get an invitation (14 days). Only a hash of the token is stored; accepting needs the account's e-mail to match the invitation (possession of the token is not enough); the route is rate limited and the confirmation is identical either way, so the form cannot probe for accounts.

## Consequences

A forwarded invitation link is useless to another account. Household invitations later went further and always need consent, also for existing users (AGENTS.md "Households"); the reason for that difference is Not recorded.
