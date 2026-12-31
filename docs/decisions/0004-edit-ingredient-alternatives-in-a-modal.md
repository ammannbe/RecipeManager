# 0004 – Edit ingredient alternatives in a per-row modal, saved with the recipe

- Status: accepted
- Date: 2026-09-12
- Source: commits `de006b4b`, `1be29f39`, `6c545237`. Reconstructed on 2026-12-31 from git history and project docs.

## Context

Alternatives (`ingredients.ingredient_id`) existed in the importer and exporter but had no UI. Filament renders every child of a table repeater into its own cell, so a nested repeater cannot live in the ingredient table.

## Decision

The ingredient rows stay a table repeater. Alternatives open in a per-row modal; each row carries a hidden, non-dehydrated `alternatives` field holding the pending rows, persisted on save via `saveRelationshipsUsing`, so alternatives follow the same lifecycle as every other field (discarding the page discards them).

## Alternatives considered

- Nested repeater in a five-column grid (`de006b4b`) – reverted in `1be29f39`: worse to work with for the common case of plain ingredients.
- Modal writing straight to the database (`1be29f39`) – replaced in `6c545237`: alternatives persisted even when the page was discarded.

## Consequences

Read the hidden field's own state, not `getRawItemState()` (that dehydrates and would open the modal empty and wipe stored alternatives on save).
