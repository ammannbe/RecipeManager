# 0029 – Read recipes offline with a hand-written service worker, read only

- Status: accepted
- Date: 2026-12-23
- Source: PR #18 (commit `e511ae71`), AGENTS.md "Offline reading (service worker)". Reconstructed on 2026-12-31 from git history and project docs.

## Context

Shoppinglist and Chorelist are installable and work offline (app shell, RxDB). The RecipeManager is server rendered.

## Decision

Pages are kept as HTML by a plain-JS service worker (`resources/js/service-worker.js`, served by `GET /sw.js`, not bundled by Vite), without `vite-plugin-pwa`/Workbox. Offline is read only: every change goes through the panel, which needs a connection. Navigations are network first and new versions activate at once (`skipWaiting`), so there is no stale app shell and no update prompt. Only responses marked by the `offline:page|photo` middleware are cached; panel, API, OAuth, MCP and Livewire paths are excluded. `OFFLINE_ENABLED=false` is the kill switch.

## Alternatives considered

- PWA package (vite-plugin-pwa/Workbox) – not used. Reason: Not recorded.
- Offline editing like Shoppinglist – not chosen; the app has no client-side data store.

## Consequences

No JS test runner covers the worker (checked in Chromium with Playwright by hand); add Vitest/Playwright to the repo before changing it a lot. iOS home-screen behaviour is unverified.
