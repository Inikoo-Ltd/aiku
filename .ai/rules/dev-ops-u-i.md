---
paths:
  - app/Actions/DevOps/UI/GetNightOwlTelemetry.php
---

# Dev Ops U I

## NightOwl rollup counts are not all run counts
5 Dec 2026. Job rollups: call_count = queued_count + attempts_count, so totals and average duration divide by attempts_count, never call_count. Scheduled-task rollups count skipped runs with zero duration: average over processed_count + failed_count (the `timed` column). Raw nightowl_jobs_v2 rows with a null status_id/attempt_id are queue events, not runs. Rollup group_hash is hex text, raw *_v2 group_hash is bytea: match with decode(?, 'hex'). "Slowest" lists over raw tables stay within one hour: 24 hours of the busiest query shape took 4.6 s on production. To see Telemetry locally: createdb owl2, `php artisan nightowl:migrate`, then copy a recent sample of the rollup and *_v2 tables from the read-only tunnel.
