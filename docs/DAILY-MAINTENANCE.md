# CORE daily automated maintenance

CORE 0.1.250 includes a read-only integrity audit and a CLI scheduler gate. The patch does **not** install a server cron entry automatically.

## Configure the daily run

Edit `config/app.php`:

```php
'maintenance' => [
    'enabled' => true,
    'daily_time' => '03:00', // 24-hour time
    'timezone' => 'UTC',
],
```

Set `timezone` to the server/operator timezone you want to use (for example `America/Denver`). `daily_time` accepts `HH:MM` from `00:00` through `23:59`.

## Install the cron trigger

Find the PHP CLI binary on the CORE host:

```sh
command -v php
```

Add a cron entry for the CORE application user. Replace the PHP path and application path with the actual host values:

```cron
* * * * * /usr/bin/php /var/www/html/core-game/bin/core-maintenance.php >/dev/null 2>&1
```

The script checks the configured time and a once-per-day marker, so the every-minute trigger runs the audit only once after the designated time. If the server is down at the scheduled time, the first cron invocation after it returns will perform that day's run. The maintenance lock prevents overlapping runs.

To test manually:

```sh
php /var/www/html/core-game/bin/core-maintenance.php --force
```

A forced run bypasses the daily time/marker gate but still uses the same lock and reporting process.

## Reports

- `storage/logs/maintenance/YYYY-MM-DD.json` — report for the day.
- `storage/logs/maintenance/latest.json` — latest completed report.
- `storage/logs/maintenance/maintenance.log` — compact append-only status history.

Reports include start/completion timestamps, overall status, scanned file count, check count, severity counts, and individual findings with file/record locations.

## Safety model

The initial scanner is read-only. It does not delete content, repair references, rewrite character records, or change player data. `repairs_performed` remains zero. Findings must be reviewed by an administrator; repair automation will be introduced only for explicitly classified safe/reversible operations. The initial schema-aware checks cover JSON readability and known item references in global recipes, discoveries, ship modules, Universe recipes and mining mappings. Additional module checks are expected as CORE expands.

The Workbench exposes manual integrity scans and the latest report under **Operations & QA**. Those endpoints are restricted to the development environment and a local/private network, consistent with the current Workbench security model.
