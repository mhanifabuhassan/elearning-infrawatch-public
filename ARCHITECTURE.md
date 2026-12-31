# Architecture

## Stack
Laravel 12, Blade, Tailwind CSS, Alpine.js, Chart.js, SQLite locally and MariaDB in production. Use patched PHP compatible with Laravel 12 and supported Node LTS. No Docker required for initial development.

## Data flow
Node Exporter on approved hosts -> Prometheus pull collection -> Laravel server-side Prometheus API client -> dashboard. Blackbox Exporter probes approved web targets. Prometheus rules -> Alertmanager -> approved SMTP relay. Laravel queries active alerts via Prometheus/Alertmanager APIs. MariaDB stores users and inventory, not duplicated time-series data.

## Boundaries
Use a MetricsProvider interface with mock and Prometheus implementations; explicit configuration selects mode. Never silently fall back to mock data. Fixed configured upstream URLs, bounded timeouts, validated query parameters, allowlisted ranges, no arbitrary proxy endpoints. Cache short-lived reads; indicate stale/unavailable results. Keep credentials in environment or approved secret store.

## Deployment topology

### Phase 2B service boundaries

The [release installer](deployment/install.py) uses local, digest-pinned packages. It separates read-only preflight, staging and atomic selection. A release ID identifies a reviewed configuration and artifact together. Only the installer needs privileges to create accounts and root-owned files. Services run without root. Activation and service management require a separate operator action. The application cannot invoke the installer. See the [runbook](deployment/RUNBOOK.md) for rollbacks.

| Identity | Purpose | Persistent writable data |
| --- | --- | --- |
| example-prometheus | Scrapes, recording rules and alert evaluation | /var/lib/example-prometheus |
| example-alertmanager | Notification grouping and approved SMTP | /var/lib/example-alertmanager |
| example-blackbox | Restricted HTTPS probes | None |
| example-node | Read-only host telemetry | None |
| example-app | Dedicated PHP-FPM pool | Selected subdirectories of /var/lib/example-app and application database grants |
| www-data | Internal Nginx TLS frontend | No application code writes |

Prometheus, Alertmanager and exporters bind to loopback by default. Alertmanager clustering is disabled. A remote pilot node requires the [separate network and mTLS review](deployment/FIREWALL.md). Keep application secrets, SMTP password files and TLS keys outside source control. Shared application storage and monitoring state survive release changes. Retain previous private input bundles securely. Rollback of a code pointer does not roll back stored state.

### Proposed host
Example deployments require security approval and a clean, supported host. Require TLS, authentication and restricted network access. Bind monitoring APIs to loopback and restrict remote exporters to the authorized collector. Never expose services publicly.

## Initial collection

### Phase 2A read contract

- The container selects MockMetricsProvider or PrometheusMetricsProvider. Invalid mode or unapproved endpoint fails with HTTP 503. The sole approved origin is HTTP loopback on port 9090. The client accepts only reviewed literal loopback origins. It disables proxies and redirects. The browser receives rendered data only.
- Inventory targets and website aliases match the Prometheus instance label exactly. Use unique identifiers per job (1–64 ASCII letters, digits, underscores or hyphens). An unapproved inventory entry remains Unknown. Current queries batch by job. History interpolates only a validated, approved alias. No user-supplied PromQL or URLs are accepted.
- GET /api/v1/query uses a 90-second range vector for raw sample timestamps. The node job supplies up, node_boot_time_seconds and infrawatch_usage_percent from infra.rules.yml. CPU uses non-idle time over five minutes. RAM uses available memory. Disk uses available bytes on reviewed filesystem types. The root mount is required. Other reported mounts affect severity. Dashboard thresholds describe snapshots. Sustained alert decisions belong to Prometheus.
- A successful fresh scrape indicates exporter reachability. A failed scrape alone cannot establish host downtime. Last success is unknown without a fresh successful sample. Missing data, stale samples, duplicate series and invalid values cannot establish health. The displayed header time is the page render time in Asia/Kuala_Lumpur.
- GET /api/v1/query_range uses 60, 300 and 1800 second steps for 1h, 24h and 7d respectively. Query evaluation checks scrape status and sample age. Missing points stay null. History starts when recording rules begin producing samples.
- The blackbox job supplies up, probe_success, probe_duration_seconds (total HTTPS probe time) and probe_ssl_earliest_cert_expiry (Unix seconds). A failed probe differs from an unreachable exporter. TLS expiry uses remaining whole days.
- GET /api/v1/alerts scopes pending and firing rules to enabled nodes and configured websites. A firing critical alert hides its matching warning. An unavailable alert API cannot produce an all-clear. Laravel sends no notifications.
- Reads cache successful API payloads for 10 seconds per origin and query. No stale fallback. Use a protected cache store for deployment. Connect and total request timeouts are bounded to 1–10 seconds, with connect capped at total.

### Collection plan
Proposed 30-second scrape interval, 30-day retention and 10 GiB Prometheus retention-size cap, tune after measuring actual cardinality and growth. Monitor monitoring host itself; arrange independent heartbeat/outage check on another approved host before relying on alerts. Version control configuration without secrets. Inventory and scrape configuration reconciled through reviewed deployment; no automatic privileged config edits by web app.
