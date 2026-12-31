# 0036 – Let the migration assign only exact serving units with the same kind

- Status: accepted
- Date: 2026-12-24
- Source: PR #20 (commits `b473a246`, `1f0206fc`), migration `2026_12_24_090000_add_serving_unit_to_recipes_table`, AGENTS.md "Servings" (owner decision 2026-12-24). Reconstructed on 2026-12-31 from git history and project docs.

## Context

Existing recipes need a `serving_unit` ([0033](0033-pick-the-serving-unit-from-a-fixed-list.md)). Some legacy texts are a unit 1:1, many are not, and some would change the recipe's kind.

## Decision

Owner decision 2026-12-24: the schema migration sets `serving_unit` only where the legacy text is a key or exact synonym (case-insensitive, trimmed; never partial or fuzzy) and the unit's kind equals the recipe's current kind. It uses the query builder and leaves `serving_type`, kind, `updated_at` and `servings_checked_at` untouched; down drops the column. Kind changes («Stück»/«Liter» on a portions recipe → yield) are never made by a migration. Everything else goes through the reviewed backfill (`recipes:audit-servings --unit-proposals`, then `recipes:apply-servings`, see [0025](0025-review-servings-changes-from-proposal-files.md)).

## Consequences

On a local copy of 2026-12-10, 140 of 402 recipes were assigned and 79 exact texts with another kind were left for the backfill. The unit backfill supersedes the earlier kind backfill.
