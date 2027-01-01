# 0039 – Link the provider's profile picture instead of copying it

- Status: accepted
- Date: 2027-01-01
- Source: Decided by Benjamin (ammannbe), 2027-01-01 (common contract for the Narrenhaus apps); `App\Auth\OidcAvatar`, PR "Show the SSO profile picture".

## Context

The AccountManager distributes profile pictures to Pocket ID, which sends a public URL in the OIDC `picture` claim. The app should show it in the panel.

## Decision

Only the URL is stored (`users.avatar_url`, refreshed on every OIDC sign-in and link, cleared when the claim is missing and on unlink). The browser loads the image straight from the provider (`referrerpolicy="no-referrer"`, lazy, initials on error). Only `https://` URLs on the host of `AUTH_OIDC_ISSUER` are kept; anything else is dropped.

## Alternatives considered

- Download and store the bytes locally – more storage, a server-side fetch of a provider-chosen URL, and stale copies after the person changes or removes the picture.
- Accept any URL from the claim – the provider (or a misconfigured one) could make every browser load third-party URLs.

## Consequences

A changed picture appears after the person's next SSO sign-in. If Pocket ID serves pictures from another host than the issuer, they are ignored until this rule is changed. Without a connection the initials are shown.
