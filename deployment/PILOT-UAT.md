# Phase 2B pilot acceptance record

Scope is one approved non-production server. Record ticket, owner, tester, date in Asia/Kuala_Lumpur, release IDs, expected alias, maintenance window, test mailbox, rollback owner and evidence location privately. Mark every item pass, fail or blocked. No production interruption or live failure injection.

## Before the pilot

- [ ] The security team cleared the host, certificates, ACLs, security agent, backups and separate test mailbox. Verify recovery and pin signatures independently.
- [ ] Validate units, exporter flags, PromQL and YAML using the selected versions. Verify system time and storage headroom. Record effective limits and actual CPU, memory and disk baseline.
- [ ] Run preflight, stage twice and verify the same release is reused. A bad checksum, missing file or invalid configuration must leave current unchanged.
- [ ] Confirm only the one pilot instance is configured in the node job. Check mTLS and negative access tests in FIREWALL.md. Confirm no public listeners, management proxies or unintended egress.

## Functional checks

- [ ] Approve a separate pilot environment before enabling live mode. Keep development in mock. Verify administrator access, guest redirects, no registration, CSRF and non-admin denial. No reset of existing credentials.
- [ ] Match the inventory alias to the approved scrape label. Confirm the source, time zone and last successful scrape. Compare CPU over five minutes, available-memory RAM, filesystem usage and boot time against the same observation interval. Note reserved blocks and excluded pseudo filesystems.
- [ ] Confirm exporter success never implies a verified host outage on failure. Use fixtures to verify stale, timeout, missing probe, malformed result and failed scrape states. Expect Unknown with gaps and no mock fallback.
- [ ] Check 1h, 24h and 7d charts as samples accumulate. Never interpret pre-pilot gaps as zero. Verify mobile and desktop layouts.
- [ ] For the approved HTTPS test page verify status, full probe duration, chain expiry and correct TLS warning and critical boundaries. No external redirect.
- [ ] Use synthetic rule tests in isolated tooling for CPU/RAM 80/95%, disk 80/90% over five minutes, probe/scrape failure for two minutes and TLS expiry at 30/7 days. Verify warning inhibition when critical fires.
- [ ] Use an isolated synthetic alert and approved mailbox to confirm grouping, deduplication, firing and resolved mail, and dashboard recovery. Record delivery times and validate no duplicate notifications. Do not stop services or fill disks.
- [ ] Simulate monitoring-stack loss using test doubles. Verify the independent heartbeat path before operational reliance.

## Exit

- [ ] Check memory peaks, scrape duration, series count, disk growth, log rotation and projected retention. Review denied access and redaction with the security team.
- [ ] Rehearse selection of the prior release, service reload, readiness, database compatibility and removal of the temporary access exception. Verify pilot access is revoked when no longer required.
- [ ] Record defects, remediation owners and sign-off. Any unexpected live target, incorrect health, credential disclosure or access-control failure blocks rollout. Keep pilot approval separate from deployment approval.
