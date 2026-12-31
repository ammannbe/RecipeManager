# 0005 – Store recipe visibility explicitly and let cookbooks be published

- Status: accepted
- Date: 2026-09-13
- Source: commits `7c0bc1e9`, `480bdac2`, `0f9898f6` (default public); `UPGRADE.md` "Recipe visibility is now explicit"; AGENTS.md "Project". Reconstructed on 2026-12-31 from git history and project docs.

## Context

A recipe was public exactly when it had no cookbook, and the rule was duplicated between controller and policy.

## Decision

`recipes.is_public` (backfilled from the old rule, so visibility did not change) and `cookbooks.is_public`; a recipe is visible to guests when its own flag is set or its cookbook is published. `Recipe::scopeVisibleTo()` is the single source of truth. Since `0f9898f6` new recipes default to public, and to private when created in a private cookbook.

## Alternatives considered

- Keep visibility implied by "has no cookbook" – rejected: duplicated logic and no way to publish a recipe inside a cookbook.

## Consequences

Every read path (public pages, API, MCP, offline sync, photos) must go through `visibleTo()` / `RecipePolicy`. Reason for "public by default": Not recorded.
