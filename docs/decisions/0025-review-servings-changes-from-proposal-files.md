# 0025 – Change servings of existing recipes only from reviewed proposal files

- Status: accepted
- Date: 2026-12-10
- Source: PR #16 (commit `56d0ab62`), AGENTS.md "Servings" (Review flow). Reconstructed on 2026-12-31 from git history and project docs.

## Context

Many existing recipes had wrong or suspicious servings (e.g. trays stored as portions, 1 or 30 portions).

## Decision

AI or tooling only proposes, a human reviews. `recipes:audit-servings` lists suspicious recipes with reason codes and can write proposals; `recipes:apply-servings <file>` applies a reviewed JSON array only while each recipe still has its `before` values (checked again under a row lock), with `saveQuietly()` on the recipe row only. Every change is logged in `recipe_servings_changes` with a batch uuid; `--revert=<batch>` undoes a run where the values still equal `after`.

## Alternatives considered

- Let the AI change the data directly – not chosen (AGENTS.md: "AI only proposes, a human reviews").

## Consequences

Production fixes are separate, approved steps with a dry run first. The same tool later carried the kind and unit backfills ([0031](0031-add-a-yield-servings-kind.md), [0036](0036-assign-only-exact-serving-units-in-the-migration.md)).
