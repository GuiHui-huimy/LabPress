# Services

LabPress 1.4.0 adds a small lazy service container. It is the difference between "a plugin can add a page" and "a plugin can replace an engine".

## Contract and defaults

The kernel ships three contracts and default implementations:

| Service | Contract | Default | Purpose |
|---------|----------|---------|---------|
| `i18n` | `LabPress\Contracts\I18nInterface` | `LabPress\Service\CoreI18n` | Translation lookup and locale metadata. |
| `media` | `LabPress\Contracts\MediaInterface` | `LabPress\Service\CoreMedia` | Local `uploads/` URLs, paths, deletion. |
| `search` | `LabPress\Contracts\SearchInterface` | `LabPress\Service\CoreSearch` | SQL search over built-in content. |

Every built-in name has a default, so the site still works with no plugins. `Services::get()` is lazy: a provider class is only constructed on the first `get()`.

## Providing a service

Register during plugin boot, before other code calls the service:

```php
use LabPress\Contracts\I18nInterface;
use LabPress\Services;

final class MyI18n implements I18nInterface
{
    public function translate(string $key, string $module = 'common', ?string $locale = null): string
    {
        return strtoupper($key);
    }

    public function locale(): string
    {
        return getLocale();
    }

    public function available(): array
    {
        return [];
    }
}

Services::provide('i18n', MyI18n::class, [
    'priority' => 5,
    'plugin'   => 'my-plugin',
]);
```

Rules:

- Lower `priority` wins. Default priority is `10`.
- The provider may be a class name or a factory `fn(Services $services) => new MyI18n()`.
- The provider must implement the declared contract. A wrong type fails at `get()`, not silently falls back.
- `plugin` is recorded so deactivation can call `withdrawOwner()` and restore the default.
- The kernel reads strings through `Services::get('i18n')`; replacing that service changes `__()` for the whole request.

## Explicit replacement

Site configuration can lock a service. Copy `storage/config/services.example.php` to `storage/config/services.php`:

```php
return [
    'search' => [
        'class' => \App\Search\MeilisearchAdapter::class,
        'priority' => 100,
    ],
];
```

`replace()` is explicit and rejects later normal `provide()` calls for the same name with `ServiceConflictException`. This prevents a plugin from silently overriding a hosting-level decision.

## Lifecycle

```php
Services::has('search');       // true if a provider or built-in default exists
Services::get('search');       // object; throws if no default and no provider
Services::teardown('search');  // calls provider->teardown() and forgets the instance
Services::withdrawOwner('my-plugin');
```

`Manager::deactivate()` and `Manager::uninstall()` call `withdrawOwner()` automatically. A provider may implement:

```php
public function teardown(): void
{
    // flush caches, close clients, remove request-scoped hooks
}
```

## What this is not

- It is not a full PSR-11 container: no autowiring, no constructor reflection.
- It does not hot-swap a service after the page has already rendered; PHP requests are short-lived.
- `CoreSearch` is a small SQL fallback, not a relevance engine. Replace it when search quality matters.

## Verification

```bash
php tests/services.php
```

The service test covers defaults, priority, lazy factories, contract validation, explicit replacement, owner withdrawal, and manifest declarations.
