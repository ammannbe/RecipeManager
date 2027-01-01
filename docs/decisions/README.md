# Decision log

One file per decision: `NNNN-short-kebab-title.md` (4 digits, never reused, never renumbered).
AGENTS.md says **what applies**; this folder says **why** and what was rejected.

## When to write one

- A non-obvious choice between real alternatives (architecture, library, data model, process, security trade-off).
- Something a future reader would "fix" because it looks wrong, but is deliberate.
- Reversing or narrowing an earlier decision (new file; mark the old one `superseded by NNNN`).

Not for: gotchas without a choice, how-to steps (→ AGENTS.md / docs), task status.

## Rules

- Append-only: never rewrite history. Change `Status` and add a short note instead.
- Keep it short (about 10–30 lines). Facts only; write "Not recorded." instead of guessing a rationale.
- Sources must be reachable from the repo for every colleague: commits, PR/issue numbers, files in this repo. Never cite local files, personal notes or paths outside the repo. If a decision was made in conversation, name who and when (e.g. "Decided by Benjamin, 2026-12-30"). Reconstructed entries say so under `Source`.
- AGENTS.md keeps the one-line rule and links the decision (`see decisions/NNNN`).
- Before changing deliberate behaviour: read the index below, open the matching file.

## Template

See `0000-template.md`.

## Index

| ID | Title | Status | Date |
|----|-------|--------|------|
| 0001 | [Rebuild as a single Laravel app instead of a REST API plus Nuxt frontend](0001-rebuild-as-a-single-laravel-app.md) | accepted | 2025-12-13 |
| 0002 | [Use one JSON contract for import and export; leave foods out of the AI prompt](0002-one-json-contract-and-no-foods-in-the-ai-prompt.md) | accepted | 2026-08-24 |
| 0003 | [Remove the ratings feature instead of finishing it](0003-remove-ratings.md) | accepted | 2026-09-12 |
| 0004 | [Edit ingredient alternatives in a per-row modal, saved with the recipe](0004-edit-ingredient-alternatives-in-a-modal.md) | accepted | 2026-09-12 |
| 0005 | [Store recipe visibility explicitly and let cookbooks be published](0005-store-recipe-visibility-explicitly.md) | accepted | 2026-09-13 |
| 0006 | [Serve recipe photos from a private disk through an authorized route](0006-serve-recipe-photos-through-an-authorized-route.md) | accepted | 2026-09-13 |
| 0007 | [Share cookbooks per user with grants; bind invitations to the invited address](0007-bind-cookbook-invitations-to-the-invited-address.md) | accepted | 2026-09-13 |
| 0008 | [Hand companion app recipes over as import drafts; the API never creates recipes](0008-hand-companion-app-recipes-over-as-import-drafts.md) | accepted | 2026-10-29 |
| 0009 | [Let non-admins request new foods, units, attributes and tags; admins approve or merge](0009-let-non-admins-request-lookups.md) | accepted | 2026-10-30 |
| 0010 | [Lift maintenance mode when a deploy step fails](0010-lift-maintenance-mode-when-a-deploy-step-fails.md) | accepted | 2026-10-31 |
| 0011 | [Let trusted companion apps skip the OAuth approval screen](0011-let-trusted-companion-apps-skip-the-approval-screen.md) | superseded by 0023 (guest redirect only; skipping the approval stays accepted) | 2026-11-01 |
| 0012 | [Run the AI import in the app with one OpenAI key; drop the manual chat prompt](0012-run-the-ai-import-in-the-app-with-one-openai-key.md) | accepted | 2026-11-04 |
| 0013 | [Choose MCP permissions on the approval screen and store them per grant](0013-choose-mcp-permissions-on-approval.md) | accepted | 2026-11-04 |
| 0014 | [Keep recipe names unique per cookbook, including trashed recipes](0014-keep-recipe-names-unique-including-the-trash.md) | accepted | 2026-11-05 |
| 0015 | [Write Swiss spelling: "ss" instead of "ß" in AI and MCP recipes](0015-write-swiss-spelling.md) | accepted | 2026-11-05 |
| 0016 | [Fetch user-supplied URLs only through PublicHttp](0016-fetch-external-urls-only-through-publichttp.md) | accepted | 2026-11-05 |
| 0017 | [Ship food conversion data as repo files, applied by data migrations on deploy](0017-ship-food-conversion-data-as-repo-files.md) | accepted | 2026-11-07 |
| 0018 | [Manage households locally or mirror them from the AccountManager (driver)](0018-manage-households-locally-or-mirror-them.md) | accepted | 2026-11-07 |
| 0019 | [Make accounts linked to the OIDC sign-in SSO-only](0019-make-oidc-linked-accounts-sso-only.md) | accepted | 2026-11-07 |
| 0020 | [Take access and admin rights of linked users from the AccountManager; unlinked admins stay](0020-take-access-and-admin-rights-from-the-accountmanager.md) | accepted | 2026-11-07 |
| 0021 | [Always apply AccountManager API answers; check the version only for webhooks](0021-always-apply-accountmanager-api-answers.md) | accepted | 2026-11-07 |
| 0022 | [Return an empty string as password hash for accounts without password](0022-return-an-empty-password-for-passwordless-accounts.md) | accepted | 2026-11-08 |
| 0023 | [Show the login form to companion app guests instead of sending them to the provider](0023-show-the-login-form-to-companion-app-guests.md) | accepted | 2026-11-14 |
| 0024 | [Send each mirrored announcement at most once, and only while it is recent](0024-send-each-announcement-at-most-once.md) | accepted | 2026-11-14 |
| 0025 | [Change servings of existing recipes only from reviewed proposal files](0025-review-servings-changes-from-proposal-files.md) | accepted | 2026-12-10 |
| 0026 | [Check every AI image request with a classification request first](0026-check-every-ai-image-request-first.md) | accepted | 2026-12-16 |
| 0027 | [Mark each photo with exactly one AI mark: original, enhanced or generated](0027-mark-each-photo-with-exactly-one-ai-mark.md) | accepted | 2026-12-16 |
| 0028 | [Delete shared cookbooks of a deleted user by default; let the deleting admin choose a hand-over](0028-let-the-deleting-admin-choose-for-shared-cookbooks.md) | accepted | 2026-12-23 |
| 0029 | [Read recipes offline with a hand-written service worker, read only](0029-read-recipes-offline-with-a-hand-written-service-worker.md) | accepted | 2026-12-23 |
| 0030 | [Keep offline copies per user and delete other users' copies at once](0030-keep-offline-copies-per-user.md) | accepted | 2026-12-23 |
| 0031 | [Add a "yield" servings kind that is never scaled by persons](0031-add-a-yield-servings-kind.md) | accepted | 2026-12-23 |
| 0032 | [Mark confirmed servings with `servings_checked_at` instead of relying on the kind](0032-mark-confirmed-servings-with-a-timestamp.md) | accepted | 2026-12-23 |
| 0033 | [Pick the serving unit from a fixed list; no free text](0033-pick-the-serving-unit-from-a-fixed-list.md) | accepted | 2026-12-23 |
| 0034 | [Store three single time values in minutes; keep `preparation_time` as the total](0034-store-three-single-time-values.md) | accepted | 2026-12-23 |
| 0035 | [Build the cooking mode from the stored instructions; parse durations in PHP](0035-build-the-cooking-mode-from-the-stored-instructions.md) | accepted | 2026-12-23 |
| 0036 | [Let the migration assign only exact serving units with the same kind](0036-assign-only-exact-serving-units-in-the-migration.md) | accepted | 2026-12-24 |
| 0037 | [Copy the total time of existing recipes into the cooking time; guess nothing else](0037-copy-the-total-time-into-the-cooking-time.md) | accepted | 2026-12-24 |
| 0038 | [Refuse `app_user.deleted` for linked users, admins and mismatched addresses](0038-refuse-app-user-deleted-for-linked-and-admin-users.md) | accepted | 2026-12-26 |
| 0039 | [Link the provider's profile picture instead of copying it](0039-link-the-provider-profile-picture-instead-of-copying-it.md) | accepted | 2027-01-01 |
