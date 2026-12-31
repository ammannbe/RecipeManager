# 0034 – Store three single time values in minutes; keep `preparation_time` as the total

- Status: accepted
- Date: 2026-12-23
- Source: PR #21 (commits `69c3843a`, `158efc13`, `e8d3ba6f`), migration `2026_12_24_100000_add_time_parts_to_recipes_table`, AGENTS.md "Times" (owner decision 2026-12). Reconstructed on 2026-12-31 from git history and project docs.

## Context

Recipes had one total time (`preparation_time`, a time column, max 23:59) used by the quick filter, cards, API, MCP and export.

## Decision

Owner decision 2026-12: three single values in minutes, no ranges: `prep_minutes` (active preparation), `cook_minutes` (active cooking/baking), `wait_minutes` (rest, unattended baking, chilling, rising, marinating); 0–10080. `preparation_time` stays the total and keeps its meaning everywhere. An empty total becomes the sum of the parts and follows them while it still equals their previous sum; a total set by hand (parallel phases) stays. A sum above 23:59 is not stored; `RecipeTimes::totalMinutes()` shows it.

## Alternatives considered

- Ranges (min–max) per phase – rejected by the owner.

## Consequences

Web imports take the times from schema.org and replace the AI's values. Consumers that only know the total keep working.
