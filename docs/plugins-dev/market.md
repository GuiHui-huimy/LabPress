# Plugin Market

v1.4.1 keeps the server-rendered market page, compatibility preflight, and checksum-verified install path from v1.4.0, with the registry endpoint now built into the core.

## Configuration

The registry endpoint is built into the core (`LabPress\Plugin\MarketClient::DEFAULT_ENDPOINT`). It is deliberately not a site setting, so an operator cannot accidentally point the admin market at an arbitrary host. A branded/official deployment changes that one constant in code.

Only runtime limits remain configurable in `storage/config/site.php`:

```php
return [
    // ...
    'market' => [
        'cache_ttl' => 300,
        'remote_install' => true,
        'allowed_hosts' => ['*.cdn.example.com'],
        'allow_http' => false,
    ],
];
```

`remote_install` is deliberately off by default; turning it on allows the install button to call the package installer. `allowed_hosts` limits package download hosts. When it is empty, only the built-in endpoint host is allowed. `allow_http` is for local development only and is accepted exclusively for `127.0.0.1`, `localhost` and `::1`.

## Registry format

```json
{
  "plugins": [
    {
      "slug": "reading-list",
      "name": "Reading List",
      "version": "1.2.0",
      "description": "A small reading list plugin.",
      "author": "Example Studio",
      "homepage": "https://example.com/reading-list",
      "download_url": "https://market.example.com/packages/reading-list-1.2.0.zip",
      "sha256": "64 lowercase hex characters",
      "requires_core": ">=1.4.0",
      "requires_php": ">=8.1"
    }
  ]
}
```

The client accepts `requires_core` or the legacy alias `min_core`. Items with an invalid slug, missing sha256, non-HTTPS download URL, incompatible core/PHP, or an already installed slug are rendered with a disabled button and a reason.

## Install sequence

1. The admin page fetches the index and caches it under `storage/cache/market.json` for `cache_ttl` seconds.
2. The install form posts only the slug and a CSRF token; the client re-fetches the index and resolves the package itself.
3. The downloader validates every redirect hop, pins the resolved public IP, caps the package at 20MB, and checks the sha256 before handing the ZIP to `PackageInstaller`.
4. `Manager::discover()` refreshes the plugin row. The plugin stays inactive until an administrator enables it.

Failures are returned as stable codes such as `sha256_mismatch`, `host_not_allowed`, `remote_disabled`, and `download_failed`; the UI prefixes them with a translated message.

## Security boundaries

- The registry endpoint is a core constant, not administrator input; package URLs are resolved server-side.
- Package downloads require HTTPS, no URL credentials, an allow-listed host, a public resolved IP, and an exact checksum match.
- The installer still performs its own ZIP entry, path traversal, size, extension and single-root checks.
- Market installation never activates a plugin automatically.
