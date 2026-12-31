# 0018 – Manage households locally or mirror them from the AccountManager (driver)

- Status: accepted
- Date: 2026-11-07
- Source: commits `9c217292` (local), `585cf8fa` (mirror), `91ec8c09` (rename konto → account-manager), `a4a7dd5d` (unshare on leave); AGENTS.md "Households". Reconstructed on 2026-12-31 from git history and project docs.

## Context

Families share cookbooks; the same households should work stand-alone and, where the central AccountManager is used, come from there. Shoppinglist and Chorelist use the same design and names.

## Decision

`HOUSEHOLDS_DRIVER`: `local` (default) manages households here; `account-manager` mirrors them (signed webhook + API snapshots, members by `oidc_sub`) and makes the local management read-only. Access is never stored per recipe: every check goes through `Cookbook::grants()` / `scopeSharedWith()` (personal membership plus household shares, grants add up), so membership changes take effect at once. Deleting a household or removing a member only removes access; contents stay with their owner, and a leaving member's own cookbooks are no longer shared with that household.

## Consequences

Never query `cookbook_user` directly for access. Switching drivers has its own import (`households:import`) and way back (mirrored households become local ones).
