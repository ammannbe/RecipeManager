# 0037 – Copy the total time of existing recipes into the cooking time; guess nothing else

- Status: accepted
- Date: 2026-12-24
- Source: PR #21 (commits `f86f1d0f`, `67114359`), migration `2026_12_24_100100_copy_total_time_to_cook_minutes`, AGENTS.md "Times" (owner decision 2026-12-24). Reconstructed on 2026-12-31 from git history and project docs.

## Context

After [0034](0034-store-three-single-time-values.md) existing recipes had only a total, which would count as set by hand and no longer follow the parts.

## Decision

Owner decision 2026-12-24: where no part is set and the total is above 0, the data migration copies the total into `cook_minutes` («Kochen»); «Vorbereiten» and «Wartezeit» stay empty (no guessing), `updated_at` untouched. The total then equals the sum and keeps following the parts until set by hand. `down()` clears `cook_minutes` only where it still equals the total and the other parts are empty.

## Alternatives considered

- Guess preparation and waiting times – rejected: no guessing.
- Leave the parts empty – not chosen: the total would stay fixed when parts are added later.

## Consequences

Recipe pages show the whole time as «Kochen» until someone splits it. On a local copy of 2026-12-10 this affected 103 of 402 recipes.
