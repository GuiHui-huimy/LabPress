# Content Types

`ContentTypes` is a declaration layer for plugin-owned content. It does not create tables or copy an entire CMS: the plugin keeps its schema, migrations and activation logic; the kernel reads and writes only the columns declared here.

## Declare a type

```php
use LabPress\Content\ContentTypes;

ContentTypes::register([
    'key' => 'notes',
    'label' => 'Notes',
    'table' => 'example_notes',
    'id_field' => 'id',
    'fields' => [
        'title' => [
            'type' => 'text',
            'label' => 'Title',
            'required' => true,
            'translatable' => true,
            'searchable' => true,
            'list' => true,
            'maxlength' => 200,
        ],
        'summary' => ['type' => 'text', 'label' => 'Summary', 'translatable' => true],
        'body' => ['type' => 'textarea', 'label' => 'Body', 'translatable' => true],
        'published' => ['type' => 'boolean', 'label' => 'Published', 'list' => true],
    ],
    'admin' => ['title' => 'Notes', 'permission' => 'all', 'page' => 'content-notes'],
    'api' => ['public' => true],
    'i18n' => ['entity' => 'notes'],
    'list' => ['per_page' => 10],
]);
```

`key` must match `[a-z][a-z0-9_-]{1,63}`; `table` and `id_field` must be valid identifiers. The plugin owns the table. A typical activation hook runs `CREATE TABLE IF NOT EXISTS` and seeds demo rows; see `examples/example-notes/plugin.php`.

## Field metadata

| Key | Meaning |
| --- | --- |
| `type` | `text`, `textarea`, `richtext`, `number`, `boolean`, `date`, `select`, `url`, `email`, `color` |
| `label` | Admin label |
| `required` | Reject create when the field is absent |
| `translatable` | Register the field with `I18n\EntityRegistry`; reads overlay the active locale |
| `searchable` | Include the column in generic search |
| `list` | Show the column in the admin list |
| `readonly` | Never writable through the generic repository or admin form |
| `maxlength` | Reject longer strings |
| `options` | Select options as `value => label` |
| `placeholder` | Admin input placeholder |

`id`, `created_at` and `updated_at` are reserved and never treated as writable fields.

## Generated admin page

Unless `admin.enabled` is `false`, registration adds an admin page at `?view=content-{key}`. It provides search, pagination, create and edit forms, CSRF protection and permission checks. The page is registered through `LabPress\Admin\Registry` and removed when the owning plugin is deactivated or uninstalled.

A plugin that needs a richer editor can set `admin.enabled` to `false` and register its own page while still using `ContentRepository` for storage.

## Repository

```php
use LabPress\Content\ContentRepository;

$page = ContentRepository::paginate('notes', [
    'page' => 1,
    'per_page' => 10,
    'search' => 'router',
    'filters' => ['published' => 1],
    'order' => 'id',
    'direction' => 'DESC',
]);

$item = ContentRepository::find('notes', 42);
$id = ContentRepository::create('notes', ['title' => 'Hello', 'published' => 1]);
ContentRepository::update('notes', $id, ['title' => 'Hello again']);
ContentRepository::delete('notes', $id);
```

The repository quotes identifiers, binds values, filters only declared columns, and rejects unknown or read-only fields with `InvalidArgumentException`. It never creates schema, never touches undeclared columns, and does not provide transactions or joins — use `LabPress::db()` inside the plugin when a domain operation needs them.

## API

Registering a type also exposes read-only endpoints:

```text
GET /api/v1/content/{type}
GET /api/v1/content/{type}/{id}
```

Query parameters: `page`, `per_page` (1–100), `search`. Public access is the default; set `api.public` to `false` and `api.permission` to a capability for a guarded endpoint. A plugin can add a domain-specific API route (for example `/api/v1/notes`) when it needs custom filters or response shape.

## i18n

Translatable fields are registered as an i18n entity, defaulting to the content type key. Reads use `LabPress\I18n\Repository::prefetch()` once per page, so a list of 20 rows does not issue 20 queries. Source-language rows are returned unchanged when no translation exists.

## Ownership and teardown

`ContentTypes::register()` uses the current plugin slug as owner. Re-registering the same key from the same owner is idempotent; registering it from another owner throws `RuntimeException`. `Manager::deactivate()` and `Manager::uninstall()` call `ContentTypes::removeOwner($slug)`, which removes the type, generated admin page and entity registration. Data is retained unless the plugin explicitly drops its table.

## Reference plugin

`examples/example-notes` is a complete example: table creation, type registration, admin CRUD, `/notes`, `/notes/{id}`, `/api/v1/notes`, a `per_page` setting, seeded demo rows and translatable fields. Copy it into `plugins/example-notes` to try it.
