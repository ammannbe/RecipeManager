# 0015 – Write Swiss spelling: "ss" instead of "ß" in AI and MCP recipes

- Status: accepted
- Date: 2026-11-05
- Source: commits `1e91451c`, `4bad62f2`; AGENTS.md "AI features (OpenAI)" (Swiss spelling). Reconstructed on 2026-12-31 from git history and project docs.

## Context

The recipes are written for Swiss users; AI output and imported web pages often use German spelling with "ß".

## Decision

`RECIPE_SPELLING` (default `de_CH`): the import prompt, the MCP server instructions and tool descriptions ask for "ss", and as safety net "ß" becomes "ss" in the AI import result, pasted JSON, drafts and MCP `create-recipe` / `update-recipe` texts (not in photos, author or web addresses). Independent of the setting, `RelationResolver` folds "ß" into "ss" when matching names, so "Weißwein" matches "Weisswein".

## Consequences

Any other value (e.g. `de_DE`) disables the rewriting but keeps the folded matching. Manually edited texts in the panel are not changed.
