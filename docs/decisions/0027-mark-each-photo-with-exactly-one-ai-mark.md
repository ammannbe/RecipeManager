# 0027 – Mark each photo with exactly one AI mark: original, enhanced or generated

- Status: accepted
- Date: 2026-12-16
- Source: commit `130d173e`, AGENTS.md "AI features (OpenAI)" (AI mark of photos). Reconstructed on 2026-12-31 from git history and project docs.

## Context

Photos had a boolean `is_ai_generated`; "Enhance with AI" produces real photos improved by an AI, which the boolean cannot tell apart from fully generated ones.

## Decision

`App\Enums\PhotoAiMark` (`original`, `enhanced`, `generated`) stored as `ai_mark` in the photo JSON; `is_ai_generated` is derived from it and still read for older rows and clients. Import JSON, export and MCP use `ai_mark`; a contradicting `is_ai_generated` is refused (`AgreesWithAiMark`). A copy of a `generated` photo stays `generated`.

## Consequences

Photos enhanced before the mark existed stay `generated`: they cannot be told apart (both stored with the `-ai-` suffix). Do not try to reclassify them.
