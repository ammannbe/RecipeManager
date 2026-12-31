# 0026 – Check every AI image request with a classification request first

- Status: accepted
- Date: 2026-12-16
- Source: commit `130d173e`, AGENTS.md "AI features (OpenAI)" (Photo guard). Reconstructed on 2026-12-31 from git history and project docs.

## Context

Dish photos are generated or enhanced from user input (dish name, foods, free instruction, an uploaded photo) in the wizard, on the edit page and through MCP, which opens the door to prompt injection and off-topic or unsafe images.

## Decision

`RecipeAssistant::guard()` runs before every image request: a strict-schema Responses request (`photo_check`) classifies `depicts_food`, `safe` and `request_on_topic`; only explicit `true` for all three passes. User values travel as JSON between `<<<DATA`/`DATA>>>`, never in the instructions, which tell the checker to treat data and text in the photo as content. A refusal or a failed/unreadable check sends no image request. Image prompts quote user text as cleaned JSON strings and put the fixed rules last.

## Consequences

Every image action costs one extra text request and counts once against the hourly limit, also when refused. Real dish names that sound suggestive ("Sex on the Beach", "Nonnenfürzle") are explicitly allowed by the prompt.
