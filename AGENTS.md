# AI Development Instructions

## Project

This is a Laravel recipe management application.

The app manages:
- cookbooks, shared with other users via e-mail invitations or with households, public or private
- households (groups of users that cookbooks are shared with)
- recipes, public by default and publishable individually or per cookbook; a recipe
  defaults to private when created in a private cookbook
- foods
- tags

## Decisions

* Why deliberate choices were made (and what was rejected) is recorded in `docs/decisions/` (index: `docs/decisions/README.md`).
* Read the index and the matching entry before changing behaviour that looks deliberate.
* A new non-obvious decision gets a new file there; this file keeps only the one-line rule with `(see docs/decisions/NNNN)`.

## Tech Stack

- Laravel v13
- DDEV
- MariaDB
- Filament v5
- Laravel Livewire v4
- Laravel Passport v13 (OAuth for the companion app API)
- PHPUnit
- Laravel Pint
- Larastan

## Command Rules

Use DDEV commands only:

```bash
ddev artisan
ddev composer
ddev npm
ddev <custom command>
````

After code changes, run:

```bash
ddev composer test
ddev composer pint
ddev composer phpstan
```

If any command fails, repeat the process from the beginning.

## General Rules

* Use Laravel conventions unless explicitly told otherwise.
* Prefer simple code over abstraction.
* Do not introduce new packages without asking first.
* Do not edit vendor files.
* Use Form Requests for validation in custom controllers.
* Use Policies for authorization.
* Use PHPUnit test classes in `tests/Feature`.
* Use factories for test data.
* Use Filament for main CRUD interfaces.
* Only authenticated users can access the app backend.
* Guests may only see recipes that are published.
* Recipe photos live on the private `recipes` disk and are served through an authorized route. Never move them back under `public/` (see docs/decisions/0006).

## Authentication Rules

* Use Filament authentication.
* Users should be able to sign-up themselves.
* Self-registration (`App\Filament\Auth\Register`) runs in a DB transaction, has a honeypot and a
  3 s time trap; `users:prune-unverified` (daily) deletes unverified users after 7 days.

### Optional OpenID Connect login (SSO)

* Configured in `config/login.php` (`AUTH_LOCAL_*`, `AUTH_OIDC_*`) and `config/services.php` (`oidc`:
  issuer, client id/secret). Off by default; any OIDC provider works (Laravel Socialite +
  `kovah/laravel-socialite-oidc`, JWT signature verified). `App\Auth\OidcProvider` additionally
  checks `iss`, `aud`/`azp` and `exp` (`OidcClaims`).
* `AUTH_OIDC_ENTRY_URL` (`login.oidc.entry_url`, `App\Auth\OidcEntry::url()`): optional target of the "Sign in
  with …"/"Register with …" buttons (`filament/oidc-login-button.blade.php`) instead of `/auth/oidc/redirect`, e.g. the
  AccountManager's `/services/<key>/open` (grants access to the service and syncs the provider groups, then sends the
  user to `<APP_URL>/auth/oidc/redirect`, the service's login URL there). Empty = the redirect. Linking and confirming
  in the profile and the nudge always use `/auth/oidc/redirect?link=1|confirm=1`: the intent and the password
  confirmation live in this app's session, the entry would come back as a plain login. The companion app's OAuth
  login keeps working (`url.intended` stays in this app's session).
* Routes `/auth/oidc/redirect` and `/auth/oidc/callback` (`OidcController`, intents `login`, `link`, `confirm`), matching in
  `App\Auth\OidcLogin`: by `users.oidc_sub`, otherwise by e-mail only if the provider marks it as
  verified (an unverified local account gets verified). Unknown users get an account (`AUTH_OIDC_REGISTRATION`) with a
  unique author name and no password. `AUTH_OIDC_REQUIRED_GROUP` checks the `groups` claim.
* `AUTH_LOCAL_ENABLED=false` hides the password form (`/admin/login?local=1` shows it) and allows
  password logins for admins only (emergency access). Password reset stays available for unlinked accounts.
* Registration only through the provider: `AUTH_LOCAL_REGISTRATION=false` (or `AUTH_LOCAL_ENABLED=false`) turns off the
  local sign-up (`Register::enabled()`, checked per request: the panel always routes `/admin/register`). The page then
  redirects (302) to `AUTH_OIDC_SIGNUP_URL` (`Register::signupUrl()`), otherwise to the login; submitting is refused
  (403). The login's "Register" link points to the sign-up URL (`Login::getSubheading()`/`registerAction()`), hidden
  without one; with the OIDC login enabled only the button's "No … account yet?" offers it (no duplicate).
  Existing users keep the local login (`AUTH_LOCAL_ENABLED`). Tests `LocalRegistrationSwitchTest`.
* Link banner (`AUTH_OIDC_NUDGE`, default off, needs the OIDC login): `filament/oidc-nudge.blade.php` (render hook
  `CONTENT_START`, `App\Auth\OidcNudge::shows()`) for unlinked users: «Mit :provider verknüpfen» (`OidcLabel`),
  "Link now" opens the profile's "Link …" action (`EditProfile?action=linkOidc`: password confirmation, then
  `/auth/oidc/redirect?link=1`), "Later" posts to `/auth/oidc/nudge/dismiss` (`OidcNudgeController`, auth + CSRF) and
  stores `users.oidc_nudge_dismissed_at`. `AUTH_OIDC_NUDGE_DAYS` empty/0: never again; n: again after n days.
  Tests `OidcNudgeTest`.

### Linked accounts are SSO-only (reference for Shoppinglist and Chorelist)

* A linked account (`oidc_sub` set, `User::isLinkedToOidc()`) signs in through the provider only (see docs/decisions/0019). All rules live in
  `App\Auth\OidcAccount`; `UserObserver::saving` throws if a linked account would get a password (link/unlink only
  through `OidcAccount`, the factory drops the password of `linked()` users).
* Remember-me for accounts without password: `User::getAuthPassword()` returns `''` instead of null (see docs/decisions/0022). Same in Shoppinglist, Chorelist and AccountManager. Tests `RememberLoginTest`.
* Linking (first OIDC sign-in matched by e-mail, or "Link …" in the profile) = `OidcAccount::link()`: password null,
  remember token rotated, password reset tokens deleted, the user's other sessions deleted (database session driver
  only; other drivers: they run out after `SESSION_LIFETIME`, `AuthenticateSession` skips users without password),
  then the callback signs in again with a new remember cookie. OAuth tokens/MCP grants stay (approved clients,
  revocable under "Connected AI clients"; unverified users cannot get any). The app has no passkeys/MFA/recovery codes;
  add them to `link()` if that changes.
* "Link …" in the profile first asks for the current password (accounts without one skip it): the action stores
  `oidc.password_confirmed_at`, `/auth/oidc/redirect?link=1` needs it (5 min, used once), otherwise back to the profile.
* Local login: `Login::isUserAllowedToAccessPanel()` refuses linked accounts (also with a leftover password) and
  `throwFailureValidationException()` answers "This account is connected to :provider. Sign in with :provider."
  (`OidcAccount::message()`, :provider = `OidcLabel`). Unknown addresses and wrong passwords keep Filament's
  message, the login stays rate limited (enumeration trade-off: see docs/decisions/0019).
* Password reset (`App\Filament\Auth\RequestPasswordReset`/`ResetPassword`): a linked account gets no token but the
  mail `SignInWithOidcNotice` (once per 15 min) and the page shows the same "sent" message as for any account; a
  reset link of a linked account (e.g. older than the link) is refused with the message above and its token deleted.
* Unlinking ("Unlink …", only with the OIDC login enabled) = `OidcAccount::unlink()`: needs an OIDC sign-in within
  15 min (`oidc.signed_in_at`, set by every sign-in/link/confirmation). Otherwise the action sends the user to
  `/auth/oidc/redirect?confirm=1`; the callback checks that the provider returns the same `sub` and reopens the
  form (`?action=unlinkOidc`). The form takes a new password + confirmation (`Password::default()`); unlinking sets
  it, rotates the remember token, ends the other sessions and moves mirrored households to pending
  (AccountManager driver). The provider may confirm without a prompt while the user is still signed in there.
* Profile (`App\Filament\Auth\EditProfile`, same structure as "Manage account" in the settings of Shoppinglist and
  Chorelist): section "Author" (the author name: a field of the recipe collection, shown on recipes and cookbooks,
  unique, stays editable for everybody, never taken from the provider) and section "Manage account". Local accounts:
  e-mail and password there. Linked accounts show "Connected with …" instead of the password fields, the e-mail is
  read-only (changing it needs the current password); with `ACCOUNT_MANAGER_URL` the header action "Manage account
  in “:name”" opens `AccountManagerLabel::profileUrl()` in a new tab (the portal's public address from `/api/info`
  `households_url` if known, otherwise `ACCOUNT_MANAGER_URL` + `/profile`). Header actions "Link :provider" /
  "Unlink from :provider"; signing out is in the user menu. No self-deletion (deleting users: admins, `user.deleted`).
  Admins: Authors list column "Sign-in", the author form hides the password of linked accounts.
* Existing data: migration `2026_11_13_090000_remove_local_login_from_linked_accounts` (passwords, remember tokens,
  reset tokens and sessions of linked accounts; linked users sign in again once). Unlinked accounts are untouched;
  accounts without password and without `oidc_sub` can still use "Forgot password".
* Emergency admins must stay unlinked (with `AUTH_LOCAL_ENABLED=false` they are the only password login).
  Way back (provider gone, lost provider account): `users:unlink-oidc {emails*} {--all}` unlinks without password,
  the users then use "Forgot password".
* Tests: `OidcLinkedAccountTest` (shared Socialite mock `Tests\Feature\Concerns\MocksOidcProvider`).
* Profile picture: `users.avatar_url` = the `picture` claim (`getRaw()`, the package maps no avatar), set by
  `OidcLogin::resolve()` on every sign-in/link, null when missing; `OidcAvatar::accept()` keeps only `https://` URLs
  on the host of `AUTH_OIDC_ISSUER`, max. 2048 chars; `OidcAccount::unlink()` clears it; not fillable, hidden.
  `User::avatarUrl()`/`getFilamentAvatarUrl()` (linked accounts only). Shown in the user menu, account widget and
  profile («Profilbild», read-only, link to `AccountManagerLabel::profileUrl()`) through the override
  `resources/views/vendor/filament-panels/components/avatar/user.blade.php` (no referrer, lazy, empty alt, `onerror`
  → initials). Never stored or fetched server-side; the service worker ignores cross-origin requests; no CSP is sent.
  Not on the public pages and never for other people (see docs/decisions/0039). Tests `OidcAvatarTest`.

### OIDC login button and local test

* Button label `App\Auth\OidcLabel::get()`: `AUTH_OIDC_LABEL`, otherwise the `appName` (Pocket ID's
  `APP_NAME`) from the public `<issuer>/api/application-configuration` (cached a day, a failure an hour),
  otherwise "SSO". `filament/oidc-login-button.blade.php` sits above the login and registration form
  (render hooks `AUTH_LOGIN_FORM_BEFORE`/`AUTH_REGISTER_FORM_BEFORE`; registration only with
  `AUTH_OIDC_REGISTRATION`); `AUTH_OIDC_SIGNUP_URL` (e.g. the AccountManager's `/register`) adds
  "No … account yet?". Users switch to SSO voluntarily: linking keeps the local account and its data (not its password).
* Local test: Pocket ID runs in the AccountManager DDEV project (`https://accountmanager.ddev.site:14111`,
  see its `AGENTS.md`), reached at `AUTH_OIDC_ISSUER=http://ddev-AccountManager-pocket-id:1411` through
  the shared `ddev_default` network.
  Set the `AUTH_OIDC_*` values in `.ddev/config.local.yaml` (`web_environment`), not in git.
  Tests mock Socialite (`tests/Feature/OidcLoginTest.php`).

## Households

* Concept: `~/Projekte/AccountManager/docs/KONZEPT.md` 5.6 (phase 7 "local"; phase 8 mirrors the AccountManager).
  Same design and names in Shoppinglist and Chorelist.
* `config/households.php` `driver` (`HOUSEHOLDS_DRIVER`): `local` (default) manages households here; `account-manager` mirrors
  them from the AccountManager (see below) and makes the local management read-only (`Households::isLocal()`:
  `HouseholdPolicy` forbids create/rename/delete/invite/roles/remove/leave, invitation links and pending invitations
  are refused); sharing cookbooks with households stays possible.
* Tables `households` (uuid, name, `created_by`, `account_manager_household_uuid`, `account_manager_version`, `account_manager_import_status`,
  `account_manager_shares_hash`), `household_user` (role `admin`|`member`, `joined_at`),
  `household_invitations` (like `cookbook_invitations`: token hash, role, `invited_by`, 14 days,
  `household-invitations:prune` daily) and `cookbook_household` (same grants as `cookbook_user`).
* `App\Services\Households` keeps the rules: the creator is admin; at least one admin stays (`LastHouseholdAdmin`
  on removing, demoting or leaving the last one, admin rows locked); deleting a household or removing a member only
  removes access, contents stay with their owner; a removed or leaving member's own cookbooks are no longer shared
  with the household (`Household::detachMembers()`, same in Shoppinglist/Chorelist); deleting a user (`UserObserver`) drops the memberships, hands an
  admin-less household to its longest member and deletes empty ones.
* Invitations always need consent, also for existing users (unlike cookbooks): `/household-invitations/{token}`
  (`HouseholdInvitationController`) accepts only for a logged-in user with the invited, verified address; guests go
  to login (intended URL) and the token waits in the session, verifying the address accepts it
  (`AcceptHouseholdInvitationFromSession`). Pending invitations to one's address are accepted or declined on the
  households page (`PendingHouseholdInvitations` header widget). The invite notice never tells whether an account
  exists.
* UI: `HouseholdResource` (navigation and user menu "Households", list + view page; only own households, also for
  global admins), relation managers Members (invite, change role, remove), Pending invitations (admins) and Shared
  cookbooks (read-only). Cookbooks: `HouseholdsRelationManager` "Shared with households" (users with `share` on the
  cookbook share with households they belong to, edit the grants, unshare).
* Access: every check goes through `Cookbook::grants()` / `sharesFor()` (personal membership + shares of the user's
  households, grants add up) and the query scope `Cookbook::scopeSharedWith($user, $grants)`, used by
  `Cookbook::visibleTo()`/`administeredBy()`, `Recipe::visibleTo()`, the Recipe/Cookbook resources and
  `MyCookbooksWidget`. Never query `cookbook_user` directly for access (see docs/decisions/0018). Tests: `HouseholdTest`, `HouseholdSharingTest`.

### Households from the AccountManager (`HOUSEHOLDS_DRIVER=account-manager`)

* Contract: AccountManager `docs/HOUSEHOLDS-API.md` (phase 8). Env `ACCOUNT_MANAGER_URL`, `ACCOUNT_MANAGER_SERVICE_KEY`, `ACCOUNT_MANAGER_SECRET` (one
  secret signs the webhooks and authenticates the API with HTTP Basic), `ACCOUNT_MANAGER_REPORT_SHARES`. Mirroring is active only
  with the driver and all three values (`AccountManagerHouseholds::enabled()`), otherwise the webhook returns 404. Needs the
  OIDC login (members are matched by `users.oidc_sub`) and the queue worker. Same names as Chorelist and Shoppinglist.
* `App\Households\AccountManagerClient` (`GET /api/households?sub=`, `GET /api/households/{uuid}`, `PUT …/shares`,
  `POST/GET /api/households/import`; connect 3 s, total 10 s, no redirects; every failure is `AccountManagerUnavailable`, 404 is an
  answer), `AccountManagerHouseholds` (applying snapshots), jobs `ApplyAccountManagerEvent`, `ReportAccountManagerShares`.
* Webhook `POST /api/account-manager/webhook` (`routes/api.php`, no session/CSRF, `throttle:120,1`, `Api\AccountManagerWebhookController`):
  HMAC-SHA256 over `"{timestamp}.{body}"` (raw body, `X-Account-Manager-Signature`, `X-Account-Manager-Timestamp` max. 300 s off), accepted
  once per `event_id` (`account_manager_webhook_events`, `model:prune` after 7 days), applied by the queued `ApplyAccountManagerEvent`
  (retried while the AccountManager is down). Always 204 for duplicates, stale and unknown types.
* Every event and API answer is a full snapshot: name, members by `oidc_sub` (unknown subjects →
  `household_pending_members`, attached on the first OIDC sign-in or link), roles, all other members removed.
  Webhooks apply only `version > account_manager_version`, API answers always apply, also with a lower version (see docs/decisions/0021). `household.deleted` (or 404) deletes the
  household: memberships, pending members and `cookbook_household` go with it (FK cascades), cookbooks and recipes stay
  with their owners. Events of unknown households are confirmed with `GET /api/households/{uuid}` (404: nothing is
  created). Cookbook access needs no extra step: it is resolved through the membership (`Cookbook::grants()`), so
  added/removed members gain/lose it right away. Removed members' own cookbooks are no longer shared with the household
  (`Household::detachMembers()`, like leaving a local household or unlinking the sign-in).
* `households:sync` (daily 04:15): `GET /api/households?sub=` for every user with `oidc_sub`, mirrored households nobody
  listed are checked one by one (404 deletes), then the shares are reported. The OIDC callback (sign-in and linking,
  `AccountManagerHouseholds::syncOnSignIn()`, total timeout 5 s) attaches pending memberships and syncs the user; unlinking in the
  profile moves the user's mirrored memberships back to pending. AccountManager down: the last state stays, a warning
  is logged, the sign-in works.
* Shares (optional, `ACCOUNT_MANAGER_REPORT_SHARES`): `ReportAccountManagerShares` sends the cookbooks shared with a mirrored household
  (`cookbook`, id, name; trashed ones left out) after sharing/unsharing (`CookbookHouseholdShare` created/deleted events),
  renaming, trashing or restoring a cookbook and in the daily sync; only changes (`account_manager_shares_hash`), failures ignored.
* UI (account-manager): the households list has "Manage households in “:name”" (`AccountManagerHouseholds::portalUrl()`: the
  `households_url` of the AccountManager's `/api/info`, otherwise `ACCOUNT_MANAGER_URL/households`), the columns "Not
  using the app yet" (pending members) and the AccountManager's name (`Household::accountManagerStatus()`: managed in “:name” / proposed /
  not taken over / only in this app); the view page shows the same and "Manage in “:name”". No create, rename,
  delete, invite, roles or leave.
* Name in these texts: `App\Households\AccountManagerLabel::get()`: `ACCOUNT_MANAGER_LABEL`, otherwise the `name` (its `APP_NAME`) from the
  public `ACCOUNT_MANAGER_URL/api/info` (only asked with the account-manager driver; cached a day, a failure 10 minutes), otherwise
  "Account" («Konto»). Tests: `AccountManagerLabelTest`.
* Switching from `local`: set the driver and the AccountManager values, run `households:import`: proposes the local households
  without `account_manager_household_uuid` (members with `oidc_sub` only; households without any stay local, the command warns
  about members without a linked sign-in). An admin of the AccountManager confirms; the hourly
  `households:import --check` maps confirmed ones (`account_manager_household_uuid`, name and members from the snapshot, cookbook
  shares stay; if the household is mirrored already the shares move there, grants add up, and the local one is dropped)
  and marks rejected ones (`account_manager_import_status`, they stay local and read-only). Members without a linked sign-in lose
  the household access on confirmation.
* Back to `local` (Rückbau): mirrored households become ordinary local households (management enabled again,
  `account_manager_household_uuid`/`account_manager_version` stay, pending members are ignored, households without `created_by` are fine),
  shares stay; the webhook answers 404. Switching to `account-manager` again overwrites them with the next newer snapshot.
* Deleting a user: in mirrored households the user only leaves (no hand-over, the AccountManager decides).
* Tests: `AccountManagerHouseholdTest` (fake AccountManager via `Http::fake`, signed webhooks, Socialite mock).

## Users reported to the AccountManager (`ACCOUNT_MANAGER_REPORT_USERS`)

* Contract: AccountManager `docs/SERVICE-USERS-API.md` (overview of every app's users there). Off by default; needs
  `ACCOUNT_MANAGER_URL`, `ACCOUNT_MANAGER_SERVICE_KEY`, `ACCOUNT_MANAGER_SECRET` (same HTTP Basic client
  `AccountManagerClient`: `putUsers()`, `upsertUser()`, `deleteUser()`), independent of the households/entitlements
  drivers. `App\Households\AccountManagerUsers`: `enabled()`, `payload()` (`id` as string, `email`, `name` = author
  name, `oidc_sub`, `last_login_at`, `created_at`, ISO 8601), `report()`, `sync()`.
* Single reports: the queued `ReportAccountManagerUser` (user id, after commit, 3 tries, backoff 60/300 s, failures only
  log) sends the state at run time: `POST /api/service-users` while the user exists, `DELETE /api/service-users/{id}`
  once it is soft deleted or gone. Dispatched by `UserObserver` (created = local and OIDC registration; updated on
  `email`, `oidc_sub` (link/unlink), `author_id`, `last_login_at`; deleted, forceDeleted, restored) and
  `AuthorObserver` (author name). `users.last_login_at` is set by `App\Listeners\RecordLastLogin` (event `Login`,
  discovered automatically, also remember-me; never breaks the sign-in).
* Full sync `account-manager:report-users` (daily 04:45): `PUT /api/service-users` with all non-trashed users in chunks
  of 5000, header `X-Sync-Started-At` (same for every chunk), `complete: false` except on the last chunk (the
  AccountManager removes users not seen since the sync started); no users: one empty complete request.
* `app_user.deleted` (a moderator or admin of the AccountManager deletes a reported LOCAL user; `data.user.external_id` =
  our user id as string, `email` optional; `ACCOUNT_MANAGER_REPORT_USERS` opens the webhook too): applied synchronously
  in `AccountManagerWebhookController::deleteAppUser()` (the AccountManager waits 10 s, no retries). 200
  `{"result":"deleted"}` / `{"result":"not_found"}` (unknown id; a repeated `event_id` never deletes, the event id is
  claimed first), 409 `{"result":"refused","reason":…}` (see docs/decisions/0038) in this order: `mismatch` (email given and not the user's,
  case-insensitive), `linked` (`oidc_sub`: only `user.deleted` of the person), `protected` (every admin: an unlinked admin
  is the emergency password access, so the last admin is covered too); a refused or failed event is released. Deletion
  = `UserDeletion` with `shared_content` like `user.deleted` (users in the trash are deleted for good too), no mails,
  `Log::info` with user id and event id only; `UserObserver::forceDeleted` reports the deletion, so the AccountManager
  row goes away.
* Tests: `AccountManagerUsersTest` (`Http::fake`), `AccountManagerAppUserDeletionTest`.

## Announcements from the AccountManager (`ANNOUNCEMENTS_DRIVER=account-manager`)

* Contract: AccountManager `docs/ANNOUNCEMENTS-API.md` (phase 11). `config/announcements.php`: `driver`
  (`ANNOUNCEMENTS_DRIVER`, `none` default; `local`/empty = none), `send_max_age_days` (`ANNOUNCEMENTS_SEND_MAX_AGE_DAYS`,
  7, at least 1; same name in Shoppinglist and Chorelist), `batch_size` (50),
  `batch_delay` (60 s between e-mail batches). Uses the `ACCOUNT_MANAGER_*` values, the same client
  (`AccountManagerClient::announcements()`, `reportDelivery()`) and the same webhook. `App\Announcements\Announcements::enabled()`.
* Tables: `announcements` (local copy: `account_manager_uuid`, type, title/body_html/excerpt per locale as JSON, channels,
  link, image_url, publish_at, expires_at, `remote_updated_at`, `withdrawn_at`, `push_dispatched_at`/`email_dispatched_at`),
  `announcement_reads` (user, read_at, dismissed_at), `announcement_deliveries` (announcement, user, channel, status;
  unique), `push_subscriptions` (package table) and `users.announcement_emails` (`all` | `maintenance` (default) | `none`, same
  setting as Shoppinglist and Chorelist; migrated from the former two toggles: news on → all, both off → none).
* Sync `AccountManagerAnnouncements::sync()` (command `account-manager:sync-announcements`, every 15 min; `--full` daily
  04:50; webhook `announcements.changed` → queued `SyncAccountManagerAnnouncements`, once per `event_id`): `since` = the
  stored `server_time` (cache `announcements:server_time`, missing = full), upsert by uuid (same `updated_at`: nothing
  written), `deleted` and copies missing in a full list get `withdrawn_at` (hidden, never deleted; see docs/decisions/0024). Invalid items are skipped, unknown types count as `info`, unknown channels dropped,
  links/images only http(s). A cache lock serializes the runs. AccountManager down: the last state stays.
* Visibility (`Announcement::scopeVisibleTo($user, $channel)`): not withdrawn, published, not expired, the channel;
  users registered after `publish_at` only see `maintenance`. Texts in the app locale, otherwise the other one;
  `body_html` is used as is (sanitized by the AccountManager).
* `in_app`: bell (`filament/announcement-bell`, render hook `USER_MENU_BEFORE`, badge = unread) opens the page
  `App\Filament\Pages\News` (`/admin/news`, no navigation entry), which marks everything read on open and highlights
  what was unread. `banner`: `filament/announcement-banner` (render hook `CONTENT_START`, same pattern as the OIDC
  nudge): the newest not closed one, "Close" posts to `/announcements/{id}/dismiss` (`dismissed_at`, also `read_at`).
* Push and e-mail (`AnnouncementSender`, after every sync): per announcement and channel claimed once
  (`*_dispatched_at`, atomic update), only within `send_max_age_days` after `publish_at`, then `SendAnnouncementBatch` jobs of `batch_size` users. Each batch re-checks the consent, skips
  withdrawn/expired announcements and inserts the user into `announcement_deliveries` before sending (never twice,
  also with overlapping runs or retries), then reports `POST /api/announcements/{uuid}/deliveries` with the counts of
  its users from that table (`batch` = `{channel}-{first id}-{last id}`, a retry replaces the numbers; failures only log).
  Push without VAPID keys is not claimed (goes out once configured, within the window).
* Push: `laravel-notification-channels/webpush` like Chorelist (`VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, `VAPID_SUBJECT`,
  create them with `php artisan webpush:vapid`). Consent = a push subscription of the browser: profile section "News and
  notifications" → "Push notifications on this device" (`filament/push-toggle`, Alpine inline) registers
  the service worker `/sw.js` (see "Offline reading"; it imports the push handlers of `public/push-sw.js`) and `POST/DELETE /push-subscriptions` (`PushSubscriptionController`,
  known push services only). `AnnouncementPush` (title + excerpt in the user's locale, opens News) goes through the
  `WebPushChannel` directly (its reports give the counts; expired subscriptions are deleted by the package).
* E-mail (`AnnouncementMail`, user's locale): verified addresses with "News by e-mail" `all`, maintenance notices also
  `maintenance` (`Announcements::emailSettingsFor()`). Select in the profile (All news / Only maintenance notices /
  None). Signed unsubscribe link + `List-Unsubscribe`/`List-Unsubscribe-Post` (`/announcements/unsubscribe/{user}`:
  GET shows a confirmation, POST sets `none`, which also stops maintenance notices; also one-click without CSRF).
* Tests: `AccountManagerAnnouncementsTest` (`Http::fake`, signed webhooks, `Mail::fake`, mocked `WebPushChannel`),
  `AnnouncementEmailSettingMigrationTest` (no wrapping transaction: schema changes commit on MariaDB).

## Entitlements from the AccountManager

* Contract: AccountManager `docs/ENTITLEMENTS-API.md` (phase 6a), concept 5.3/6. Same design and names in Shoppinglist and
  Chorelist. `config/entitlements.php`: `driver` (`ENTITLEMENTS_DRIVER`, `local` default) and `admin_source`
  (`AUTH_ADMIN_SOURCE`, `local` default); uses the `ACCOUNT_MANAGER_*` values of `config/households.php`, the same client
  (`AccountManagerClient::entitlements()`, `GET /api/entitlements/{sub}`, 404 = no access) and the same webhook.
* `App\Entitlements\Entitlements` (static): `has($user, 'key')`, `features()`, `isAdmin()`, `status()`, `allowsAccess()`.
  Local driver: every user has access and `entitlements.local.features` (`ENTITLEMENTS_LOCAL_FEATURES`, comma separated,
  empty here). AI features: `recipes.ai` for linked users with the account-manager driver, otherwise `users.ai_enabled`
  (`RecipeAssistant::featureEnabled()`; the toggle in the user section is disabled for those linked users). Account-manager driver: linked users (`oidc_sub`) get the stored snapshot (features only while
  `active`); never synced = access but no features; users without a linked sign-in keep the local behaviour.
* Admin rights: always `$user->isAdmin()` / `User::query()->admins()`, never `users.admin` directly (policies, resources,
  widgets, import, mails; see docs/decisions/0020). `AUTH_ADMIN_SOURCE=account-manager`: linked users are admins only with `admin: true` in an
  active snapshot (the local flag of linked users is ignored and read-only in the author form), unlinked admins
  (emergency admins) stay admins.
* Storage: `user_entitlements` (user_id unique, status, admin, features JSON, version, synced_at; model `UserEntitlement`,
  `User::entitlement()`), dropped when `oidc_sub` changes (`UserObserver::updated`, versions count per subject).
  `App\Entitlements\AccountManagerEntitlements`: webhooks apply only `version > stored`, API answers always apply, also with a lower version (see docs/decisions/0021); 404 sets
  `none` and keeps the version. `entitlements.changed` for unknown subjects is ignored (204): the OIDC callback fetches the
  snapshot (`syncOnSignIn()`, total timeout 5 s, failures keep the last state and only log) and `entitlements:sync`
  (daily 04:30) fetches it for every linked user (a failure stops the run, the state stays). Snapshots are stored when
  the driver or the admin source is `account-manager` and the AccountManager is configured (`Entitlements::syncEnabled()`).
* Webhook `POST /api/account-manager/webhook` (`AccountManagerWebhookController`): open when households are mirrored,
  entitlements are synced, announcements are mirrored or users are reported, otherwise 404. Same signature check and `event_id` idempotency; `entitlements.changed` is applied
  right away in one transaction with the event row (`service` must be ours, otherwise 422; unknown statuses count as
  `none`), `user.deleted` by the queued `DeleteAccountManagerUser`, household events as before, unknown types 204.
* Access (driver account-manager): `EnsureEntitlementAccess` (web group, panel middleware, API and MCP routes) signs out a
  linked user whose status is `suspended`, `requested` or `none` and redirects to the login with `?access=suspended|disabled`
  (`Login::mount()` shows «Dein Zugang zu :app ist gesperrt.» / «… ist nicht freigeschaltet.»); API/MCP get 403 JSON with the
  message. The OIDC callback refuses blocked users after the sync. Passport tokens stay (access returns with the status).
* `user.deleted` = `App\Services\UserDeletion` (also for soft-deleted users and trashed authors): the user's cookbooks with all their recipes
  and their recipes without cookbook are force deleted (photos go with
  `RecipeObserver`), recipes they added to other users' cookbooks move to that cookbook's author, memberships go
  (`UserObserver`, `Households::forget()`), OAuth tokens/codes/clients, MCP grants, sessions (database driver), drafts
  and import photos; then the user and the author are force deleted. AI usage rows stay without user. Applied whenever the
  webhook is open (also with only mirrored households). Removing the access is no deletion (`status: none`).
* Shared cookbooks of a deleted user (see docs/decisions/0028): mode per deletion (`UserDeletion::delete($user, $mode)`, `UserDeletion::mode()`):
  a valid choice of the deleting admin wins, i.e. the optional `shared_content` (`transfer`|`delete`) of `user.deleted`
  (controller → `DeleteAccountManagerUser::$sharedContent` → `AccountManagerEntitlements::handleDeleted()`; missing,
  unknown or non-string values = no choice, never an error) or the radio of «Konto endgültig löschen» (below);
  otherwise `USER_DELETION_SHARED_HANDOVER` (`config/users.php` `deletion.shared_cookbooks`, env only;
  `UserDeletion::transfersSharedCookbooks()`). `delete` (default, any other value too): deleted with the other
  cookbooks as above. `transfer`: a live cookbook somebody else has access to (a member in
  `cookbook_user` or a member of a household in `cookbook_household`, with at least one grant, not trashed, with an
  author) goes to `UserDeletion::heir()`: highest grant (admin > delete > update > create > read, shares add up), then
  personal membership before household access (like Shoppinglist: shared by e-mail first), then the longest access
  (membership `created_at`; household: the later of share `created_at` and `joined_at`), then the lowest user id. The new
  owner's `cookbook_user` row goes (the owner holds every grant), other members, household shares, pending invitations,
  `is_public` and photos stay, the user's recipes in it (also trashed) move to the new owner, a name the new owner
  already uses gets " (2)" … Public alone is no access: public cookbooks without such a member, trashed cookbooks and
  private ones are deleted.
* Admin deletion (author page, `EditAuthor`): «In den Papierkorb» (`DeleteAction`, label "Move to trash") only soft
  deletes the author and their recipes (restorable, the user account stays); switching off "Has user account" soft
  deletes the user (`UserObserver::deleting`). Neither calls `UserDeletion`. «Konto endgültig löschen»
  (`Authors\DeleteAccountAction`, admins only, not for the own account, also for trashed authors/users, found by
  `User::withTrashed()->where('author_id')`) calls `UserDeletion::delete()` with the radio «Geteilte Kochbücher:
  Übergeben | Löschen» (default = the setting); the dialog lists the counts per mode from `UserDeletion::summary()`
  (cookbooks/recipes deleted or handed over, the user's recipes in others' cookbooks moved, what always goes, for
  linked users that the provider account stays) and redirects to the authors list. `ForceDeleteAction` is only shown
  for authors without user (`users.author_id` restricts the delete).
* Tests: `AccountManagerEntitlementsTest` (fake AccountManager via `Http::fake`, signed webhooks, Socialite mock;
  `shared_content` before the setting), `UserDeletionTest` (both modes, choice before setting, summary, ranking, names,
  API/MCP after the hand-over), `AuthorAccountDeletionTest` (dialog, both choices, trash stays soft, visibility).

## Companion App API (Shoppinglist)

JSON API for the companion app "Shoppinglist", secured with Laravel Passport
(OAuth 2 authorization code grant, confidential client).

* Routes: `routes/api.php`, guard `auth:api`, `throttle:120,1`. Code in
  `app/Http/Controllers/Api`, `app/Http/Requests/Api`, `app/Services/Api`.
* `GET /api/user`, `GET /api/foods` (with `season_months` / `storage_months`, empty arrays
  without data), `GET /api/vocabulary` (category and unit names, complexities),
  `POST /api/recipes/search` (`food_ids` and/or `query`: part of the name, min. 2 characters,
  names starting with it first, `%`/`_` literal; optional `season_month` 1–12: after `matched_foods_count`,
  recipes with more in-season foods rank first), `GET /api/recipes/{id}?servings=`,
  `POST /api/recipe-drafts`, `GET /api/recipe-drafts/{uuid}`.
* Visibility always goes through `Recipe::visibleTo()` / `RecipePolicy` (invisible → 404).
  Photos are never exposed.
* Ingredient text and scaling mirror the recipe page (`recipes/show.blade.php`, `recipeServings`
  in `app.js`); alternatives (`ingredient_id`) are returned as `alternatives` of their parent.
* Servings fields (search and detail, additive): `servings`, `serving_type` and `servings_unit` (both the unit's
  German label for the servings, or the legacy text of a recipe without unit), `servings_unit_key` (`App\Enums\ServingUnit`
  key or null; the list with labels, kind and scaling is `GET /api/vocabulary` `serving_units`, MCP `list-vocabulary`),
  `servings_kind` (`portions`|`batch`|`yield`) and `portions_per_batch` (portions one unit feeds, batch only, else null).
  `?servings=` keeps scaling by wanted ÷ `servings` for every kind; for batch recipes a consumer asks for whole
  units, e.g. `ceil(persons / portions_per_batch)` trays; `yield` recipes (46 Stück, 4 Gläser) are never scaled by
  persons, a consumer asks for a multiple (`servings × n`) or keeps them unscaled (see "Servings"). Consumers must
  treat unknown kinds like `batch` (Shoppinglist as of 2026-12-23 drops unknown values in `RecipeServings::info()` and falls
  back to its own type rules, so `yield` breaks nothing there but needs support to take effect).
  Times (search and detail, additive): `prep_minutes`, `cook_minutes`, `wait_minutes`, `total_minutes` (see "Times").
  Each ingredient has `converted` (`{amount, amount_max, unit}` in g/kg or ml/dl/l, scaled, see
  "Unit conversion"), null without amount or conversion data.
* The API never creates recipes, foods, units etc. directly (see docs/decisions/0008). `POST /api/recipe-drafts` takes a
  recipe in the import JSON format (`RecipeJsonValidator`, no photos), stores it as `RecipeDraft`
  (own user, expires after 24 h, pruned daily by `recipe-drafts:prune`) and returns the URL
  `/admin/import-recipe?draft=<uuid>`. The import wizard loads the draft and starts at "Resolve",
  where the user picks cookbook and visibility and matches unknown values. The import stores the
  recipe on the draft (`recipe_id`, nullable FK `nullOnDelete`, and `imported_at`, set once by
  `RecipeDraft::markImported()`); an imported draft is kept `KEEP_IMPORTED_DAYS` (30) after the import
  (`RecipeDraft::prune()`, also used by `POST`), cannot be imported again (opening its URL redirects
  to the recipe's edit page with a notice). `GET /api/recipe-drafts/{uuid}` (own drafts only, others,
  unknown and pruned ones 404) returns `{id, status: pending|imported|expired, expires_at, imported_at,
  recipe: {id, name, url} | null}` (`recipe` like the search's summary, null while pending or when the
  recipe is gone or no longer visible): Shoppinglist links its planned recipe to the imported one.
  Tests: `ApiRecipeDraftTest`, `ImportRecipePageTest`.
* OAuth: `GET /oauth/authorize` (guests log in via Filament first, unverified users are sent to
  e-mail verification), `POST /oauth/token` (`authorization_code`, `refresh_token`).
  Scope `recipes` is optional. Access tokens live 1 hour, refresh tokens 90 days. The approval
  screen (`resources/views/passport/authorize.blade.php`) is skipped while the user still has a
  valid access token for the client.
* Trusted clients (`PASSPORT_TRUSTED_CLIENTS`, comma separated client IDs, `App\Models\OAuthClient`):
  own companion apps skip the approval screen for verified users. Their guests always get the
  login form, never the OIDC provider directly, and the password form is shown even with
  `AUTH_LOCAL_ENABLED=false` or the OIDC login enabled (`Login::connectsCompanionApp()`, from the
  intended `/oauth/authorize` URL; see docs/decisions/0023). Linked accounts still sign in through the provider only.
* Create the client once per Shoppinglist installation and give its ID and secret to Shoppinglist
  (the secret is shown only once):

```bash
ddev artisan passport:client --name=Shoppinglist --redirect_uri=https://<shoppinglist-host>/recipes/callback -n
# production: php artisan passport:client --name=Shoppinglist --redirect_uri=https://<shoppinglist-host>/recipes/callback -n
```

* Deployment: run `php artisan migrate --force` (oauth_* tables), then create the keys once with
  `php artisan passport:keys` (stored in `storage/oauth-*.key`, git-ignored, must persist across
  deployments) or set `PASSPORT_PRIVATE_KEY` / `PASSPORT_PUBLIC_KEY` in the environment.
  Never commit the keys. Rotating the keys invalidates all issued tokens.

## AI features (OpenAI)

* `config/services.php` `openai` (`OPENAI_API_KEY`, `OPENAI_MODEL`, `OPENAI_REASONING_EFFORT`,
  `OPENAI_IMAGE_MODEL`, `OPENAI_IMAGE_QUALITY`, `OPENAI_IMAGE_INPUT_FIDELITY` (edits, empty = not sent),
  `OPENAI_IMAGE_SOURCE`, `OPENAI_HOURLY_LIMIT` default 20). Without a key the
  AI features are hidden. One global key; `App\Ai\OpenAiClient` (Responses API with strict JSON schema
  + Images API via `Http`, no SDK, same as Shoppinglist) logs the token usage per request (see docs/decisions/0012).
* Access: `App\Ai\RecipeAssistant::allows()`: verified users with the AI features: `users.ai_enabled` (default on,
  admins switch it off in the Author resource's user section), with `ENTITLEMENTS_DRIVER=account-manager` for linked
  users the feature `recipes.ai` (`RecipeAssistant::FEATURE`) from the AccountManager instead. Every request (recipe or photo) counts
  against `ai:<user id>` per hour.
* Import wizard (`ImportRecipe`): 1. "Read recipe": photo/PDF (max. 10 MB) and/or text or web address,
  collapsible "Paste recipe JSON" (exports; the only input without AI rights), cookbook
  and visibility. "Next" lets `RecipeAssistant::recipe()` (prompt of `ImportPromptBuilder` +
  `RecipeJsonSchema::aiSchema()`) write the JSON, only when the inputs changed (`aiInput` hash), and parses it;
  errors appear at the text field. A web address is read by `App\Ai\RecipePage` (schema.org Recipe JSON-LD +
  visible text, public hosts only, redirects checked again against private/reserved IPs, max. 3 MB).
  2. "Resolve" (also optional photos, offered while the JSON has fewer than `MAX_PHOTOS`: an upload and/or "Generate
  photo with AI" (`RecipeAssistant::dishPhoto()`, waits in `import-photos/{user id}/` on the private `local` disk, shown
  as a plain preview through `/import-photos/{filename}` (auth, own files only, `RecipePhotos::importPath()`) with
  "Remove AI photo", pruned after a day by `recipe-drafts:prune`), both added after the import through `RecipePhotos`
  (AI photo marked like below, a failure only warns)), 3. "Confirm". Drafts start at
  "Resolve" with cookbook and visibility there. The manual way
  (prompt for an external AI chat) is gone (see docs/decisions/0012). The recipe edit page has "Create photo with AI" (`RecipeAssistant::image()`,
  also MCP `generate-recipe-photo`). Generated photos are stored like
  uploads with `ai_mark` `generated` and the source `OPENAI_IMAGE_SOURCE` (default "ChatGPT (OpenAI)").
* "Enhance with AI" (item action of the photo repeater on the edit page, only with `allows()` + update rights, not for
  trashed recipes): `RecipeAssistant::enhance()` sends the stored photo (JPEG/PNG/WebP) to `/images/edits` (multipart,
  `OPENAI_IMAGE_MODEL`, `size=auto`, JPEG `b64_json` answer) with the instruction (max. 500 characters, prefilled with
  `DEFAULT_ENHANCE_INSTRUCTION`, a translation key: «Licht, Farben, Schärfe und Bildgeometrie verbessern, ohne das Gericht
  zu verändern.»; empty = its English text). The result is an additional photo marked `enhanced` (a copy of a
  `generated` photo stays `generated`, `OPENAI_IMAGE_SOURCE`), the original stays; feature `image_edit`.
* Photo guard (see docs/decisions/0026; `RecipeAssistant::guard()`, before every image request of `dishPhoto()`/`image()`/`enhance()`, so
  wizard, edit page and MCP): a strict-schema Responses request (feature `photo_check`, no image) classifies
  `depicts_food`, `safe`, `request_on_topic`; enhancing also sends the photo. User values (dish name, foods,
  instruction) go as JSON between `<<<DATA`/`DATA>>>` (`JSON_HEX_TAG`), never into the instructions, which tell the
  checker to treat data and text in the photo as content. Only explicit `true` for all three passes; refusals
  (`REFUSED_*`, unsafe first) and a failed/unreadable check (`CHECK_FAILED`) send no image request. Real dish names
  that sound suggestive ("Sex on the Beach", "Nonnenfürzle") are allowed by the prompt. Image prompts quote user text
  as JSON strings after `clean()` (control/format characters and line breaks to spaces, length limits) and put the
  fixed rules last. One action counts once against the hourly limit (`begin()`), also when refused; every request
  is recorded (`request()`). Tests fake both endpoints (`Http::fake`), never the real API.
* AI mark of photos (`App\Enums\PhotoAiMark`): exactly one of `original`, `enhanced` (a real photo an AI improved),
  `generated`; stored as `ai_mark` in the photo JSON with `is_ai_generated` derived from it (older rows/clients:
  `PhotoAiMark::fromArray()` falls back to `is_ai_generated`). Edit form: button group «Original | KI optimiert | KI
  generiert» (`ToggleButtons`), captions show one label (`Document::aiLabel()`). Import JSON, export and MCP
  `add-recipe-photo` use `ai_mark`; a contradicting `is_ai_generated` is refused (`AgreesWithAiMark`). Photos enhanced
  before the mark existed stay `generated` (see docs/decisions/0027).
* Photos: `App\Services\RecipePhotos` (content-based MIME check JPEG/PNG/WebP/GIF via finfo, base64 data URIs,
  appending to `photos` under a row lock, the file is removed if saving fails) is shared by the JSON import, MCP and
  AI photos. MCP and AI photos (`add-recipe-photo`, `generate-recipe-photo`, "Create photo with AI", "Enhance with AI")
  stop at `RecipeJsonSchema::MAX_PHOTOS` (10, like the JSON import; checked before downloading or the AI request).
  Downloads go through `App\Services\PublicHttp` (see docs/decisions/0016; also `RecipePage` and `ImageDownloader`): public http(s) hosts only
  (`isPublicIp()`: no private/reserved/CGNAT/benchmark/6to4/NAT64 ranges, IPv4-mapped IPv6 judged by its IPv4), no
  port/user, redirects checked again, cURL pinned to all checked IPs (CURLOPT_RESOLVE, IPv4 first), total timeout,
  `Accept-Encoding: identity` without decoding (no gzip bombs), transfer aborted above the size limit (Content-Length
  via `on_headers`, received bytes via `progress`); every transport error becomes `PublicUrlException`. Never add
  `stream` (Guzzle's stream handler rejects the `curl` option). Limits: base64 5 MB
  (`RecipeJsonSchema::MAX_PHOTO_BYTES`, travels inside the JSON payload), MCP URL downloads 10 MB
  (`RecipePhotos::MAX_DOWNLOAD_BYTES`, like the wizard upload), JSON import URLs 5 MB.
* Swiss spelling (see docs/decisions/0015): `RECIPE_SPELLING` (`config/app.php` `recipe_spelling`, default `de_CH`, any other value such as
  `de_DE` disables it). `App\Services\SwissSpelling`: rule 9 of the import prompt, the MCP server instructions and
  the create/update tool descriptions ask for "ss" instead of "ß"; as safety net "ß" becomes "ss" in the AI import
  result (`RecipeAssistant::recipe()`), in pasted JSON and drafts (`ImportRecipe::parse()`, the textarea keeps its
  text) and in `create-recipe` (recipe texts except photos, author and web addresses, `create`/`map`/`conversions`
  names) and `update-recipe` (name, serving type, steps, tags). Independent of the setting, `RelationResolver` compares
  names with "ß" folded into "ss" (case-insensitive), so "Weißwein" matches "Weisswein" exactly.
* Usage: `RecipeAssistant` records every request in `ai_usages` (user, feature `recipe`/`image`/`image_edit`/
  `photo_check`/`conversion`, model, input/output tokens, images) from the API's `usage`: basis for billing by usage (later through the
  AccountManager) and the dashboard (`AiUsageWidget` lists the requests per feature, `AiUsage::featureLabel()`).
* Tests: `phpunit.xml` forces an empty `OPENAI_API_KEY`; tests set a fake key and `Http::fake()`
  (`tests/Feature/AiRecipeTest.php`); `fakeDns()` in `TestCase` replaces DNS for `PublicHttp`. `PublicHttpTest` also runs
  the real cURL handler against `tests/fixtures/public-http-server.php` (`php -S` on loopback, a test subclass overrides
  `allows()`/`allowsPort()`/`addresses()`; production has no switch for it).

## MCP server (AI clients)

* `laravel/mcp`, `routes/ai.php`: `POST /mcp` (`App\Mcp\Servers\RecipesServer`, middleware `auth:api`,
  `EnsureMcpGrant`, `throttle:120,1`) and `Mcp::oauthRoutes()` (OAuth discovery under `/.well-known/*`, public
  dynamic client registration `POST /oauth/register`, throttled 10/min). Clients: Claude Code, Codex, OpenClaw,
  Claude Desktop … (remote MCP over HTTP + OAuth, no plugin). Public clients with PKCE, scope `mcp:use`
  (registered in `AppServiceProvider` next to `recipes`, otherwise our `tokensCan()` would drop it).
* Permissions (see docs/decisions/0013): laravel/mcp knows only the one scope, so the approval screen (`passport/authorize.blade.php`,
  MCP clients detected by the `mcp:use` scope) shows checkboxes (`App\Mcp\McpPermission`: read, create,
  update, delete) and posts to `POST /oauth/authorize/mcp` (`McpAuthorizationController`): stores
  `mcp_grants` (user + OAuth client + permissions, `last_used_at`) and then calls Passport's approval.
  `EnsureMcpGrant` refuses tokens without `mcp:use` or without grant; `DenyMcpTokens` keeps AI client tokens
  off the JSON API. Tools extend `App\Mcp\Tools\RecipeTool` (`shouldRegister()` = grant has the permission);
  the user's own rights still apply (`visibleTo()`, `RecipePolicy`).
* Tools: `search-recipes`, `get-recipe`, `list-vocabulary`, `find-similar` (read: type + names → exact match,
  similar entries visible to the user or none, `RelationResolver::existing()`/`suggest()`), `get-recipe-format`,
  `create-recipe` (create: import JSON without photos; unknown values, also tags/attributes, stop with a draft
  link to the import wizard and their `suggestions` unless listed in `create` (agreed new names, requests for
  non-admins, admins are mailed) or `map` (`{"Rüebli": "Karotte"}`, existing entry by name); the deprecated
  `create_missing` only creates values without suggestions; optional `conversions` (`{"Food": {measure,
  density, piece_weights: {"Stück": 60}, season_months: [5, 6], storage_months: [1]}}`, all optional,
  `FoodConversions::validate()`, explained in `get-recipe-format` too) only for foods it creates; `on_duplicate`: `rename` (default, saves "Name (2)" …, answers `renamed` + `original_name`) or
  `error` (names the conflict, also when it is in the trash); never force deletes), `update-recipe`
  (update: fields, Markdown steps, existing tags; ingredients only in the app), `add-recipe-photo` (update +
  `RecipePolicy` update: `url` (public, max. 10 MB) or `data` (base64 data URI, max. 5 MB), optional `source`,
  `ai_mark`, deprecated `is_ai_generated`; appended to the photos), `generate-recipe-photo` (update, only listed with
  `RecipeAssistant::allows()`: `RecipeAssistant::image()`, hourly limit, returns the stored photo), `delete-recipe`
  (delete: soft delete).
* Page "Connected AI clients" (`App\Filament\Pages\ConnectedAiClients`, every user): connection guide
  per client, own grants with permissions (editable), last use, revoke (revokes the client's access and
  refresh tokens of the user and deletes the grant).
* Tests: `tests/Feature/McpServerTest.php` (`Passport::actingAs($user, ['mcp:use'], 'api', $client)` +
  `RecipesServer::tool()`).

## Dashboard

* Widgets in `app/Filament/Widgets` (discovered; Filament's info widget removed): `QuickStartWidget`
  (import/AI, new recipe, season calendar, AI clients), `RecentRecipesWidget` (own recipes, last changed),
  `SeasonWidget` (foods of the month used in recipes + visible seasonal recipes, own first),
  `MyCookbooksWidget` (own or member, recipe count). Admins only: `AdminOverviewWidget` (open requests with
  link to the filtered list, used foods without conversion/season data, users, AI requests and tokens this
  month, connected AI clients) and `AiUsageWidget` (per user this month). Tests: `DashboardTest`.

## Lookup Requests and Import Decisions

* Foods, units, ingredient attributes and tags use `Requestable` (`requested_by`, `requested_at`):
  non-admins create them in the import wizard as requests (`LookupType::createsRequest()`, see docs/decisions/0009), usable
  in their recipe right away. Choosing "create" in the wizard shows the name (prefilled, editable; a name
  that already exists selects that entry instead) and for foods the ingredient attributes (tags, written into the JSON
  of every ingredient with that food; unknown ones then need a decision like other values), collapsible conversion fields (measure,
  density, piece weights) and season fields (`season_months`, `storage_months`, like `FoodForm`; state under
  `conversion`, `App\Services\FoodConversions`, months 1–12 distinct, checked again on import) with "Estimate
  conversions and season with AI" (`RecipeAssistant::conversions()`, one request for all new foods, strict
  schema incl. Swiss fresh/storage months, empty without Swiss season; months the user ticked are kept). The name is
  checked again on "Next"; a name given twice is created once (the first one's data wins), and data for an entry that
  already exists (also trashed or another user's request) is not stored: the wizard warns after the import, MCP lists
  it in `conversions_ignored`, the summary lists such names under "Existing entries used". Too long names stay creatable
  and show the error until shortened;
  admins see them in the Food resource when approving. Option lists, the import prompt, the API and the admin resources use
  `visibleTo($user)` (approved + own requests, admins all); recipes using a request show it to
  everyone. Requesting a name someone else requested reuses that entry (unique name index).
* Admins approve requests or merge them into an existing entry (`LookupRequests` table actions,
  `LookupMerger`: repoints ingredients and pivot rows, then deletes the source). The resources show
  the number of open requests as navigation badge. Every admin gets a mail (`LookupRequestedMail`,
  in their locale) when an import created requests. The wizard and `create-recipe` create new lookups
  and the recipe in one transaction and mail only after it: a failed import leaves no requests.
* An empty selection in the resolve step means "do not import" (no "Omit" toggle, no validation error; "Create … instead"
  sits below the selection): units, attributes and tags are dropped; an omitted food drops its
  ingredient (with alternatives) and a group left empty. Units and attributes only used on omitted
  ingredients need no decision (`isObsolete()` in the wizard, `isUsed()` in `RecipeImporter`).
  Categories, cookbooks and authors cannot be omitted; at least one ingredient must remain.

## Recipe names and trash

* Names are unique per cookbook, trashed recipes included (see docs/decisions/0014) (unique index `name` + `cookbook_id`); without
  cookbook per author, which only `App\Services\RecipeNames` checks (MariaDB lets NULLs repeat):
  `findDuplicate()`, `availableName()` ("Name (2)", "(3)" … within 100 chars), `rule()`.
  `RecipeImporter` checks the effective cookbook (explicit choice, else the JSON's) and author.
* Import wizard: "Resolve" starts with the editable name (filled from the JSON, kept when going back and
  forth) and checks it live against the chosen cookbook; a conflict shows a callout with "Use …" and, for
  a recipe in the trash the user may change (policy), "Delete permanently" / "Rename". The importer's
  own check stays as safety net.
* Recipe list: tabs "All" / "Trash" (no `TrashedFilter`), row actions Delete, Restore, "Restore under
  another name" and Force delete (`RecipeTrashActions`, also on the edit page), bulk actions per record
  authorized. Trashed recipes are read-only on the edit page.
* `RecipeObserver`: deleting trashes ingredients and groups with the recipe's timestamp and keeps their
  positions, restoring brings them back and is refused while a live recipe has the name; force deleting
  leaves rows to the FK cascades and deletes the photo directory `{id}/` on the `recipes` disk.
  Tests: `RecipeTrashTest`, `RecipeImportDuplicatesTest`.

## Seasons

* `foods.season_months` (fresh Swiss harvest, open field or unheated greenhouse) and
  `foods.storage_months` (Swiss storage only, not "in season"): JSON lists of months 1–12, null
  without data. `Food` normalizes them to sorted integers (needed for `JSON_CONTAINS`).
* Data: `database/data/food-seasons.php` (name => [fresh, storage]). `ddev artisan foods:seasons
  {--dry-run} {--force}` assigns it to foods with exactly matching names (case-insensitive,
  whitespace-normalized); months already set are kept without `--force`. It lists data names
  without a food and foods that only contain a data name ("Rüebli, gerieben") for manual
  assignment in the Food resource. A data migration ran it once.
* "In season" means fresh months only, current month in `Europe/Zurich` (`App\Services\Season`).
  `Recipe::scopeInSeason()`: at least one food in season and at least half of the foods with
  season data. Used by the index chip "Seasonal" (`seasonal=1`, combined with the other
  filters). `/season?month=` is the season calendar (year table of all foods with season data,
  foods of the chosen month first, its fresh cells dark green; linked from Shoppinglist's week
  planner); the recipe page names the foods in season ("In season: …").

## Unit conversion

* `units.measure` (`App\Enums\Measure`: mass/volume) + `units.base_amount` (g or ml per unit; EL 15 ml,
  TL 5 ml, Tasse 2 dl, Cup 2.4 dl). Units without measure are pieces (Stück, Bund, …) or vague amounts
  (Prise, Messerspitze, nach Belieben) and only convert through `food_unit_weights` (grams per piece unit
  per food). `foods.measure` is the fixed measure a food's amounts are converted to (empty: the unit's
  own), `foods.density` (g/ml) converts between mass and volume. Admins edit them in the Unit and Food
  resources; `LookupMerger` moves piece weights along.
* `App\Services\UnitConverter`: `factor()` (g/ml per unit), `changes()` (other measure or a non-metric
  unit), `volumeFactor()` (ml per unit, mass and piece weights through the density), `display()` (g < 1000 ≤ kg;
  ml < 100 ≤ dl < 1000 ≤ l; g/ml whole from 10, else 1 decimal). The API's `converted` uses `factor()` + `display()` only.
* Recipe page display modes (select `data-convert-units`, remembered in `localStorage` `recipeUnitMode`, default
  "Original"): Original; Metric (g/kg or ml/dl/l by `factor()`, the former "Convert"); Volume (ml/dl/l by
  `volumeFactor()`, units already in ml/dl/l stay); "Cups/EL/TL" and "Cups (US)" (`cupSystems()`: units `Tasse`
  or `Cup` + `Esslöffel` + `Teelöffel` by name, approved with volume; size and names from the units table, a
  mode without its units is not offered). `cups()` (mirrored by `cupAmount()` in `app.js`) picks the cup from ¼ cup,
  otherwise the tablespoon from 1, otherwise the teaspoon (by the larger amount of a range) and rounds to the
  nearest whole + fraction (cups ¼ ⅓ ½ ⅔ ¾, spoons ⅛ ¼ ½ ¾); an amount rounding to 0 (a drop) stays as entered.
* `pageConversion()` per ingredient (`metric` = `factor()`, `metric_changes`, `volume`, `volume_changes`; null
  without amount, for pieces without weight and vague amounts: they always stay) and `pageModes()` (the modes
  that change at least one ingredient; the select only shows with more than "Original") feed `recipeServings`
  in `app.js`, which multiplies with the servings (`convertedAmount()` mirrors `display()`). Converted rows
  show the original amount in brackets (not when it reads the same), rows the chosen mode cannot convert (no
  density/piece weight) stay with "(not convertible)", and a warning like the servings one.
* Import (`RecipeImporter`, so wizard, MCP and drafts): amounts of kg, l or dl needing more than two decimals move to
  the next smaller approved metric unit where they fit (`UnitConverter::precise()`: 1/8 l = 0.125 l becomes 1.25 dl);
  the import prompt asks for the same.
* Data: `database/data/food-conversions.php` (units by name, foods by name: measure, density, piece
  weights). `ddev artisan foods:conversions {--dry-run} {--force}` assigns it to exactly matching names:
  without `--force` every empty field (measure, density, base amount, piece weight) is filled on its own and
  fields already set to another value are kept (listed as "kept (is …)", also where the data has no density);
  `--force` overwrites them (a data density of null clears it). It lists data names without a match. Data
  migrations run it on deploy (`2026_11_07_090100_assign_food_conversions`,
  `2026_11_15_090000_fill_missing_food_conversions`); add another one when the data grows. The data covers
  the foods used in recipes: densities measured loosely in a spoon/cup, null where a volume makes no sense
  (whole meat, sausages, bread, whole fruit/vegetables, salads, dough, chocolate bars). Foods whose units
  mean different things (Kaffee, Gemüsebouillon: liquid or powder) are left out on purpose (see docs/decisions/0017).

## Servings

* `recipes.serving_unit` (`App\Enums\ServingUnit`, a selection from a fixed list, no free
  text, no "other"; see docs/decisions/0033): stable English keys with German singular/plural labels (content like ingredient units, not
  translated), each implying the kind and the scaling (`catalog()`: key, singular, plural, kind, `scaling`
  `persons`|`whole_units`|`multiple`). Portions: `portion` (also «Personen»); batch: `tray`, `springform`, `loaf_tin`
  (Cakeform/Kastenform), `tin` (Form), `gugelhopf`, `cake`, `bread` (also «Laib»), `braid` (Zopf); yield: `piece`,
  `jar`, `bar` (Tafel), `bottle`, `tub` (Becher), `litre`, `decilitre`. The kind always follows the unit
  (`Recipe::booted()` `saving`; MCP, import and apply-servings refuse a different kind instead of overriding it).
  Legacy text: `ServingUnit::fromText()` maps exact synonyms only (API, MCP, JSON import: anything else is refused
  with the list of keys), `fromTextLoosely()` also the first word («Gläser à 220 g» → jar, `partial`) for the backfill.
  Editor: grouped select «Einheit» (required for new recipes and once chosen; legacy recipes without unit stay
  savable and show «Bisher: «…» (Vorschlag: …)»), no kind select any more; list filter «Einheit» incl. «Noch nicht
  gewählt». A recipe with a unit is labelled and reviewed by the unit only (`Servings::unitLabelFor()`, `typeText()`,
  `reasons()`, `scopeNeedsServingsReview()` check the legacy text only without unit).
* `recipes.serving_type` (max 20) is the legacy free text: read-only, kept until the approved unit backfill is done
  (nothing is lost), new recipes and imports leave it empty; drop it in a later migration.
* `recipes.servings` decimal(5,1) (half portions, default 4 kept),
  `servings_kind` (`App\Enums\ServingsKind`): `portions` (default, scaled by persons), `batch` (fixed units Blech,
  Form/Springform/Cakeform, Gugelhopf, Laib, Kuchen, Zopf, Brot, scaled in whole units, with `portions_per_batch`)
  and `yield` (see docs/decisions/0031: Stück, Gläser, Tafeln, Liter/dl, Flaschen, Guetzli, Säckli … one batch
  makes; never scaled by persons, only as a multiple of the recipe; `ServingsKind::scalesWithPersons()`).
  Rules in `App\Services\Servings`: `BATCH_PATTERN` (also MariaDB `REGEXP`), `YIELD_PATTERN` (PHP only; a type naming
  portions/persons is no yield, a batch unit wins: «Stück (1 Blech)» = batch), `kindForType()`,
  `kindAfterTypeChange()` (batch type → batch, yield type turns only a portions recipe into a yield), unit labels
  «1 Blech», «2 Bleche», «4 Gläser», «46 Stück», audit `reasons()`. The type sets the kind in the import (unless the
  JSON has `servings_kind`), MCP `update-recipe` (also an explicit `servings_kind`) and the form (live). Migration
  `2026_12_10_090100_flag_batch_servings` ran `recipes:flag-batch-servings` once; yields are never set by a migration
  (see the kind backfill below).
* JSON import/export: `serving_unit` (key; null = `portion`), older `serving_type` text only as exact synonym
  (`RecipeJsonValidator::checkServingUnit()`: unknown text is refused, with a suggestion for partial matches),
  optional `servings_kind` (must agree with the unit) and `portions_per_batch` (only for batch). The export writes
  the key, the label as `serving_type` (older importers), the kind and portions per unit. The AI schema has
  `serving_unit` as enum of the keys.
* Filament: unit select, "Portions per unit" only for batch units, the servings field is labelled «Ausbeute» for
  yields, servings 0.5–999; table column "Servings" («46 Stück», «Ausbeute, nicht pro
  Person»), filters «Portionen prüfen» and kind. Recipe page: «für 4 Portionen»; batch recipes show a tray icon, step
  in whole units («2 Bleche») and «≈ 24 Portionen» with `portions_per_batch`; yields show a jar icon, «ergibt 46 Stück»
  and step as a multiple (×½, ×1, ×2 … → «92 Stück», hint «× 2»; `fixedYield` in `recipeServings`).
* «Portionen prüfen» (`Recipe::scopeNeedsServingsReview()`, PHP mirror `Servings::needsReview()`,
  `Servings::REVIEW_REASONS`): no servings, portions ≤ 1, ≥ 20 (not for yields), batch type as portions, batch or
  yield without a fitting unit; never recipes with `servings_checked_at`. "Confirm servings" (row and bulk action,
  `RecipeServingsActions`, update right) sets it without touching `updated_at`; any change of servings, type, kind or
  portions per unit clears it (`Recipe::booted()` `saving`; `saveQuietly()` of apply-servings keeps it; see docs/decisions/0032).
* Review flow (AI only proposes, a human reviews; see docs/decisions/0025): `ddev artisan recipes:audit-servings [--reason=…]
  [--format=table|csv|json] [--output=file] [--proposals=file]` lists suspicious recipes with reason codes
  (`Servings::REASONS`). `ddev artisan recipes:apply-servings <file> [--dry-run]` applies a reviewed JSON array of `{id,
  servings_before, servings_after, kind_after?, type_after?, portions_per_batch_after?, reason}` (optional
  `kind_before`/`type_before`/`portions_per_batch_before` are checked too): only while the recipe still has the
  `before` values (checked again under a row lock), trashed/unknown/duplicate ids skipped, `saveQuietly()` on the
  recipe row only (its own `updated_at`, no ingredients). Every change goes to `recipe_servings_changes`
  (before/after JSON, reason, source file, batch uuid, `applied_at`, `reverted_at`); undo a run with
  `recipes:apply-servings --revert=<batch> [--dry-run]` (only where the values still equal `after`).
* Exact matches in the migration (see docs/decisions/0036): `2026_12_24_090000_add_serving_unit_to_recipes_table`
  sets `serving_unit` where the legacy text is a unit 1:1 (`ServingUnit::fromText()`: key or exact synonym,
  case-insensitive, trimmed; «Kuchen», «Blech», «Laib», «Personen»; never partial or fuzzy) and the unit's kind is the
  recipe's current kind (query builder: `serving_type`, kind, `updated_at`, `servings_checked_at` untouched; down drops
  the column, nothing is lost). Those recipes show no «Bisher: …» remark. A kind change («Stück»/«Liter»/«dl» on a
  portions recipe → yield) is never made by the migration: they stay for the unit backfill.
* Unit backfill (the rest of the existing recipes, a separate approved production step):
  `recipes:audit-servings --unit-proposals=storage/app/servings-units.json` writes `Servings::unitProposal()` for
  every recipe still without unit (the migration's exact matches are skipped) (`unit_after`, `kind_after` = the unit's kind, all before values, `match`: `exact`,
  `partial` (first word only, listed for a check) or `empty` (no text, portions → `portion`)) and lists the
  recipes no unit fits (also in `servings-units.unmapped.json`; locally 2026-12: Stollen, 100g-Säckli, Säckli à 20
  Stk., Würste) for a manual decision (add a proposal line or edit the recipe). Review the lines whose kind changes
  (e.g. 4 Stück Cordon bleu → `portion`), then `recipes:apply-servings <file> --dry-run`, apply, `--revert=<batch>`
  to undo. apply-servings knows `unit_before`/`unit_after`; change rows before the unit list have no `serving_unit`.
  It supersedes the kind backfill below (the unit sets the kind).
* Kind backfill by unit (existing recipes, a separate approved production step): `recipes:audit-servings
  --reason=yield_type_as_portions --reason=batch_type_as_portions --proposals=storage/app/servings-kinds.json` writes
  `Servings::kindProposal()` for portions recipes whose type implies another kind (all before values plus name and URL
  for the review); delete the lines that are portions after all (4 Stück Cordon bleu), then
  `recipes:apply-servings storage/app/servings-kinds.json --dry-run`, apply, `--revert=<batch>` to undo.
  Tests `RecipeServingsTest`, `ServingUnitTest`, `RecipeJsonExportTest`, `McpServerTest`.

## Times

* Three single values in minutes, no ranges (see docs/decisions/0034): `recipes.prep_minutes` («Vorbereiten», active
  preparation), `cook_minutes` («Kochen», active cooking/baking), `wait_minutes` («Wartezeit»: rest, bake unattended,
  chill, rise, marinate); nullable unsigned integers, 0–10080 (`App\Services\RecipeTimes::MAX_MINUTES`). Schema
  (migration `2026_12_24_100000`), then a data step (see docs/decisions/0037, `2026_12_24_100100_copy_total_time_to_cook_minutes`):
  existing recipes keep their total and also get it as «Kochen» (`cook_minutes`) where no part is set and the total is
  above 0; «Vorbereiten»/«Wartezeit» stay empty (no guessing), `updated_at` untouched. The total then equals the sum,
  so it keeps following the parts (shorter cooking lowers it, an added preparation time raises it) until it is set by
  hand. down() clears `cook_minutes` only where it still equals the total and preparation/waiting are empty (also a cooking
  time edited later while it is the only part: the total follows it, so it looks the same).
* `preparation_time` («Zubereitungszeit», time column, cast `datetime:H:i`, max 23:59) stays the total and keeps its
  meaning everywhere (quick filter ≤ 30 min, cards, list, API, MCP, export). `Recipe::booted()` `saving`: an empty
  total becomes the sum of the parts and follows them while it still equals their previous sum; a total set by hand
  (parallel phases) stays. A sum above 23:59 is not stored: `RecipeTimes::totalMinutes()` (total, else the sum) shows it.
* `RecipeTimes`: `format()` («1 Std. 30 Min.», translation keys `:hours h :minutes min`), `display()` (label => value of
  the set parts + Total), `fromIso8601()`, `fromSchemaOrg()` (prepTime, cookTime, totalTime; waiting = total − prep −
  cook if positive). Editor: three minute fields (helper shows «= 1 Std. 30 Min.» from 60) and «Zubereitungszeit
  (Total)», which follows the parts live while empty or still their sum. Recipe page/share text: partial
  `recipes/partials/times.blade.php` («Vorbereiten · Kochen · Wartezeit · Total», legacy: the total only).
* Import: JSON/AI schema fields `prep_minutes`, `cook_minutes`, `wait_minutes` (optional, integers; the AI is told to give
  the total only when the source names one). A web address: `RecipePage::read()` takes the times from the page's
  schema.org Recipe and they replace the AI's values (`RecipeAssistant::recipe()`). Export writes them; API search and
  detail add `prep_minutes`, `cook_minutes`, `wait_minutes`, `total_minutes` (additive), MCP `update-recipe` takes the three.
  Tests `RecipeTimesTest`.

## Number format

* Decimals follow the browser's regional variant of the app language (`de-CH` 1.5, `de-DE` 1,5, otherwise the app
  locale): `SetLocale::numberLocale()` (Accept-Language) for PHP (`Number::format(..., locale:)` in the Food and Unit
  lists), `numberLocale()` (`navigator.languages`) in `app.js` for the recipe page. The API keeps the user's locale.

## Filament panel

* `unsavedChangesAlerts()`: leaving a form with unsaved changes asks first. The recipe edit page shows an info box
  above the form and a blue bar beside every changed field (`filament/unsaved-changes.blade.php`, render hook
  `PAGE_HEADER_WIDGETS_AFTER` scoped to `EditRecipe`; Alpine compares `$wire.data` with a snapshot taken after the
  fields initialised and after each save).
* The rich editor's JavaScript wraps inline content of list items in a paragraph on load; tight Markdown lists (the
  import) would therefore look changed right away. `RecipeForm` gives `instructions` the state cast
  `ListItemParagraphs`, which does the same on the server, so a freshly loaded form is clean.
* "Add …" buttons: every repeater sets an explicit singular `addActionLabel(__('Add ingredient'))` (de «Zutat
  hinzufügen»); Filament's generic "Add to :label" (`lang/vendor/filament-forms/*/components.php`, de `Zu «…»
  hinzufügen`, en `Add to "…"`) is only the fallback for a repeater without one.
* Translations: every UI text goes into `lang/en.json` and `lang/de.json` (same keys, test `LocaleSwitchingTest`). German:
  informal "du", Swiss spelling (ss), quotes «…», nouns capitalised, "Benutzer" (not "User"), "Bild" (not "Foto"), "Lebensmittel" for food.
  Labels Filament derives from a name ("Created at") or that are plain strings pass through the translator
  centrally (`translateLabel()` in `AppServiceProvider::boot()`), so a new field name needs its key too.
  Validation messages: `lang/de/validation.php` (same keys as the framework, test `ValidationMessagesTest`; German
  attribute names keep the label's capitalisation). Filament's own German texts address "Sie": the ones this app can
  show are overridden with "du" in `lang/vendor/filament-*/de/` (only the changed keys, nothing else is copied).

## Mail footer

- Easter egg: "All rights reserved." in the mail footer (published `resources/views/vendor/mail/{html,text}/message.blade.php`, nothing else of the mail views) links to `<ACCOUNT_MANAGER_URL>/easter-egg` (the page and the video live only in the AccountManager) via `App\Support\EasterEgg::url()`; without `ACCOUNT_MANAGER_URL` it stays plain text. Tests: `EasterEggMailTest`.

## Public Frontend

* Blade + Tailwind v4 + Alpine.js (no Alpine plugins), dark mode via `dark:`, zinc/violet palette (violet = the logo color).
  Alpine components live in `resources/js/app.js`; run `ddev npm run build` after changes.
* Icon: the Narrenhaus jester in violet in a cooking pot, master `src/logo.svg`, rendered to
  `src/favicon.png` (1024 px, transparent). Favicons (`partials/favicon.blade.php`, also in the
  panel via `HEAD_END`): `ddev npm run favicon -- --source src/favicon.png --theme '#7c3aed' --bg '#fafafa' --padding-bg '#ede7fd' --clean`.
  The nav, the panel brand (`filament/brand.blade.php`) and the OAuth page show `favicon-96x96.png`.
  Link previews: `partials/meta.blade.php` + `public/og-image.png` (1200×630); pages pass `metaDescription`,
  `metaImage`, `metaUrl`, `metaType` (prefixed, includes share the parent's variables). The recipe page sends
  `article`, the canonical URL and, for published recipes only, servings/time as description and the first photo.
* Home-screen install: `public/site.webmanifest` (`id`/`start_url`/`scope` `/`, `display: standalone`; `ddev npm run
  favicon` keeps these fields) and the service worker (see "Offline reading"). Installed there is no browser share
  menu, hence the share button below.
* Share button (`recipes/partials/share-button.blade.php`, `recipeShare` in `app.js`): Web Share API (title,
  servings · time, canonical `recipes.show` URL) where `navigator.share` exists, otherwise "Copy link" (Clipboard
  API, `execCommand` fallback, otherwise the URL is shown to copy). Cancelling is silent, other errors copy;
  `print:hidden`. Private recipes keep it (people with access) with the hint that the link needs a sign-in
  with access (guests get a 404, not a login). Tests `RecipeShareTest`.
* Cooking mode (`/recipes/{recipe}/cook`, `recipes.cook`, `RecipeController::cook()`, view `recipes/cook.blade.php`):
  same visibility as the recipe page (guests: published recipes, otherwise 404), `noindex`, canonical = recipe page;
  started by «Kochmodus starten» on the recipe page with its current servings (`?servings=`, 0–999, else the recipe's).
  No data model change: `App\Services\CookingSteps::fromHtml()` splits the stored `instructions` (every `<li>` a step,
  other blocks one step each, headings label the following steps as `section`; rebuilt from text with only
  strong/em/u/sub/sup/br, so scripts, attributes and links never get through) and turns durations («45 Min.», «1 Std.
  30 Min.», «10–12 Minuten» → lower bound, «1½ Stunden», «eine halbe Stunde», «30 Sekunden»; max. 2 days) into
  `<button class="cook-timer" data-timer-seconds>` chips. JS: `resources/js/cooking-mode.js` (Alpine `cookingMode`) +
  pure helpers `resources/js/cooking/timers.js` (no JS test runner in the project: parsing lives in PHP and is tested
  there, see docs/decisions/0035); one step at a time, swipe/arrow keys/PageUp/PageDown, big Back/Next buttons, progress bar, step overview,
  Screen Wake Lock (re-requested on `visibilitychange`, status chip, «nicht unterstützt» fallback), optional
  Fullscreen API, parallel timers (keep running across steps and reloads via `endsAt`; WebAudio beep, no audio file,
  unlocked by the first tap, a hint asks for one after a reload; `navigator.vibrate`; ⏰ in the title), ingredient
  checklist panel (`recipes.partials.ingredient` with `checklist`, 44 px rows, `recipeServings` with `start`, shared
  `recipes.partials.unit-mode-select`). Layout of the panel is CSS only (see docs/decisions/0035): one `<aside
  id="cook-ingredients">` outside `<main>` (swipes are handled on the step only), a column beside the step with
  timers and Back/Next under the step where there is room (Tailwind variant `cook-wide` in `app.css`: width ≥ 900 px
  and height ≥ 560 px, i.e. tablet landscape and desktop, not phones in landscape), otherwise the sheet opened by
  «Zutaten» (`showIngredients` → `data-open`). `WIDE_QUERY` in `cooking-mode.js` is the same query and only switches
  the dialog role/`aria-modal` and closes an open sheet when the window gets wide; keep both in sync (tested). Step, checks and timers in `localStorage` `cookingMode:<recipe id>`. Works
  offline once loaded (no requests after load); it does not depend on a service worker, a later one can cache the
  page like the recipe page. Tests `CookingModeTest`.
* Navigation `partials/nav.blade.php` (`siteNav`): desktop (≥ md) text links Recipes / Season
  calendar (active pill, `aria-current`), then language, theme and Login/Backend (the only button).
  Phones: hamburger opening a slide-down panel (backdrop, Escape/link closes, focus moved in and
  trapped, page scroll locked) with the links, language, dark mode switch and Login/Backend.
* Recipe filters (`recipes/index.blade.php`, `recipeFilters`): one form `#recipe-filters`, the search
  field always visible. Desktop: inline panel (collapsed unless a non-search filter is active),
  changes submit instantly. Phones: the same panel becomes a bottom sheet opened by the floating
  "Filters" button, applied only with "Show recipes"; closing restores the fields of the current URL.
  Option pills show their state with `has-checked:`. Empty fields and the default sort are dropped
  from the submitted URL. Active filters are chips built in `RecipeController::index()`
  (`activeFilters`: key, label, URL without that filter). Query names: `search`, `quick`,
  `seasonal`, `complexity`, `category`, `cookbook`, `sort`, `tags[]`.

## Offline reading (service worker)

* Like Shoppinglist/Chorelist the app can be installed and read offline, but it is server rendered (no app shell, no
  RxDB): pages are kept as HTML. Read only offline: every change goes through the panel, which needs a connection.
  No package (no `vite-plugin-pwa`/Workbox), no Vitest: the worker is plain JS (see docs/decisions/0029).
* `GET /sw.js` (`OfflineController::serviceWorker()`, without the `web` middleware: no session, no cookies, `no-cache`)
  serves `resources/js/service-worker.js` (not bundled by Vite) with `VERSION` (hash of source, precache list,
  settings and the Vite build manifest: every deploy installs a new worker), `SETTINGS` and `PRECACHE`
  (`Offline::precache()`: `/offline`, manifest, favicons and every file of `public/build/manifest.json`; one 404 aborts
  the install). New versions activate at once (`skipWaiting`): navigations are network first, so there is no stale app
  shell and no update prompt; the static caches of the last 3 versions stay so stored pages keep their scripts.
* Push: the worker `importScripts('/push-sw.js')` (handlers unchanged); the public pages (`resources/js/offline.js`
  `startOffline()`) and the push toggle register `/sw.js` at scope `/`, which replaces an older `push-sw.js`
  registration of the same scope (the push subscription belongs to the registration and stays).
* What is cached: only `200` responses marked by the route middleware `offline:page|photo` (`MarkOfflineCacheable`,
  header `X-Offline-Cache`): `recipes.index`, `recipes.show` (with `X-Offline-Version` = `Offline::recipeVersion()`:
  recipe `updated_at`, month, locale, build), `recipes.season`, `recipes.photo`. The worker also refuses
  `/admin`, `/api`, `/oauth`, `/mcp`, `/livewire`, `/auth`, `/offline/recipes` … (`EXCLUDED`), so the panel, tokens and
  API answers never reach a cache. A 403/404/410 online drops the stored copy and the recipe's photos.
* Per user: `AddOfflineUser` (web group and panel middleware) sends `X-Offline-User` = `Offline::userKey()` (HMAC of the
  user id with `APP_KEY`, 20 hex, `guest` for guests); public pages also carry `<meta name="offline-user">`
  (`partials/offline-meta`). Caches `rm-pages-<key>`/`rm-photos-<key>`; whenever a response or page names another user
  (sign-in, sign-out, another account, session ended, access blocked by the AccountManager: the user is signed out) the
  worker deletes every other user's caches at once (see docs/decisions/0030). Offline the last user's copies stay readable on the device.
* Sync: `offline.js` asks the worker to sync after loading a public page (signed in, online, not Save-Data), at most
  every 6 h: `GET /offline/recipes` (`OfflineController::recipes()`, signed in, `throttle:20,1`): own recipes and those
  of own or shared cookbooks (personally/household, read grant; the rule of `RecipePolicy::view()` without the published
  half), not trashed, newest changes first, max. `OFFLINE_RECIPES` (150), each with version and first photo, plus `/`
  and `/season`. The worker fetches changed versions, stops above half of the storage quota, removes synced recipes no
  longer listed and keeps recipes opened by hand (`visit`) up to `offline.pages` (300, oldest first out); photos max.
  `offline.photos` (200).
* Offline: a navigation without network gets the stored copy (marked `html[data-offline-copy=<ms>]`) or `/offline`
  (`offline.blade.php`, precached, no user data and no offline-user meta: it lists the stored recipes from the worker
  and can delete them). `partials/offline-notice` (in the nav and the offline page, `offlineNotice`) says «Du bist
  offline.» / «Server nicht erreichbar.» with the time of the copy; links that need the server (`data-online`: sign-in,
  backend, edit, language) are dimmed and only flash the notice. Servings and unit modes work offline (`app.js`).
* `OFFLINE_ENABLED=false` (`config/offline.php`) is the kill switch: the worker deletes all `rm-` caches and only
  handles push. Not verifiable here: iOS home-screen behaviour (Safari may evict the storage of sites unused for weeks).
* Tests: `OfflineTest` (worker script, headers, user key, offline page, recipe list). The worker itself was checked in
  Chromium with Playwright (offline emulation); add Vitest/Playwright to the repo before changing it a lot.

## Testing Rules

Add or update tests for every functional change.
Tests never write to the real storage: `TestCase` fakes the `local` disk, tests using the `recipes` disk fake it.

Important test areas:

* authentication
* policies
* cookbook sharing and invitations
* households (membership, roles, last admin, invitations, driver) and cookbook access through households
* households from the AccountManager (webhook signature, idempotency, versions, sync, import, AccountManager down)
* entitlements from the AccountManager (snapshots, admin source, blocked access, user.deleted, sync, AccountManager down)
* users reported to the AccountManager (payload, triggers, deletion, full sync chunks, AccountManager down, app_user.deleted)
* announcements from the AccountManager (sync, webhook, visibility, read/dismiss, push/e-mail consent, exactly once, unsubscribe, delivery reports)
* recipe visibility, including photo access
* API (OAuth, visibility, search ranking, scaling, recipe creation)
* filament pages
* filament resources
* profile update

## Before Finishing

Report:

* what changed
* tests result
* pint result
* phpstan result
* open follow-ups
