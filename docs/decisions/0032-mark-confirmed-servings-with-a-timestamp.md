# 0032 – Mark confirmed servings with `servings_checked_at` instead of relying on the kind

- Status: accepted
- Date: 2026-12-23
- Source: PR #19 (commits `7937f411`, `4a353889`), migration `2026_12_23_090000_add_servings_checked_at_to_recipes_table`, AGENTS.md "Servings" («Portionen prüfen»). Reconstructed on 2026-12-31 from git history and project docs.

## Context

The review filter «Portionen prüfen» flags recipes with no servings, ≤ 1 or ≥ 20 portions, batch types stored as portions etc. The kind alone leaves correct 1- or 30-portion recipes in that list forever.

## Decision

"Confirm servings" (row and bulk action, update right) sets `recipes.servings_checked_at` without touching `updated_at`; the filter never shows recipes with that marker. Any change of servings, type, kind or portions per unit clears it (`Recipe::booted()` `saving`); `saveQuietly()` of `recipes:apply-servings` keeps it.

## Alternatives considered

- Rely on the kind (portions/batch/yield) to silence the filter – rejected for the reason above.

## Consequences

A confirmed recipe returns to the list as soon as its servings change.
