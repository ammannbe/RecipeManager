# 0021 – Always apply AccountManager API answers; check the version only for webhooks

- Status: accepted
- Date: 2026-11-07
- Source: commit `1985373c` (body), commit `585cf8fa` (earlier rule); AGENTS.md "Households from the AccountManager" and "Entitlements from the AccountManager". Reconstructed on 2026-12-31 from git history and project docs.

## Context

Households and entitlements arrive as full snapshots with a version, both by webhook and by API call (sign-in sync, daily sync, lookups). The first version (`585cf8fa`) applied API answers only with a version `>=` the stored one.

## Decision

Webhooks apply only `version > stored` (protects against late or reordered events). API answers are the current truth and always replace the stored state, also with a lower version, e.g. after the AccountManager restored a backup.

## Alternatives considered

- Version check for API answers too (`585cf8fa`) – replaced: a restored AccountManager would never be able to correct the mirrored data.

## Consequences

After an AccountManager restore, webhooks with lower versions are ignored until the next sync (daily or at sign-in) realigns the state.
