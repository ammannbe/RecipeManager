# 0009 – Let non-admins request new foods, units, attributes and tags; admins approve or merge

- Status: accepted
- Date: 2026-10-30
- Source: commits `477702aa` (admin-only creation), `a503ce6c`, `1d2a4d66` (admin mail), `14ad765a` (one transaction); AGENTS.md "Lookup Requests and Import Decisions". Reconstructed on 2026-12-31 from git history and project docs.

## Context

The first importer (`477702aa`, `LookupType`) let only admins create foods, units, tags and attributes, so non-admins got stuck on unknown values.

## Decision

Non-admins create them as requests (`Requestable`: `requested_by`, `requested_at`), usable in their own recipe right away and visible to others only through recipes that use them. Admins approve or merge a request into an existing entry (`LookupMerger`) and get a mail per import. Since `14ad765a` the wizard and `create-recipe` create the lookups and the recipe in one transaction and mail only afterwards, so a failed import leaves no requests. Categories, cookbooks and authors keep their own rules.

## Alternatives considered

- Admin-only creation (`477702aa`) – replaced by this entry.

## Consequences

Option lists, prompt, API and admin resources must use `visibleTo($user)` (approved + own requests, admins all). A name requested twice reuses the same entry (unique name index).
