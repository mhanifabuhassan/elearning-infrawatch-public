# eLearning InfraWatch — MVP requirements

## Goal
Provide an internal, read-only operational dashboard for educational infrastructure, with reliable automated alerts. No remote administration, AI, or root credential storage in MVP.

## Features and acceptance criteria
- Authenticated administrator access; no public registration. Unauthenticated requests cannot access metrics or inventory. Use Laravel session authentication, CSRF protection and login rate limiting.
- Server inventory: unique stable identifier, display name, environment, approved monitoring target and enabled status. Only administrators can modify inventory; target changes require reviewed Prometheus configuration, not arbitrary URL fetching.
- Overview: total, healthy, warning, critical and unknown targets; CPU, available-memory-based RAM usage, disk usage, uptime and last successful scrape. Missing/stale data must never appear healthy. Show monitoring source and timestamp; mock mode must be visibly labelled.
- Server details: historical CPU, RAM and filesystem charts for 1h/24h/7d; exclude pseudo filesystems. Show per-filesystem usage and scrape failures separately from confirmed host outages.
- Website checks: HTTP availability, response duration and TLS expiry via Blackbox Exporter. Approved endpoints only.
- Alerts: Prometheus evaluates rules; Alertmanager groups, deduplicates and sends firing/resolved email notifications. Dashboard displays active alerts and severity. Teams integration deferred until approved delivery mechanism is confirmed.
- Initial thresholds: CPU/RAM warning 80%, critical 95% sustained 5 minutes; disk warning 80%, critical 90% sustained 5 minutes; scrape/probe failure 2 minutes; TLS expiry 30/7 days. Suppress duplicate warning when critical fires. Treat missing telemetry separately. Threshold changes via reviewed configuration in MVP.
- Additional collectors (phase 2): selected systemd services, scheduled task last success, backup last success, mail queue. Define freshness and failure semantics before enabling alerts.

## Acceptance tests
Authentication and authorization; mock/live separation; healthy/warning/critical/unknown fixtures; Prometheus timeout and stale metrics; invalid target rejection; alert firing and recovery; no duplicate notifications; responsive layout; no secrets in repository or logs. Test with simulated failures, never intentionally stop production services.
