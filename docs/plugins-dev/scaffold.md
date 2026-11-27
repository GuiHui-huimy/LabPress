# Plugin Scaffold

`bin/make-plugin.php` creates a Manifest v2 plugin with a front route, JSON route, admin page, settings schema and two language catalogs.

```bash
php bin/make-plugin.php reading-list --name="Reading List" --author="LabPress"
```

Options:

| Option | Meaning |
| --- | --- |
| `--name=` | Human-readable plugin name |
| `--author=` | Manifest author |
| `--description=` | Manifest description |
| `--version=` | Initial version, default `0.1.0` |
| `--output=` | Target directory, default `plugins/{slug}` |
| `--content-type` | Also declare a `ContentTypes` example with an activation table |
| `--force` | Overwrite an existing target directory |

The generated plugin contains:

```text
reading-list/
├── plugin.json
├── plugin.php
├── README.md
└── languages/
    ├── zh_CN/plugin.php
    └── en_US/plugin.php
```

The scaffold deliberately uses only public extension points:

- `Router` for `/reading-list` and `/reading-list/api`;
- `Admin\Registry` for the settings page;
- manifest `settings` for the `greeting` field (the core registers the schema after loading the plugin);
- `ContentTypes` and `plugin_activation` only when `--content-type` is passed.

After generating, run the same checks as a distributed package:

```bash
php tools/lint-plugin.php plugins/reading-list --strict-version-sync --strict-php-header
```

Then activate the plugin from the admin panel and replace the sample routes and settings.

## Hook documentation

`php tools/generate-hooks-docs.php` scans string-literal `doAction` / `doActionForPlugin` / `applyFilters` calls in `core`, `includes`, `admin`, `plugins` and `examples`, and writes [Hook Index](hooks-index.md). Dynamic hook names are omitted by design. CI runs it with `--check` so the index cannot drift silently.
