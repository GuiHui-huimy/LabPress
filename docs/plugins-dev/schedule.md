# Scheduled jobs

LabPress v1.4.0 ships a small file-backed scheduler for deployment work that should not run on every web request.

## Core jobs

| Job | Interval | What it does |
|---|---|---|
| `backup` | 24 hours | Writes a gzip-compressed logical SQL dump to `storage/backups/`, keeps the newest 7 files. |
| `cache_warm` | 1 hour | Loads locale metadata and refreshes the market index when `market.endpoint` is set. |
| `market_check` | 6 hours | Re-fetches the market index and counts incompatible packages. |

## Running

From the project root:

```bash
php bin/schedule.php status
php bin/schedule.php run
php bin/schedule.php run backup
```

`run` without a job name executes every due job, at most ten per invocation. The admin page at `?view=schedule` shows the last result, next run time and a manual "Run now" button.

Each job uses a non-blocking file lock, so overlapping scheduler ticks return `locked` instead of running a backup twice. State is stored in `storage/schedule/state.json`; deleting it makes every job due on the next run.

## Registering a plugin job

```php
\LabPress\Support\Schedule::register(
    'reading-list.refresh',
    static fn(): array => ['updated' => 0],
    3600,
    ['owner' => 'reading-list', 'description' => 'Refresh external reading-list metadata.']
);
```

Intervals are seconds and must be at least 60. A job callback may return a scalar or array; the value is shown in the admin result column. Exceptions are logged and stored as the job error without stopping other jobs.

## Deployment

Use the hosting panel's cron feature or a single system cron entry calling `php /path/to/bin/schedule.php run` every five minutes. No web endpoint is exposed for scheduling, so the scheduler stays CLI-only and cannot be triggered by an anonymous request.
