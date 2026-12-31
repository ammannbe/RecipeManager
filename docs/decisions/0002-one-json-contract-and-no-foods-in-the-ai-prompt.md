# 0002 – Use one JSON contract for import and export; leave foods out of the AI prompt

- Status: accepted
- Date: 2026-08-24
- Source: commit `477702aa` (JSON recipe import), PR #14, `docs/ai-recipe-import.md` "Warum Lebensmittel nicht in der Anweisung an die KI stehen". Reconstructed on 2026-12-31 from git history and project docs.

## Context

Recipes are imported from AI-generated JSON (photo, PDF, text) and must round-trip through an export.

## Decision

`App\Services\RecipeImport\RecipeJsonSchema` is the single source of truth for the contract, shared by prompt, docs, validator, importer, exporter and tests. The prompt (`ImportPromptBuilder`) lists categories, units, attributes, tags and cookbooks (one value per line, since names may contain commas; each list capped at 200 entries) but no foods: the AI writes food names freely and `RelationResolver` matches them by name with similarity suggestions (≥ 85 % preselected).

## Alternatives considered

- List all foods in the prompt – rejected: the foods table grows with every recipe and the prompt would keep growing.

## Consequences

Food names need a resolve step (match, request/create or omit). Changing the schema means changing `RecipeJsonSchema` and keeping older exports importable.
