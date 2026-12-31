# 0017 – Ship food conversion data as repo files, applied by data migrations on deploy

- Status: accepted
- Date: 2026-11-07
- Source: commits `f454a545` (unit converter), `fd266a89` (fill empty fields, migrate on deploy); AGENTS.md "Unit conversion" (Data). Reconstructed on 2026-12-31 from git history and project docs.

## Context

Converting amounts (g/ml, cups, spoons) needs unit sizes, food densities and piece weights that admins would otherwise type in one by one.

## Decision

The data lives in `database/data/food-conversions.php` and is assigned by `foods:conversions` to exactly matching names only. Without `--force` every empty field is filled on its own and fields already set to another value are kept. Data migrations run it on deploy; add another one when the data grows. Foods whose units mean different things (Kaffee, Gemüsebouillon: liquid or powder) are left out on purpose, and densities are null where a volume makes no sense (whole meat, bread, whole fruit, dough …).

## Consequences

Admin edits are never overwritten by a deploy. Foods with "missing" conversion data may be deliberate; check the data file before adding them.
