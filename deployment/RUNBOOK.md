# Ubuntu release runbook

**Review material only.** No installation, network, database, firewall or rollout approval is implied. The commands below are for an authorized change window on isolated hosts. Never run them on a developer checkout. Use a single operator and serialize all changes. Keep the previous reviewed installer bundle, configuration, lock, release archive and service unit together for rollback.

Service accounts and paths are examples. Before signing, configure the approved endpoint protection service name in noble/tls.sh. Provisioning fails closed until configured.

## 1. Inventory and dependencies

Prefer clean Ubuntu 24.04 LTS amd64. Ubuntu 22.04 is a secondary validation target. Confirm security team clearance, supported patch levels, systemd, Python 3.10+, runuser, useradd, a working time source, approved certificates and verified recovery. Use patched PHP 8.2+ compatible with composer.lock (prefer 8.3 for this baseline) with matching CLI and FPM, PDO MySQL, mbstring, curl, OpenSSL, XML and fileinfo. Check actual extensions on both interfaces. Do not use a PHP 8.1 runtime. Use an approved PHP source or stay on 24.04. Provision Nginx and MariaDB separately through managed packages. Record package versions, release signatures, installed security agents, ownership, disk space and occupied ports. No automatic package manager actions.

Size the host for the OS, endpoint protection, MariaDB, PHP, temporary unpacking and two retained releases. Review service memory limits against measured load. Prometheus requests 30 days or 10GB TSDB retention, whichever is reached first. Allow additional capacity for WAL and compaction. Keep at least 20% host disk free as a pilot review target. Measure RSS, cardinality, FPM queue, database latency and growth before tuning. Maintain separate off-host backups.

## 2. Trusted inputs and build

- Use a clean, reviewed checkout of the selected commit in an isolated Linux builder with a supported Node 24 LTS and Composer 2. Record tool versions. Run tests using the isolated PHPUnit settings in a test job. In a separate clean production build job with no .env, personal data, keys, development vendor tree or cached configuration, run the following as a non-root builder. Use approved dependency mirrors and review Composer scripts. Do not run Composer or npm as a privileged installer.

```sh
composer install --no-dev --prefer-dist --classmap-authoritative --no-interaction
composer check-platform-reqs --no-dev
npm ci
npm run build
python3 -B deployment/package_app.py . /approved/output "$(git rev-parse HEAD)"
```

- Use a fresh output directory outside the source tree. The packager needs the built Vite manifest, bootstrap package/service manifests, production vendor dependencies and lockfiles. It excludes storage and local databases, rejects links, runtime environment files and unknown roots. Review the resulting file inventory for secrets and dev artifacts. A failed packaging job invalidates its output. Sign the artifact and manifest in the approved build system.
- Obtain upstream Linux amd64 tarballs through approved channels. Independently authenticate the publisher and verify the release digest or signature. A hash supplied alongside an untrusted download is insufficient. Check advisories and flag support before approval. Do not fetch a floating latest build. This repository intentionally supplies **no approved production versions, checksums or binaries**.
- Copy deployment and monitoring/proposed from the reviewed bundle under a single root-owned directory outside the web root. Keep the directory hierarchy root-owned without group/other write permissions. Run the commands below from its root. Never execute a developer-writable Python module with sudo. Use a pristine service host with no conflicting example-* accounts, units, paths or custom Python startup modules.
- Create a private root-only directory /etc/example-monitor/releases/pilot01 on each relevant host. Use a new immutable ID for every configuration, certificate reference, unit or binary change. Keep separate copies per host. Use root-owned 0600 files. Install only that host's required inputs. Copy release.lock.example.json as release.lock.json. Fill each selected component with its exact numeric X.Y.Z version and independently approved lowercase SHA-256. Laravel uses its full lowercase 40-character Git commit and the signed build's archive digest. Retain locks in a private change record.

| Installer selector | Archive pattern | Other private inputs in the same directory |
| --- | --- | --- |
| prometheus | prometheus-X.Y.Z.linux-amd64.tar.gz | prometheus.yml and infra.rules.yml |
| alertmanager | alertmanager-X.Y.Z.linux-amd64.tar.gz | alertmanager.yml |
| blackbox_exporter | blackbox_exporter-X.Y.Z.linux-amd64.tar.gz | blackbox.yml |
| node_exporter | node_exporter-X.Y.Z.linux-amd64.tar.gz | None for loopback |
| laravel | laravel-FULLCOMMIT.tar.gz | .env |

Prometheus archives must include promtool, Alertmanager must include amtool. The monitoring archives must use the matching top-level directory. Inputs remain offline during installation. Verify private configurations through independent review. The SHA-256 lock covers archives, not private configuration approval.

## 3. Private configuration

Use the files in monitoring/proposed as references. Keep Prometheus jobs empty until targets are approved. Apply [network requirements](FIREWALL.md) separately. Use only one instance in the pilot node job. Obtain an independent TLS and ACL review for any remote exporter. Supply private web configuration and service credentials through restricted paths outside the repository.

Replace the reserved relay, sender and recipient values in the private Alertmanager file. For authenticated SMTP, configure smtp_auth_username and smtp_auth_password_file as shown in the comments. Ensure the root-owned parent is traversable by example-alertmanager and the password file is root:example-alertmanager mode 0640. Never put the password in YAML, environment arguments, shell history or logs. If the user does not yet exist, provision the dedicated matching system group and nologin user before this step. Verify trusted TLS, intended sender and relay policy with a pilot mailbox only. Never start a placeholder relay configuration.

Prepare a private Laravel .env using templates/laravel.env.example. Provision the stable application key through the secret manager once, retain it across releases, and restrict MariaDB runtime grants to the application schema. Use separate temporary migration grants and a distinct migration process under approval. Session and user tables must share the same database connection. Keep mock mode for preparation. A pilot change requires separate approval and the Phase 2A settings in DEPLOYMENT.md. Do not use the developer SQLite file or mock seed data.

## 4. Install in stages

Repeat for the applicable components, in dependency order. Use node_exporter on the pilot target only. Alertmanager, Blackbox, Prometheus and Laravel belong on the monitoring host. Example for Prometheus on the approved host:

```sh
sudo python3 -E -s -B deployment/install.py prometheus preflight --release pilot01
sudo python3 -E -s -B deployment/install.py prometheus stage --release pilot01
sudo python3 -E -s -B deployment/install.py prometheus select --release pilot01
```

- **Preflight** is the default. It checks platform, systemd presence, protected inputs, exact pins, archive digest, paths, size limits and expected files. It does not create accounts, execute package code or alter disk state. Separately inspect dependencies, port conflicts, disk, MAC policy and approved sources.
- **Stage** creates a dedicated system user/group if absent, stages root-owned files under /opt/example-monitor/COMPONENT/releases/ID and checks configuration as the non-root service identity. Laravel uses shared /var/lib/example-app for runtime storage. No automatic migrations, app key generation, seeding, session change or service start. The CLI validator loads Laravel configuration and checks the production profile and built entry points without booting providers. Check package platform requirements separately. A failure may leave an incomplete release or new service account. Inspect privately and use a fresh ID. Do not overwrite or blindly remove previous state.
- **Select** rechecks the archive, installed payload, configuration and native validator before switching the component's current symlink. Record the previous release ID. Use a controlled maintenance window. Selection can immediately change a web request or a newly restarted service. A repeated successful run reuses the staged ID and current pointer. Pin changes need a new release. Never use different bundles for a single ID.
- **Service registration** is a separate manual step. Inspect the staged example-COMPONENT.service under current, compare with any installed unit, back up the old one, then copy the approved file as root:root 0644 into /etc/systemd/system under that exact basename. Never overwrite an unrelated unit. For example the installed name is example-prometheus.service. Validate the selected unit with systemd-analyze verify. After approval reload systemd, enable and start the individual new service, or restart only the changed service on upgrade. Verify the identity, restrictions and effective listeners with systemctl, systemd-analyze security and ss. Use the corresponding local health check after startup.

```sh
python3 -B deployment/install.py prometheus health
```

The read-only check requires an active example-COMPONENT unit and HTTP 200 on loopback readiness for Prometheus and Alertmanager or metrics for exporters. It does not probe any website. Verify target and rule health separately. A local 200 does not imply valid monitoring data.

## 5. Laravel cutover

Stage Laravel using the same installer with selector laravel. Check PHP extensions and the dedicated example-app pool. Install the reviewed templates/infrawatch.pool.conf and templates/infrawatch.nginx.conf in the distribution's enabled configuration paths after replacing private listener, names, approved source allowlist and certificate paths. Keep deny all last. Serve only current/public, isolate the pool, disable unused default sites and reject unknown hostnames. Nginx workers need public read access only. Keep .env and application code outside the document root. Never proxy monitoring endpoints.

Back up and rehearse restore, review migration SQL and approve compatibility before cutover. Apply only approved forward migrations via the separate migration identity when required. Do not run migration or destructive Composer setup scripts as part of this installer. Select the staged Laravel release, validate the matching PHP-FPM configuration and nginx -t, then reload the approved pool/service and Nginx. Verify OPcache is serving the selected release. Configure log rotation and failure monitoring. A writable bootstrap/cache is deliberately avoided. Rebuild package manifests in CI for every dependency change.

From the authorized network check HTTPS /up returns 200 with valid chain, /login renders compiled assets, guest / redirects to login, and an administrator can sign in and out. Verify secure cookie attributes, debug off, protected paths denied, correct source label and intended database. Test refusal outside the approved network. Do not log tokens or supply passwords on command lines. Run [pilot UAT](PILOT-UAT.md) before widening access.

## 6. Rollback

Freeze changes on integrity failure, access regression, unexpected egress, health failure or incorrect telemetry. Record the active pointer, previous ID and configuration bundle. Confirm binary, storage and schema backward compatibility. Do not open a newer TSDB with an incompatible older binary. Use an approved backup recovery plan if needed. From the prior trusted installer bundle, for the affected component only:

```sh
sudo python3 -E -s -B deployment/install.py prometheus rollback --release prior01
```

This validates and selects the retained prior release. Restore the corresponding reviewed unit and external configuration, reload systemd and restart only that service. For Laravel restore the matching site/pool configuration, reload FPM and recheck HTTPS. Re-run health checks, authorization, target identity, data freshness and alert delivery. No automatic database reversal or data removal occurs. First install with no prior release requires isolating the affected service and reversing only approved changes under security team supervision. Preserve evidence, user data and monitoring history. Never mask an outage with mock data.
