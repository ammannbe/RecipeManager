# 0014 – Keep recipe names unique per cookbook, including trashed recipes

- Status: accepted
- Date: 2026-11-05
- Source: commit `14ad765a`, commit `9d7791c6` (cookbooks), AGENTS.md "Recipe names and trash". Reconstructed on 2026-12-31 from git history and project docs.

## Context

Imports created duplicates, and a trashed recipe could block or collide with a new one of the same name.

## Decision

Recipe names are unique per cookbook with trashed recipes included (unique index `name` + `cookbook_id`); without cookbook per author, checked only in `App\Services\RecipeNames` because MariaDB lets NULLs repeat. Restoring is refused while a live recipe has the name. The wizard offers "Use …", and for a trashed conflict "Delete permanently" / "Rename"; MCP `create-recipe` renames to "Name (2)" by default (`on_duplicate`).

## Alternatives considered

- Let the trash free the name (as cookbooks do since `9d7791c6`, index includes `deleted_at`) – not chosen for recipes. Reason for the difference: Not recorded.

## Consequences

Recipes and cookbooks behave differently on trash; do not "align" them without a new decision.
