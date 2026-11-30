# Upgrading to v1.4.0

v1.4.0 adds the plugin ecosystem layer: a service container, plugin routes, content types, the plugin market client, language-prefixed URLs, scheduled jobs, a debug panel, and CI/static analysis. Existing pages, plugins, content, and translations are preserved.

## 1. Before Deploying

1. Back up the database and `storage/config/site.php`.
2. Confirm PHP 8.1 or newer with `curl`, `zip`, `mbstring`, and `pdo_mysql`.
3. Deploy the v1.4.0 files over the current installation. Keep your existing `storage/config/site.php` and uploads.
4. Run the migration:

```bash
php bin/migrate.php up
```

The expected final schema version remains `20261127_0004_official_plugin_versions`; v1.4.0 adds no new core tables.

## 2. Language URLs

Public pages now use a language prefix:

- `/zh/projects`, `/en/projects`
- `/zh/` for the homepage
- `/zh/assets/...` for static files under a prefix

The router issues a 301 from legacy `?lang=en_US` links and from unprefixed pretty paths to the site default language. Existing root `.php` files remain directly accessible for compatibility; their canonical URL points at the prefixed page.

After deploying, check:

- the language switcher keeps the current page and query string;
- `canonical`, `hreflang`, and `og:locale` are present in the page source;
- `/zh/projects` and `/en/projects` both return 200;
- `/zh/assets/css/projects.css` returns `text/css`.

The repository includes `router.php` and additive `.htaccess` rules. Apache hosts use them directly. Hosting panels that manage rewrites can select the existing "pretty URL" preset; no new rewrite target is required.

## 3. Plugin Market

As of v1.4.1 the registry endpoint is built into the core (`MarketClient::DEFAULT_ENDPOINT`) and no longer lives in `storage/config/site.php`. Keep only the optional runtime keys:

```php
'market' => [
    'cache_ttl' => 300,
    'remote_install' => false,
    'allowed_hosts' => [],
    'allow_http' => false,
],
```

`market.endpoint` from 1.4.0 is ignored and can be deleted. Keep `remote_install` false for browsing only. When enabling installation, provide an allowlist and publish SHA-256 values in the registry. Downloads are HTTPS-only, limited to 20MB, resolved to public IPs, and checked again after installation. Installed plugins are discovered but not activated automatically.

The admin page is **Plugins → Plugin Market** (`?view=plugins-market`). It renders from the server-side registry; the browser never supplies the download URL or hash.

## 4. Scheduled Jobs

v1.4.0 registers three core jobs:

| Job | Interval | Purpose |
|---|---|---|
| `backup` | 24 hours | Gzip SQL backup in `storage/backups/`, newest 7 kept |
| `cache_warm` | 1 hour | Locale metadata and optional market cache |
| `market_check` | 6 hours | Market compatibility summary |

Run manually from **Admin → Scheduled Jobs** (`?view=schedule`) or from the CLI:

```bash
php bin/schedule.php status
php bin/schedule.php run
```

For unattended runs, use the hosting panel's cron feature to call `php /path/to/bin/schedule.php run` every five minutes. The scheduler is CLI-only and uses file locks.

## 5. Content Types and Plugin Routes

Plugins can now declare content types and routes without editing core files. The reference plugin is `examples/example-notes`:

```bash
cp -r examples/example-notes plugins/example-notes
```

Activate it from **Plugins → Installed Plugins**, then check:

- `?view=content-notes` for the generated admin CRUD page;
- `/zh/notes` and `/zh/notes/1` for front routes;
- `/api/v1/notes` for the JSON API.

A new plugin can be generated with:

```bash
php bin/make-plugin.php --slug=reading-list --name="Reading List" --with-content-type
```

## 6. Debug Panel

**Admin → Debug** (`?view=debug`) shows plugin load order, hook owners, service providers, approximate SQL query count, and per-module translation hit rates. It does not instantiate services merely to inspect them.

## 7. Post-Upgrade Checks

- Homepage and all nine public page types return 200 in `zh_CN` and `en_US`.
- Language-prefixed assets load with the correct MIME type.
- Legacy `?lang=` links redirect once, without a redirect loop.
- Admin login, plugin list, plugin market, schedule, traces, and debug pages render without warnings.
- `php tools/i18n-check.php` passes.
- `php tools/generate-hooks-docs.php --check` passes in a clean repository.
- `php bin/schedule.php run backup` creates a readable `.sql.gz` file.
- Official plugins still load and their admin pages remain reachable.
