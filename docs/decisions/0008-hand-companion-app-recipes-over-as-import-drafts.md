# 0008 – Hand companion app recipes over as import drafts; the API never creates recipes

- Status: accepted
- Date: 2026-10-29
- Source: commits `1a6f171e` (Shoppinglist API), `ec960742` (drafts), `e7bf87ef` (draft status); AGENTS.md "Companion App API (Shoppinglist)". Reconstructed on 2026-12-31 from git history and project docs.

## Context

The companion app "Shoppinglist" (Passport OAuth, authorization code grant) wants to save recipes into the RecipeManager.

## Decision

The API never creates recipes, foods, units etc. directly. `POST /api/recipe-drafts` stores the recipe in the import JSON format as a `RecipeDraft` (own user, expires after 24 h) and returns `/admin/import-recipe?draft=<uuid>`; the import wizard starts at "Resolve", where the user picks cookbook and visibility and matches unknown values. `GET /api/recipe-drafts/{uuid}` lets the companion app link its recipe to the imported one.

## Alternatives considered

- Create recipes directly through the API – not chosen: unknown lookups, cookbook and visibility need a decision by the user in the wizard.

## Consequences

Saving from the companion app always needs a visit to the wizard. Imported drafts are kept 30 days and cannot be imported twice.
