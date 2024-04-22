# php-cron-expression-explainer

A zero-dependency **PHP 8.3** library and CLI for parsing standard and extended cron expressions, translating them into clear natural English, computing next run timestamps across timezones (including leap years and DST transitions), and detecting overlapping execution windows between scheduled jobs.

## Highlights

- **PHP 8.3 native design**: backed `enum`s (`FieldType`, `Weekday`, `Month`), `readonly class` value objects, typed class constants, `#[\Override]`, and `json_validate()`.
- **Extended cron syntax**: standard 5-field expressions, named weekdays/months (`MON-FRI`, `JAN-DEC`), `@macros` (`@hourly`, `@daily`, `@weekly`, `@monthly`, `@yearly`), plus `L`, `L-n`, `nW` (nearest weekday), `nL` (last weekday of month), and `n#k` (nth weekday of month).
- **DST-safe scheduling**: epoch-backed stepping in `NextRunsCalculator` avoids skipped-hour anomalies (e.g., `Europe/Warsaw` spring-forward) and handles leap years like Feb 29, 2024.
- **Multi-job collision detection**: checks overlapping execution intervals `[start, start + duration)` across multiple cron jobs over a configurable horizon.

## Architecture

```
Cron string / @macro
        │
        ▼
  CronParser  ──► CronExpression (readonly)
                    ├──► EnglishExplainer (#[\Override]) ──► Natural English
                    ├──► NextRunsCalculator (DateTimeZone) ──► Next N runs
                    └──► CollisionDetector (JobSchedule[]) ──► Overlapping windows
```

## CLI Usage

```bash
# Explain a cron expression in natural English
./bin/cron-explain explain "0 9 * * MON-FRI"
# At 09:00, Monday through Friday

./bin/cron-explain explain "0 10 * * 5#3"
# At 10:00, on the 3rd Friday of the month

# Compute next N runs in a specific timezone
./bin/cron-explain next "30 2 * * *" --count=3 --tz=Europe/Warsaw --from="2024-03-30 23:00:00"

# Detect overlapping cron jobs within a 24h horizon
./bin/cron-explain collisions \
  --job="db-backup|0 2 * * *|1800" \
  --job="etl-sync|15 2 * * *|1200" \
  --horizon-hours=24 --tz=UTC --from="2024-03-10 00:00:00"
```

You can also pass a JSON manifest with `--file=jobs.json` (validated with PHP 8.3's `json_validate()`):

```json
[
  { "name": "db-backup", "expression": "0 2 * * *", "durationSeconds": 1800, "timezone": "UTC" },
  { "name": "etl-sync", "expression": "15 2 * * *", "durationSeconds": 1200, "timezone": "UTC" }
]
```

## Running Tests & Docker

```bash
# Lint and run all unit + CLI integration tests
find src bin tests -type f \( -name '*.php' -o -path 'bin/cron-explain' \) -print0 | xargs -0 -n1 php -l
php tests/run.php

# Run in Docker (PHP 8.3 Alpine)
docker build -t php-cron-expression-explainer .
docker run --rm php-cron-expression-explainer explain "30 2 15W * *"
```

## License

MIT — Copyright (c) 2024 Piotr Szewczyk.
