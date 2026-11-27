# Language URLs

v1.4.0 gives every public page a stable language prefix while keeping the old entry points usable.

## URL forms

| Locale | Prefix | Example |
|---|---|---|
| `zh_CN` | `/zh` | `/zh/projects` |
| `en_US` | `/en` | `/en/projects` |
| `ja_JP` | `/ja` | `/ja/projects` |

Prefixes are derived from the locale folder name: the part before `_` becomes the URL segment. A locale metadata file can override this with an optional `url_prefix` field.

The prefix is resolved by `router.php` before any page code runs. `LABPRESS_LANG_PREFIX` and `LABPRESS_LOCALE_FROM_PATH` are defined for the request, `$_GET['lang']` is set, and `getLocale()` gives the path locale priority over the language cookie.

## Root pages and assets

`/zh/projects` includes the existing `projects.php`; the browser URL stays prefixed. A `<base href="/zh/">` element lets relative links and assets keep working, and `router.php` maps `/zh/assets/...`, `/zh/images/...` and `/zh/uploads/...` back to the real root directories. On Apache the `.htaccess` rule does this before the front controller, so static files do not go through PHP.

Root pages remain available for compatibility, but their canonical URL is the prefixed one. The language switcher preserves the current path and query string:

```
/zh/projects?category=lab&page=2  →  /en/projects?category=lab&page=2
```

Old `?lang=en_US` links and pretty root paths such as `/projects` return a 301 to the prefixed URL on public GET requests. Admin, API, installer and storage paths are never redirected.

## SEO output

`lp_seo_meta()` emits:

- a canonical URL with the current prefix;
- one `<link rel="alternate" hreflang="...">` for every available locale;
- `x-default` pointing at the site's default locale;
- `og:url` and `og:locale`.

The canonical URL keeps meaningful query parameters such as `category`, `id` and `page`, but drops `lang`.

## Plugins

- Register routes as usual; `Router` strips the language prefix before matching and re-adds it in `Router::url()`.
- `lp_route('notes.show', ['id' => 3])` returns `/zh/notes/3` when the current request is prefixed.
- `lp_localized_url('/projects.php')` prefixes internal page links while leaving `/admin`, `/api`, `/assets`, `/uploads`, `/storage` and external URLs alone.
- A plugin that renders its own HTML should include `lp_html_base()` in `<head>` and `lp_seo_meta()` after the title. `examples/example-notes` is the reference implementation.
- API routes stay callable without a language prefix; a prefixed API URL also resolves, but canonical API links should remain unprefixed.
