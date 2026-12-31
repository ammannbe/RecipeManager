# 0031 – Add a "yield" servings kind that is never scaled by persons

- Status: accepted
- Date: 2026-12-23
- Source: PR #19 (commits `117b11c2`, `784a60c9`), AGENTS.md "Servings" (owner decision 2026-12), "Companion App API (Shoppinglist)". Reconstructed on 2026-12-31 from git history and project docs.

## Context

After PR #16 there were `portions` (scaled by persons) and `batch` (whole trays/forms with `portions_per_batch`). Recipes that make 46 pieces, 4 jars, 1 litre or a bar had no fitting kind.

## Decision

Owner decision 2026-12: `yield` for Stück, Gläser, Tafeln, Liter/dl, Flaschen, Guetzli, Säckli … that one batch makes; never scaled by persons, only as a multiple of the recipe (×½, ×1, ×2; `ServingsKind::scalesWithPersons()`). The servings field reads «Ausbeute» for yields. Existing recipes get the kind only through a reviewed backfill, never by a migration.

## Consequences

API consumers must treat unknown kinds like `batch` (Shoppinglist as of 2026-12-23 ignores `yield` and falls back to its own rules). Since [0033](0033-pick-the-serving-unit-from-a-fixed-list.md) the serving unit determines the kind.
