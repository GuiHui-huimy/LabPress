# Tracing

v1.4.0 writes an append-only trace for every web request and lets plugins add their own events. The purpose is auditability: "who did what, to which target, with what result" should be answerable without reading the application log.

## Storage

`storage/logs/trace-YYYYMMDD.jsonl` — one JSON object per line:

```json
{"ts":"2026-11-27T18:40:00+08:00","request_id":"...","actor":"admin","ip":"127.0.0.1","action":"request","target":"/projects","result":"ok","context":{"method":"GET","status":200,"duration_ms":18,"route":"projects.index"}}
```

The kernel writes the `request` event at shutdown. The path is stored without query values, and the file is restricted to `0600` where the OS permits it.

## Plugin events

```php
use LabPress\Support\Trace;

Trace::event('reading_list.export', 'reading-list.csv', 'ok', [
    'rows' => 120,
    'format' => 'csv',
]);
```

Keep context small and non-sensitive: counts, IDs, formats, status codes. Do not put passwords, tokens, full query strings, or article bodies into a trace.

## Read

```php
$rows = Trace::read('2026-11-27', 200, [
    'action' => 'request',
    'result' => 'error',
    'actor' => 'admin',
]);
```

`read()` returns newest first. `Trace::dates()` lists available daily files.

## Admin view

`/admin/index.php?view=traces` shows the current day's events with date, action, result and actor filters. The view is read-only and escapes every value; it does not offer download or deletion.

## Switch and retention

`storage/config/features.php`:

```php
return [
    'trace.enabled' => true,
];
```

Set it to `false` to stop writes immediately. There is no automatic deletion in v1.4.0; rotate or archive daily files according to your retention policy. The trace directory is already protected by `storage/.htaccess`.

## Cost

One `file_put_contents` append per event with `LOCK_EX`. The request event is written once at shutdown, so tracing does not add a query per page. If a request produces many plugin events, prefer one event with aggregate context over one event per item.

## Test

```bash
php tests/trace.php
```
