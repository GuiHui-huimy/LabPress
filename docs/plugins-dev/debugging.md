# Debug panel

`?view=debug` is an administrator-only view for inspecting the current request without attaching a profiler.

## What it shows

- **Request summary**: method, path, locale, version, duration and memory.
- **SQL counter**: the approximate number of statements executed on the current connection. It uses MySQL/MariaDB's session `Questions` counter and is deliberately labelled as approximate.
- **Plugin load order**: every `plugins` row with its priority, active state, whether `Manager::load()` succeeded and the load position.
- **Hook registration**: action and filter names, priority, accepted argument count, owning plugin and a callback label. Closures are labelled with their basename and start line; no closure source is rendered.
- **Service container**: contract, default implementation, current instantiated class and every provider with owner/priority.
- **Translation hits**: catalog lookups, hits, misses and per-module hit rates for the current request.

## APIs behind the panel

- `LabPress\Plugin\Manager::debugInfo()`
- `LabPress\Hooks::inspect()`
- `LabPress\Services::inspect()` / `Service\Container::inspect()`
- `LabPress\I18n\Translator::stats()`
- `lp_sql_query_count()`

All snapshots are read-only. `inspect()` does not instantiate services; the active class is only shown when the service has already been resolved during this request.

The SQL counter starts after the PDO connection is created in `includes/bootstrap.php`; `Questions` includes statements made by the counter query itself, which is why the panel describes it as an approximation.
