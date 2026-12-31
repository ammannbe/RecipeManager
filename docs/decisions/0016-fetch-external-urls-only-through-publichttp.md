# 0016 – Fetch user-supplied URLs only through PublicHttp

- Status: accepted
- Date: 2026-11-05
- Source: commits `1e91451c`, `4bad62f2`; docblock of `app/Services/PublicHttp.php`; AGENTS.md "AI features (OpenAI)" (Photos). Reconstructed on 2026-12-31 from git history and project docs.

## Context

Users and AI clients hand in web addresses (recipe pages, photo URLs for the JSON import and MCP `add-recipe-photo`), which the server then fetches.

## Decision

Every such request goes through `App\Services\PublicHttp` (used by `RecipePage` and `ImageDownloader`): public http(s) hosts only (no private, reserved, CGNAT and similar ranges), no port or user info, redirects followed by hand and checked again, the cURL connection pinned to the checked IPs (`CURLOPT_RESOLVE`) so a second DNS answer cannot swap in an internal address, a total timeout, `Accept-Encoding: identity` without decoding (no gzip bombs) and an abort above the size limit.

## Consequences

Never add Guzzle's `stream` option (its stream handler rejects the `curl` option). Tests replace DNS (`fakeDns()`); `PublicHttpTest` runs the real cURL handler against a loopback fixture through a test subclass, production has no switch for it.
