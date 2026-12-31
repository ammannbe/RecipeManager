# 0035 – Build the cooking mode from the stored instructions; parse durations in PHP

- Status: accepted
- Date: 2026-12-23
- Source: PR #22 (commits `2a28bc90`, `0f5632c3`, `9e385400`), AGENTS.md "Public Frontend" (Cooking mode). Reconstructed on 2026-12-31 from git history and project docs.

## Context

A step-by-step cooking mode with timers needs steps and durations; recipes store `instructions` as one rich-text/HTML field.

## Decision

No data model change: `App\Services\CookingSteps::fromHtml()` splits the stored instructions (every `<li>` a step, other blocks one step each, headings label the following steps), rebuilds them from text with only a few inline tags, and turns durations («45 Min.», «10–12 Minuten» → lower bound, «eine halbe Stunde») into timer chips. Parsing lives in PHP and is tested there, because the project has no JS test runner; the JS only runs the timers. The ingredient panel layout is CSS only (owner request 2026-12-24): beside the step from 900×560 px, otherwise a sheet.

## Alternatives considered

- Store steps and timers as separate fields – not chosen. Reason: Not recorded.
- Parse in JavaScript – not chosen: no JS test runner.

## Consequences

`WIDE_QUERY` in `cooking-mode.js` and the `cook-wide` Tailwind variant must stay in sync (tested).
