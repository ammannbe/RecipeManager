# 0013 – Choose MCP permissions on the approval screen and store them per grant

- Status: accepted
- Date: 2026-11-04
- Source: commit `5537df7e`, AGENTS.md "MCP server (AI clients)". Reconstructed on 2026-12-31 from git history and project docs.

## Context

AI clients (Claude Code, Codex, OpenClaw …) connect over remote MCP with OAuth (public clients, PKCE, dynamic client registration via `Mcp::oauthRoutes()`). `laravel/mcp` knows only one scope, `mcp:use`.

## Decision

The approval screen shows checkboxes (read, create, update, delete; `App\Mcp\McpPermission`) and `McpAuthorizationController` stores them in `mcp_grants` (user + client + permissions) before Passport's approval. `EnsureMcpGrant` refuses tokens without `mcp:use` or without grant; tools register only when the grant has their permission; the user's own rights still apply. `DenyMcpTokens` keeps AI client tokens off the JSON API.

## Alternatives considered

- One OAuth scope per permission – not possible with `laravel/mcp` (one scope only).

## Consequences

`mcp:use` must stay registered next to `recipes` in `AppServiceProvider`, otherwise `tokensCan()` drops it. Users manage and revoke grants under "Connected AI clients".
