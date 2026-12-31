# 0001 – Rebuild as a single Laravel app instead of a REST API plus Nuxt frontend

- Status: accepted
- Date: 2025-12-13
- Source: README "IMPORTANT", commit `e72217db` (Init Project), commit `edea95e5` (Filament backend, Flux removed). Reconstructed on 2026-12-31 from git history and project docs.

## Context

Earlier versions were two projects: RecipeManagerApi (Laravel REST API, branch `8.x` of this repo) and RecipeManagerWeb (Nuxt.js frontend). The README calls that setup very complicated and error prone, with many bugs in the existing code.

## Decision

One "normal" Laravel app, rewritten from scratch. It started on Livewire with Flux; since `edea95e5` (2026-07-05) the backend is a Filament panel and the public pages are Blade + Alpine (Flux is no longer a dependency).

## Alternatives considered

- Keep the separate API and Nuxt frontend – rejected for the reasons above.

## Consequences

Old API clients of the 8.x line do not work against this app. External clients use the newer Passport API (companion app) or the MCP server. The README intro still names Flux; it describes the start of the rewrite, not the current stack.
