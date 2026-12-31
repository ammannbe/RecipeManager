# 0033 – Pick the serving unit from a fixed list; no free text

- Status: accepted
- Date: 2026-12-23
- Source: PR #20 (commits `5fb91b01`, `0aaf3432`, `dec98f1d`, `ff801348`), AGENTS.md "Servings" (owner decision 2026-12). Reconstructed on 2026-12-31 from git history and project docs.

## Context

`recipes.serving_type` was free text («Blech», «Gläser à 220 g», «Personen» …); kind, scaling and review had to be guessed from it with patterns.

## Decision

Owner decision 2026-12: `recipes.serving_unit` (`App\Enums\ServingUnit`) from a fixed list, no free text, no "other". Stable English keys with German singular/plural labels (content, not translated), each implying kind and scaling; the kind always follows the unit (MCP, import and apply-servings refuse a different kind instead of overriding it). Legacy text maps only by exact synonym (`fromText()`); anything else is refused with the list of keys. `serving_type` stays read-only until the approved unit backfill is done, then a later migration drops it.

## Alternatives considered

- Free text with pattern rules (`Servings::BATCH_PATTERN`, `YIELD_PATTERN`) – kept only for recipes without unit.
- A list with an "other" free-text option – rejected by the owner.

## Consequences

New units need a code change (enum + labels). Recipes without unit stay savable and show «Bisher: …» until the backfill.
