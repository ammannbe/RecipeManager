# IMPORTANT

This is a complete rewrite from [RecipeManagerApi](https://github.com/ammannbe/RecipeManager/tree/8.x) and [RecipeManagerWeb](https://github.com/ammannbe/RecipeManagerWeb) which in earlier days based on a laravel REST API and a Nuxt.js web frontend.

This setup was very complicated, error prone and the existing codes had a lot of bugs. That's why I decided to adopt the code to a normal laravel app based on [livewire](https://livewire.laravel.com/) and [flux](https://fluxui.dev/).

# RecipeManager

A tool to manage your families and friends recipes like a chef.
Written with the PHP Framework [Laravel](https://laravel.com/).

***IMAGE COMING SOON***

## Why is this so awesome?

-   **Manage your recipes** - You and your friends can save, edit and delete recipes.
-   **Share cookbooks** - Invite others by e-mail and decide per person whether they may read, add, edit or delete recipes.
-   **Households** - Create a household, invite your family by e-mail and share cookbooks with everyone in it at once (or take the households from a central AccountManager).
-   **Publish what you want** - Recipes and whole cookbooks stay private until you publish them.
-   **Import with AI** - Turn a photo, PDF or text of a recipe into a ready-to-import JSON file ([how it works](docs/ai-recipe-import.md)).
-   **Calculate servings** - Calculate servings directly in the recipe on the fly.
-   **Reuse recipe properties** - ..like author, category, tags, ingredients, units and more.
-   **News from a central AccountManager** - Announcements as bell and "News", banner, Web Push and e-mail (with consent, optional, `ANNOUNCEMENTS_DRIVER=account-manager`, see `AGENTS.md`).
-   **Offline reading** - Install it on the home screen; your recipes and those of your cookbooks stay readable without a connection (`OFFLINE_ENABLED`, see `AGENTS.md`).
-   **German and English** - Switch the language at any time.

## What features are planned?

-   Nutrition informations
-   A feature you think is missing...

## Getting Started

Get the latest [release](https://github.com/ammannbe/RecipeManager) or clone the repo with

```bash
git clone https://github.com/ammannbe/RecipeManager.git
```

### Prerequisites

-   LAMP Stack or Docker
-   Requirements for [laravel](https://laravel.com/docs)
-   GD and WebP for image manipulation
-   Composer
-   NPM
-   Redis (optional but recommended)

### Installation and Update

#### Manual installation

- Install composer packages: `composer install --no-interaction`
    - Alternatively with docker: `docker run --rm --interactive --tty -u $(id -u):$(id -g) -v $(pwd):/app composer install --ignore-platform-reqs`
- Copy .env.example to .env and modify it according your needs
- **On development only** start the server `ddev start`
- Generate storage symlink `php artisan storage:link` or `ddev artisan storage:link`
- Generate an app key `php artisan key:generate` or `ddev artisan key:generate`
- Migrate the database `php artisan migrate` or `ddev artisan migrate`
- Install NPM packages: `npm install --no-save` or `ddev npm install --no-save`
- Build assets: `npm run build` or `ddev npm run build`
- **On production only** setup the queue worker: `php artisan queue:work` (e.g. via systemd or a separate docker container)
- **On production only** add following to your crontab:

```bash
  *  *  *  *  *  www-data   cd /path-to-the-project && php artisan schedule:run >> /dev/null 2>&1
```

- **Optional** login with an OpenID Connect provider (e.g. Pocket ID): `AUTH_OIDC_*` in `.env` (see `config/login.php`). An account linked to the provider signs in only there (no password, no password reset); keep at least one admin unlinked as local emergency access. Way back to passwords: `php artisan users:unlink-oidc <email>` (or `--all`), then "Forgot password". The provider's profile picture (`picture` claim, only from the issuer's host) is shown in the panel and refreshed on every SSO sign-in.
- **Optional** households from the AccountManager: `HOUSEHOLDS_DRIVER=account-manager`, `ACCOUNT_MANAGER_URL`, `ACCOUNT_MANAGER_SERVICE_KEY` and `ACCOUNT_MANAGER_SECRET` in `.env`; in the AccountManager (Services → edit) the webhook URL `<APP_URL>/api/account-manager/webhook` and a secret. Needs the OIDC login (members are matched by `oidc_sub`) and the queue worker. Switching from local households: `php artisan households:import` (an admin of the AccountManager confirms the proposals, the hourly `households:import --check` maps them). Back to local: `HOUSEHOLDS_DRIVER=local`, the mirrored households become local ones. Contract: AccountManager `docs/HOUSEHOLDS-API.md`.
- **Optional** entitlements from the AccountManager: `ENTITLEMENTS_DRIVER=account-manager` (access of linked users: a suspended or removed access signs them out, API 403) and/or `AUTH_ADMIN_SOURCE=account-manager` (admin rights of linked users; unlinked admins stay admins as emergency access), with the same `ACCOUNT_MANAGER_*` values and webhook. Snapshots are fetched on the OIDC login and daily (`entitlements:sync`); the AccountManager's `user.deleted` deletes the user and their private contents. Contract: AccountManager `docs/ENTITLEMENTS-API.md`.
- **Optional** keep shared cookbooks of deleted users: `USER_DELETION_SHARED_HANDOVER=transfer` hands cookbooks shared with other users or households over to the member with the highest permission instead of deleting them (default `delete`); private cookbooks and recipes are always deleted. This is only the default: the admin who deletes the user chooses per deletion, in the AccountManager (sent as `shared_content` with `user.deleted`) or here under Authors → «Konto endgültig löschen».
- **Optional** users to the AccountManager: `ACCOUNT_MANAGER_REPORT_USERS=true` with the same `ACCOUNT_MANAGER_*` values reports the users of this app (also local, unlinked ones) for the admin overview there (single changes through the queue, the full list daily: `account-manager:report-users`). It also opens the webhook for `app_user.deleted`: a moderator deletes a reported local user there (not linked, no admin), shared cookbooks as above. Contract: AccountManager `docs/SERVICE-USERS-API.md`.

#### Development deployment/update

- If not already done, [install](#installation) everything
- Check `.env.example` for changes
- Launch the project `ddev launch`
- Install composer packages `ddev composer install`
- Migrate the database `ddev artisan migrate`
- Run the queue worker `ddev artisan queue:work`
- Run the scheduler `ddev artisan schedule:work`
- Run Vite.js: `ddev npm run dev`
- Clear caches:

```bash
php artisan cache:clear
php artisan config:clear
php artisan route:clear
php artisan view:clear
```

#### Production deployment/update

- If not already done, [install](#installation) everything
- Check `.env.example` for changes
- Install and optimize composer packages `composer install --optimize-autoloader --no-dev`
- Migrate the database `php artisan migrate`
- Install NPM packages: `npm install --no-save`
- Build assets: `npm run build`
- Clear caches:

```bash
php artisan cache:clear
php artisan config:clear
php artisan route:clear
php artisan view:clear
```

## Translations

All application related files are translated with [laravel-translation-manager](https://github.com/barryvdh/laravel-translation-manager) and [laravel-lang/lang](https://github.com/Laravel-Lang/lang)

You should run these commands only on a development machine.

Setup the translations table:

```bash
ddev artisan vendor:publish --provider="Barryvdh\TranslationManager\ManagerServiceProvider" --tag=migrations
ddev artisan migrate
```

Run these commands for making translations:

-   Cleanup your database `ddev artisan translations:reset`
-   Import translations `ddev artisan translations:import`
-   Find new translations `ddev artisan translations:find`
-   Open [http://\<project\>.ddev.site/translations](http://<project>.ddev.site/translations) in a browser
-   Now make your translations
-   Export & generate translations `ddev artisan translations:export --all`

## IDE helpers

You get better IDE IntelliSense support with the [laravel-ide-helper](https://github.com/barryvdh/laravel-ide-helper) package.

Simply run the command `ddev composer run ide-helper`

After that, you should run the commands from [Testing / Code Quality](#testing-/-code-quality).

## Testing / Code Quality

Seed the database with test data (for development only)

```bash
# Seed the database with test data
ddev artisan db:seed

# OR: freshly migrate and seed the database
ddev artisan migrate:fresh --seed

# The secret of the seeded users is 'password'
```

Before every commit, run the test suite, the code style fixer and the static analyser:

```bash
ddev composer test
ddev composer pint
ddev composer phpstan
```

## Contributing

Please see [CONTRIBUTING](CONTRIBUTING.md) for details.

## Authors

-   **Benjamin Ammann** - _Initial work_ - [ammannbe](https://github.com/ammannbe)

## License

This project is licensed under the AGPLv3 or later - see the [LICENSE](LICENSE) file for details

## Gallery

***GALLERY COMING SOON***
