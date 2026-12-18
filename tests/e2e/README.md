# E2E tests

Browser end-to-end tests for the Municipio deployment, written with [Pest](https://pestphp.com) and the [Pest browser plugin](https://pestphp.com/docs/browser-testing), which drives Playwright/Chromium.

This is a separate Composer project (PHP 8.3+). Nothing in it is part of the root `composer.lock` or the deployed package.

## Layout

```
tests/e2e/
├── composer.json        Pest + scripts (test, test:clean, env:up, env:down)
├── phpunit.xml          Test suite and default E2E_* settings
├── package.json         Playwright runtime for the browser plugin
├── environment/         Clean Docker environment (composer test:clean)
│   ├── docker-compose.yml
│   ├── fixtures/        Files mounted into the container, e.g. events.json
│   ├── mu-plugins/      Mu-plugins mounted into the container (e2e-mail-catcher.php)
│   ├── seed.php         Test data, runs once per network site
│   └── test-clean.sh    Build, start, seed, test, tear down
├── patches/             Local fixes to dependencies
└── tests/
    ├── Pest.php         Browser configuration
    ├── Helpers/         Shared helpers, loaded by Pest automatically
    │   ├── site.php        siteUrl(), subsitePath(), requireEnv(), waitUntil()
    │   ├── admin.php       loginAsSuperadmin(), createPost(), createPage(), suspendAutosave()
    │   ├── blockEditor.php publishOnePage(), insertBlock(), waitForBlockContent(), saveInBlockEditor()
    │   ├── modularity.php  openModularityEditor(), openArchiveModulesEditor(), openPostTypeModulesEditor(), addTextModule(), ...
    │   ├── externalContent.php  setSchemaTypeForPostType(), setJsonImportSource(), syncExternalContent(), fixturePath(), ...
    │   ├── media.php       uploadMediaFile(), setFeaturedImage(), fetchImageInfo(), setInputFile(), localFixturePath(), ...
    │   └── mail.php        lastMailTo(), waitForMailTo(), passwordResetLink(), requireMailCatcher()
    ├── Fixtures/        Files the browser sends, e.g. uploads (localFixturePath())
    └── Browser/         Tests, one folder per area
        ├── Frontend/
        ├── Admin/
        ├── ExternalContent/
        └── Modularity/
```

## Setup (once)

```bash
cd tests/e2e
composer install
composer setup   # npm install + Playwright Chromium (with system deps)
```

## Running

```bash
composer test                       # from tests/e2e
composer test:e2e                   # from the repository root
composer test -- --filter=login     # run a subset
composer test -- --headed           # watch the browser
composer test -- --debug            # pause on failure
```

When a test fails, a screenshot is saved in `tests/Browser/Screenshots/`.

## Target site

Tests run against `E2E_BASE_URL`. Its default, `http://localhost:8080`, and the admin credentials (`superadmin` / `superadmin`) are set in `phpunit.xml`. A real environment variable overrides them:

```bash
E2E_BASE_URL=https://my-codespace-80.app.github.dev composer test
```

WordPress' site URL in the dev container is `http://localhost:8080`, but inside the container only port 80 listens. `.devcontainer/scripts/e2e-port-forward.sh` runs on container start and forwards 8080 to 80. If the tests fail with `ERR_CONNECTION_REFUSED`, run that script by hand.

## Clean environment

[`environment/docker-compose.yml`](environment/docker-compose.yml) builds the image from your checkout (`docker/Dockerfile`) and runs a fresh **subfolder multisite**: the main site plus `/subsite/`, on http://localhost:9090. The database lives in memory, so each run starts from a new install.

```bash
composer test:clean                         # build, start, run the suite, tear down
composer test:clean -- --keep               # leave the environment running afterwards
composer test:clean -- --no-build           # reuse the image from the last build
composer test:clean -- -- --filter=subsite  # pass options to Pest after a second --
composer env:up / composer env:down         # manage the environment by hand
```

Building needs an ACF Pro key. `ACF_PRO_KEY` is used if set; otherwise the key is read from Composer's global `auth.json`. The first build takes several minutes. To test a prebuilt image instead, set `E2E_IMAGE` (e.g. a `ghcr.io` tag) together with `--no-build`.

After the stack is up, [`environment/seed.php`](environment/seed.php) runs once per network site through `wp eval-file`. Put test data and settings there, such as Modularity options, rather than setting them through the admin UI in tests. It only runs for `test:clean`, not against the dev container site.

Besides Modularity options, the seed creates the `e2e-post-type` post type (through Municipio's custom post types option) with one post, "E2E Post", for the archive modules and post type modules tests. Tests refer to it as `E2E_POST_TYPE`. It also creates an empty `e2e-event` post type (`E2E_EVENT_POST_TYPE`) for the external content test, which connects it to the Event schema type and syncs it from `environment/fixtures/events.json`. It also creates the `e2e-reset` user (`E2E_RESET_USER`), a subscriber on every site, for the password reset test, and gives the subsite the main site's `http` scheme: the `multi-network-urls` mu-plugin sets `https` on every new site, which the environment doesn't serve. It also sets Municipio's block editor option to "Only on template (onepage)", so pages with the One Page template open in the block editor and everything else in the classic editor, and turns off the block editor's welcome guide for the network admins. Tests that rely on seeded data fail against a site that wasn't seeded.

`environment/fixtures/` is mounted read-only at `/e2e-fixtures` in the container, for files that WordPress reads from the server, such as JSON sources. Use `fixturePath('events.json')` to get a file's path as WordPress sees it. The events are dated far in the future, because the event archive hides past events.

The script sets these for Pest:

| Variable | Value |
| --- | --- |
| `E2E_BASE_URL` | `http://localhost:9090` (`E2E_PORT` changes the port) |
| `E2E_SUBSITE_PATH` | `/subsite/`; tests that need it are skipped when it is unset |
| `E2E_FIXTURES_DIR` | `/e2e-fixtures`, where `environment/fixtures/` is mounted in the container |
| `E2E_MAIL_CATCHER` | `1`: the site keeps its mail for the tests; tests that need it are skipped when it is unset |
| `E2E_ADMIN_USER` / `E2E_ADMIN_PASSWORD` | `superadmin` / `superadmin`, used both to install the site and to log in |

### Mail

The site sends no real mail here. [`environment/mu-plugins/e2e-mail-catcher.php`](environment/mu-plugins/e2e-mail-catcher.php) is mounted as a mu-plugin; it answers `wp_mail()` as sent and keeps the last 20 messages. Tests read the newest one to an address with `lastMailTo()` or `waitForMailTo()`, through `GET /wp-json/e2e/v1/mail?to=<address>`. Anyone who can reach the site can read that mail, password reset links included, so the plugin is only mounted by `environment/docker-compose.yml` and must never be part of the image. Tests that need it call `requireMailCatcher()` and are skipped unless `E2E_MAIL_CATCHER` is set.

## CI

[`.github/workflows/e2e-browser-tests.yml`](../../.github/workflows/e2e-browser-tests.yml) runs the suite on every pull request. It builds the image with a layer cache, then runs `environment/test-clean.sh --no-build`. When a test fails, the run's `e2e-failure` artifact holds the screenshots and the container logs.

Pull requests from forks are skipped, because building the image needs the `ACF_PRO_KEY` secret.

## Writing tests

Put tests in `tests/Browser/<Area>/<Feature>Test.php`, e.g. `tests/Browser/Admin/PostsTest.php`. Add a new area folder when a test doesn't fit an existing one.

Put steps shared by several tests in `tests/Helpers/`, in the file for their topic (or a new one). Keep the tests themselves to what they check.

Always build URLs with `siteUrl('/path')`. A relative path passed to `visit()` makes the plugin start its own HTTP server instead of hitting WordPress.

```php
it('shows the search page', function () {
    visit(siteUrl('/?s=test'))
        ->assertPresent('#main-content')
        ->assertNoJavaScriptErrors();
});
```

Selectors must start with `#`, `.` or `[`, or contain CSS combinators. A bare word like `main` is looked up as an id or name, then as visible text.

## Patches

`patches/` holds local fixes to dependencies. [cweagans/composer-patches](https://github.com/cweagans/composer-patches) applies them on every `composer install`.

- `pest-plugin-browser-static-setvalue.patch` fixes a PHP 8.3+ deprecation (`ReflectionProperty::setValue()` called with a class name) that plugin 4.x raises whenever an assertion is retried. Plugin 5.x fixes it upstream but needs PHP 8.4, so drop this patch when you upgrade.

- `pest-plugin-browser-fail-fast.patch` makes failing steps fail within about the browser timeout (`pest()->browser()->timeout()` in `tests/Pest.php`). With Playwright 1.65, which this project needs (1.59 has no Chromium for Ubuntu 26.04 on arm64), Playwright never answers a `click()` or `fill()` on an element that doesn't exist, and the plugin waited for that answer forever. The patch stops waiting shortly after the request's timeout. It also makes the plugin's final retry after the timeout quick, instead of waiting the whole timeout a second time.

After changing a patch, run `composer patches-relock && composer patches-repatch`.
