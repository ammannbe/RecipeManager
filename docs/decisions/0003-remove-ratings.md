# 0003 – Remove the ratings feature instead of finishing it

- Status: accepted
- Date: 2026-09-12
- Source: commit `48032819`, `UPGRADE.md` "Ratings were removed". Reconstructed on 2026-12-31 from git history and project docs.

## Context

Ratings could only be created by the seeder; there was no UI, so the star average on the recipe list always showed zero in production.

## Decision

Drop the feature completely: models, factories, seeders, policies, the `ratings` and `rating_criteria` tables and the read paths. The historical `add_author_id_to_ratings` migration backfills via raw SQL so `migrate:fresh` still works without the model.

## Alternatives considered

- Build a rating UI – not chosen. Reason: Not recorded.

## Consequences

The v9 → v10 upgrade drops the tables irreversibly (back up first, see `UPGRADE.md`). Ratings would have to be rebuilt from scratch if wanted again.
