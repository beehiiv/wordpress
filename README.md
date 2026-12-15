# beehiiv for WordPress

Your beehiiv newsletters, launched straight from the WordPress editor.

## Prerequisites

-   [Node.js](https://nodejs.org/) (version from `.nvmrc`, currently 20) and npm
-   [Composer](https://getcomposer.org/)
-   [Docker](https://www.docker.com/) — only if you use wp-env
-   **PHP 8.4.28** for the default development environment (`mise install` uses `mise.toml`)
-   The plugin declares compatibility with **WordPress 6.5+** and **PHP 7.4+** (see `beehiiv.php`); use a supported, patched PHP runtime for development and hosting

## Development environments

Use **wp-env** if you're running Docker — it spins up WordPress, creates the database, mounts this repo as the plugin, and activates it for you. No separate WordPress install required.

Or, if you prefer **Local**, **MAMP**, **Valet**, or similar, clone or symlink this repo into `wp-content/plugins/beehiiv`, run the [setup commands](#setup) below, and activate the plugin manually under **Plugins** in wp-admin.

### PHP security requirements

Development and CI execute PHP only on these supported branches, at or above the listed patch release (the releases current on 2026-11-19, see the [PHP release list](https://www.php.net/releases/)):

| PHP branch | Minimum patch |
| ---------- | ------------- |
| 8.2        | 8.2.36        |
| 8.3        | 8.3.37        |
| 8.4        | 8.4.28        |
| 8.5        | 8.5.13        |
| 8.6        | 8.6.0         |

The October 2026 releases fixed [CVE-2026-109618](https://github.com/php/php-src/security/advisories/GHSA-w8hw-w9fx-j79w) and [CVE-2026-109619](https://github.com/php/php-src/security/advisories/GHSA-6wmf-4rv5-p3rp) (see the [PHP security advisory](https://www.php.net/archive/2026.php#2026-10-21-5)), and the listed releases include those fixes. PHP 8.1 and older do not receive upstream fixes and are excluded from executable development/CI environments.

CI requests the listed host patches with `setup-php` updates enabled and checks the actual interpreter before Composer runs. `setup-php` resolves the requested version to its minor branch, so the patch selector expresses the required minimum; only the runtime check proves that minimum was installed. wp-env uses minor Docker tags such as `wordpress:php8.4` and `wordpress:cli-php8.4`; those tags also do not prove the PHP patch version. `npm run env:start` stops this project's existing containers, pulls both base images, and checks their actual PHP versions with networking disabled. After those checks pass, it removes this project's derived images and recreates the environment, then checks each enabled web/CLI service. A failed check leaves the project stopped. The wrapper does not remove Docker volumes; back up local content before changing WordPress/PHP versions, since wp-env may change core files or require database updates.

Direct `npx wp-env start` bypasses this gate and must not be used for development or CI. Keep phpMyAdmin disabled in wp-env configuration because its separate PHP image is not covered by these checks.

The plugin's PHP 7.4 compatibility declaration, Composer platform, and PHPCompatibility static checks remain in place. Removing PHP 7.4–8.1 from the execution matrix means those versions no longer receive dynamic PHPUnit coverage; static checks do not replace that coverage.

## Setup

```bash
git clone <repository-url> beehiiv
cd beehiiv
nvm install && nvm use   # optional; use Node version from .nvmrc
npm install
node scripts/check-php-version.js
composer install
npm run build
```

**wp-env** — start the environment (plugin is activated automatically):

```bash
npm run env:start
```

Site: [http://localhost:8888](http://localhost:8888) · Admin: [http://localhost:8888/wp-admin](http://localhost:8888/wp-admin) · Login: `admin` / `password`

**Local WordPress** — place the plugin in `wp-content/plugins/beehiiv`, run the setup commands above if needed, then activate **beehiiv** under **Plugins** in wp-admin.

While developing JS/CSS, run `npm run start` in a second terminal.

### Doppler + local beehiiv (wp-env)

OAuth and API bases default to production. For a local/staging beehiiv app, set these secrets in Doppler and start wp-env so they become `wp-config.php` constants:

| Doppler secret / constant    | Purpose                                       |
| ---------------------------- | --------------------------------------------- |
| `BEEHIIV_REGISTRATION_TOKEN` | Bearer token for `/oauth/register`            |
| `BEEHIIV_OAUTH_BASE_URL`     | App origin (authorize / token / revoke)       |
| `BEEHIIV_API_BASE_URL`       | Public API origin including `/v2` path prefix |
| `BEEHIIV_SSLVERIFY`          | Set `false` when using a private local CA     |

```bash
cp docker-compose.extra-hosts.example.yml docker-compose.extra-hosts.yml

# Edit docker-compose.extra-hosts.yml so hostnames match your local app/API.

npm run env:start:doppler
```

That:

1. Mounts an ephemeral `.wp-env.override.json` from `.wp-env.override.tmpl` for `wp-env start`
2. If `docker-compose.extra-hosts.yml` exists, maps those hostnames to the Docker host (`host-gateway`) so WordPress inside the container can reach your machine

Re-run after changing Doppler secrets. `npm run env:hosts` also performs the guarded PHP checks and project restart before applying the overlay; it is an alias for `npm run env:start`.

Without Doppler, define the same constants in `wp-config.php`, or put them in a gitignored `.wp-env.override.json` (`config` map) and use `npm run env:start`.

If your local app uses HTTPS with a private CA, set `BEEHIIV_SSLVERIFY` to `false` (or install that CA in the WordPress container). PHP’s cURL does not trust host mkcert/Caddy CAs by default.

### Backward-compatibility testing (wp-env)

Point wp-env at a specific PHP / WordPress core version to check compatibility with older or newer combinations than your default local setup, and get an HTML dashboard for that combination:

```bash
npm run test:compat -- --php=8.3 --wp=7.0
```

That selects PHP 8.3 / WP 7.0 (leaving it set for subsequent `npm run env:start` runs; clear with `npm run env:set-version -- --clear`), **destroys and recreates the wp-env environment**, checks the actual PHP versions against the security requirements above, runs PHPUnit, and writes `tests/phpunit/test-results/php8.3-wp7.0/dashboard.html`. The dashboard contains pass/fail counts, a per-class breakdown, and failure details. Different `--php`/`--wp` combinations have separate report directories. `--php` accepts supported branches 8.2–8.6; `--wp` accepts a WordPress.org release number (e.g. `7.0`) or release candidate (e.g. `7.2-RC2`), `latest` (wp-env's own default), or `nightly`.

⚠️ `test:compat` deletes your current wp-env database and content for this project (`wp-env destroy`) every time it runs. Only use it against a wp-env instance you're fine wiping — not one with dev content you want to keep.

To update only the configuration, use `npm run env:set-version -- --php=8.3 --wp=7.0`. It writes to the gitignored `.wp-env.override.json`; apply the change with `npm run env:start`. Back up local content before switching versions. For an intentionally clean environment, `npm run env:destroy` deletes the project's database and content. `npm run test:php:report` regenerates a dashboard from an existing JUnit report (e.g. after `composer test`) without re-running anything.

CI runs PHP 8.2–8.6 against WP 7.0, 7.1 and the newest 7.2 release candidate on every PR (the supported versions are the three most recent major WordPress releases; replace the release candidate entry with `7.2` once 7.2 is released) (see `.github/workflows/test.yml`) and uploads one `phpunit-report-php{X}-wp{Y}` dashboard artifact per combination. E2E tests and release builds require host PHP 8.4.28 or later in that branch; E2E containers use the guarded PHP 8.4 images.

## Development Commands

| Command                     | Purpose                                                                |
| --------------------------- | ---------------------------------------------------------------------- |
| `npm run start`             | Webpack watcher — rebuilds `build/` on save                            |
| `npm run build`             | Production asset build                                                 |
| `npm run env:start`         | Verify PHP runtimes, recreate wp-env, and apply optional hosts overlay |
| `npm run env:start:doppler` | Start with Doppler-mounted OAuth/API overrides                         |
| `npm run env:hosts`         | Alias for guarded startup and optional hosts overlay                   |
| `npm run env:set-version`   | Pin wp-env's PHP/WP core version (`--php` / `--wp`)                    |
| `npm run env:stop`          | Stop wp-env                                                            |
| `npm run env:destroy`       | Tear down wp-env                                                       |
| `npm run test:compat`       | Run PHPUnit for one PHP/WP combo + its own dashboard                   |
| `npm run test:php:report`   | Regenerate a PHPUnit dashboard from an existing run                    |
| `npm run test:php-runtime`  | Test PHP version policy and guarded startup without Docker             |
| `npm run lint`              | Lint JS, CSS, and PHP (or individually)                                |

## Project layout

```
beehiiv.php                              # Plugin bootstrap
includes/                                # PSR-4 PHP (Beehiiv\)
  Admin/                                 # Menu, settings, assets, views
  API/                                   # REST routes and controllers
  Blocks/Registry.php                    # Registers compiled blocks
  Connection/Manager.php                 # Connection helpers
  Editor/                                # Post editor sidebar + meta
  Frontend/Assets.php                    # Public site assets
src/js/                                  # JS / SCSS sources
  admin/                                 # wp-admin styles
  editor/post-settings/                  # beehiiv editor sidebar
  frontend/                              # Public site bundle
  blocks/<block-name>/                   # Block sources (auto-detected)
  shared/meta.js                         # Post meta keys (sync with Editor/Meta.php)
build/                                   # Compiled output (gitignored)
webpack.config.js                        # Extends @wordpress/scripts
```

### Custom blocks

Every directory under `src/js/blocks/` that contains a `block.json` is automatically picked up by `wp-scripts` and compiled into `build/blocks/<name>/`. The PHP side (`includes/Blocks/Registry.php`) walks `build/blocks/` and calls `register_block_type()` for each, so adding a new block is just:

1. Create `src/js/blocks/my-block/block.json` (point `editorScript`/`style`/`editorStyle` at `file:./index.js`, `file:./style-index.css`, `file:./index.css`).
2. Add `index.js`, `edit.js`, `save.js`, plus optional `editor.scss` / `style.scss`.
3. Run `npm run start` (or `npm run build`).

See `src/js/blocks/signup-form/` and `src/js/blocks/advertisement/` for block scaffolds.

### Dashboard settings

A top-level **beehiiv** wp-admin menu (not under Settings) is wired from `Plugin::bootstrap_admin_features()`:

| Class                          | Responsibility                                                   |
| ------------------------------ | ---------------------------------------------------------------- |
| `Config`                       | Shared constants (slug, option name, REST namespace, view paths) |
| `Admin\SettingsPage`           | Registers Settings API fields; renders the screen                |
| `Admin\Menu`                   | Sidebar menu → calls `SettingsPage::render`                      |
| `Admin\Options`                | `beehiiv_settings` option: defaults, `get()`, sanitize           |
| `Admin\Registrar`              | Registers publication ID and default post template fields        |
| `Connection\Manager`           | OAuth connection status and connect/disconnect URLs              |
| `OAuth\*`                      | Dynamic client registration, PKCE, token storage, refresh        |
| `REST\PostTemplatesController` | REST endpoint for publication post templates                     |
| `Views/connection.php`         | Connection card and post-connect next steps                      |
| `Views/settings-page.php`      | Form wrapper (`settings_fields`, `do_settings_sections`)         |

### Post settings sidebar

`src/js/editor/post-settings/index.js` registers a **beehiiv** `PluginSidebar` (editor sidebar icon, not the Post → Settings document panel) on the default `post` post type via `@wordpress/plugins`. It is shown only to users who can publish posts. Server-side, `includes/Editor/PostSettings.php`:

-   Registers each meta key with `register_post_meta()` and `show_in_rest => true` so the editor can read/write it.
-   Enqueues `build/post-settings.js` (and CSS when present) only on `post` edit screens via `enqueue_block_editor_assets`.

Add new fields by keeping these in sync:

1. `includes/Editor/Meta.php` — PHP meta key constant
2. `src/js/shared/meta.js` — JS meta key constant
3. `META_KEYS` in `includes/Editor/PostSettings.php` — registration config
4. Controls in `src/js/editor/post-settings/index.js`

Connect your beehiiv account from **beehiiv → Settings** in wp-admin. OAuth credentials are stored encrypted in the `beehiiv_oauth` option.

For local development without a release build, set overrides in `wp-config.php` (or via Doppler / `.wp-env.override.json` as above):

```php
define( 'BEEHIIV_REGISTRATION_TOKEN', 'your_registration_token_here' );
define( 'BEEHIIV_OAUTH_BASE_URL', 'https://app.example.test:8443' ); // optional
define( 'BEEHIIV_API_BASE_URL', 'https://api.example.test:8443/v2' ); // optional
define( 'BEEHIIV_SSLVERIFY', false ); // optional; local private CA only
```

Post template for API payloads uses the plugin default `post_template_id`; omit `post_template_id` from the request when unset (`Newsletter\PostSettingsBuilder`).

## WordPress VIP runtime config

On WordPress VIP, the platform defines `VIP_BEEHIIV_CONFIG` before the plugin loads. It is a plain PHP array built from the config form in the VIP Dashboard. The plugin reads it in `Beehiiv\OAuth\Config`. The field is declared in `vip-manifest.yaml`.

| Key            | Type | Required | Effect                                                                 |
| -------------- | ---- | -------- | ---------------------------------------------------------------------- |
| `api_base_url` | url  | No       | Overrides the beehiiv API base URL. Empty or invalid values are ignored. |

The plugin resolves the API base URL in this order: `VIP_BEEHIIV_CONFIG['api_base_url']`, then the `BEEHIIV_API_BASE_URL` constant from `wp-config.php`, then the production default. The plugin never fatals on missing or malformed config. It falls back to the next source.

Valid example:

```php
define( 'VIP_BEEHIIV_CONFIG', [
	'api_base_url' => 'https://api.example.test/v2',
] );
```

Incomplete example (setup in progress, the field saved blank). The plugin ignores the blank value and uses the default API URL:

```php
define( 'VIP_BEEHIIV_CONFIG', [
	'api_base_url' => '',
] );
```

Test fixtures for the valid, minimal, incomplete and invalid states live in `tests/phpunit/fixtures/`.

## Linting

```bash
npm run lint
```

Or individually: `lint:js`, `lint:css`, `lint:php`. Autofix variants: `lint:js:fix`, `lint:css:fix`, `lint:php:fix`, plus `npm run format` for Prettier.

On every pull request (and pushes to `main` / `master`), [`.github/workflows/lint.yml`](.github/workflows/lint.yml) runs JS, CSS, and PHP lint under the required check names `Lint (7.4)` through `Lint (8.5)`. These labels identify static compatibility targets. Targets **7.4–8.1** run on patched PHP **8.4.28**; targets **8.2–8.5** run on their patched branches listed above. Each job passes `--runtime-set testVersion <target>-` to PHPCS, keeping end-of-life PHP versions out of CI execution.

The pinned PHPCompatibility **9.3.5** rules provide partial static checks and predate PHP 8. They do not cover all PHP 8 changes or replace runtime and PHPUnit coverage on the target versions.

### WordPress release candidate and Plugin Check

Two more checks run beside lint and tests. Neither edits the `Test` or `Lint` workflows.

- **WordPress RC** ([`.github/workflows/wp-rc.yml`](.github/workflows/wp-rc.yml)) runs the PHPUnit tests on PHP 8.4 against the newest WordPress release candidate, on every pull request and every Monday at 06:00 UTC. `scripts/find-wp-rc.js` finds the candidate from the WordPress.org version check API. When there is no candidate, the test job is skipped. A failure here is a **warning only**: do not add `PHPUnit (WP release candidate)` to the required status checks. Run the lookup yourself with `node scripts/find-wp-rc.js`, and pin a local environment to the result with `npm run env:set-version -- --wp=<version>`.
- **Plugin Check** ([`.github/workflows/plugin-check.yml`](.github/workflows/plugin-check.yml)) builds the release archive with `npm run build:zip`, unpacks it, and runs the official [Plugin Check action](https://github.com/WordPress/plugin-check-action) on those files. Plugin Check **errors fail the check**. Warnings are listed and never fail it.

## Releasing (maintainers)

Only accounts with commit access to the WordPress.org `beehiiv` plugin can publish releases and asset updates.

Merging to `main` does **not** publish a new plugin version to WordPress.org. Deploy runs only when a **stable** GitHub Release is published (not on tag pushes or pre-releases), so beta tags can be used for testing without shipping to WordPress.org.

### New plugin version

1. Land changes on `main` via PR (CI must pass).
2. Bump the version in `beehiiv.php` and `readme.txt` (`Stable tag` + changelog).
3. Publish a GitHub Release for that version (e.g. tag `1.0.1`) — do **not** mark it as a pre-release.
4. [`.github/workflows/deploy.yml`](.github/workflows/deploy.yml) builds the plugin and deploys it to WordPress.org (`trunk`, `tags/<version>`, and `assets` from `.wordpress-org/`).
