# 0010 – Lift maintenance mode when a deploy step fails

- Status: accepted
- Date: 2026-10-31
- Source: commit `7b706099`, `.forgejo/workflows/deploy.yml` (remote script). Reconstructed on 2026-12-31 from git history and project docs.

## Context

The deploy (Forgejo Actions on push to `main`, SSH to the server) runs `artisan down`, `git pull`, `composer install`, `migrate` and `up` under `set -e`; a failing step stopped the script with the site still in maintenance.

## Decision

`trap '$PHP artisan up || true' ERR`: a failed step must not leave the site in maintenance mode. After `up` the script fails if `migrate:status --pending` still lists migrations, and the workflow checks the site and Laravel's `/up` health route with `curl`.

## Alternatives considered

- Stay in maintenance until someone fixes the cause – not chosen here. Reason: Not recorded.

## Consequences

After a failed deploy the site can serve new code on an old or half-migrated schema; watch every run and check the pending-migrations step.
