# 0012 – Run the AI import in the app with one OpenAI key; drop the manual chat prompt

- Status: accepted
- Date: 2026-11-04
- Source: commits `477702aa` (copy-paste prompt), `8c471f7c` (in-app AI), `fed19828` (manual way dropped), `4fe91fda` (`recipes.ai`); AGENTS.md "AI features (OpenAI)", `docs/ai-recipe-import.md`. Reconstructed on 2026-12-31 from git history and project docs.

## Context

The first import produced a prompt that users pasted into any external AI chat and copied the JSON back.

## Decision

The wizard calls OpenAI itself (Responses API with strict JSON schema, Images API) through `App\Ai\OpenAiClient` with Laravel `Http` and no SDK (same as Shoppinglist), with one global key (`OPENAI_API_KEY`; without it the AI features are hidden). Access: verified users with `users.ai_enabled` (or the AccountManager feature `recipes.ai` for linked users), limited per hour (`OPENAI_HOURLY_LIMIT`). Every request is recorded in `ai_usages`. The manual chat prompt is gone; pasting recipe JSON stays as the only input without AI rights.

## Alternatives considered

- Keep the external chat round trip – dropped in `fed19828`. Reason: Not recorded.
- Per-user API keys – Not recorded.

## Consequences

The operator pays for all AI usage; `ai_usages` is the basis for later billing. Tests must fake the endpoints (`phpunit.xml` forces an empty key).
