# Network review worksheet

No rule is applied by this repository. The security team must record the approved source addresses, destination addresses, owner, change ticket, expiry, test evidence and rollback for each exception in a private system. Apply policy at host and network boundaries for IPv4 and IPv6. Review existing management access and provide an out-of-band recovery path before any change. Do not flush existing rules.

| Source | Destination | Flow | Policy |
| --- | --- | --- | --- |
| Approved administrator or VPN ranges | Internal dashboard address | TCP 443 | TLS and application login required. Mirror source restrictions in Nginx. No public DNS exposure or NAT. |
| Approved management bastion | Pilot and monitoring hosts | TCP 22 if required | Retain existing security team controls. No application SSH access. |
| Nginx worker | Dedicated PHP-FPM pool | Unix socket only | No TCP listener for this pool. |
| PHP-FPM | Local MariaDB | TCP 3306 loopback or private socket | Dedicated runtime grants. No inbound network exception. |
| PHP-FPM | Prometheus | TCP 9090 loopback | Read queries only in application code. No reverse-proxy route. |
| Prometheus | Alertmanager and Blackbox | TCP 9093 and 9115 loopback | No external listeners. Alertmanager clustering disabled, no TCP or UDP 9094. |
| Prometheus | Local Node Exporter | TCP 9100 loopback | Default. No remote exception. |
| Monitoring host only | One approved pilot exporter address | TCP 9100 | Conditional exception only after mTLS, source ACL and bind review. No subnet-wide rule. |
| Blackbox service | Individually approved HTTPS targets | TCP 443 outbound | Restrict resolved destinations and DNS. Block metadata, unexpected internal services and arbitrary proxy use. No redirects. |
| Alertmanager | Approved SMTP relay | TCP 587 outbound or approved equivalent | Require verified STARTTLS, sender policy and approved recipient group. |
| Host | Approved DNS, time, security and update services | Approved by the security team | Use managed resolvers and time sources. Keep security agents functional. |

Deny all other inbound monitoring traffic. Restrict process egress with approved service identity or cgroup policies. Loopback alone does not isolate mutually untrusted local processes. Protect local users, especially access to the Blackbox probe endpoint, Prometheus query API and Alertmanager write APIs. Restrict Unix socket membership and prohibit unrelated workloads. Keep Prometheus admin and lifecycle endpoints disabled.

## One remote pilot node

Use an isolated private copy of the Node Exporter unit. Replace only its loopback listener with the single approved interface and supply an exporter web configuration via the web.config.file flag. Require a server certificate, key and trusted client CA with RequireAndVerifyClientCert. Restrict key reads to example-node. Configure the Prometheus node job for HTTPS with matching CA, client certificate and key readable only by example-prometheus. Verify the certificate name, expiry and client identity. Never disable TLS verification. Validate both configurations against pinned binaries. Keep private material outside release archives.

Test from the approved monitoring source, a denied source and a client without a certificate. Record access decisions without secrets. Revoke the pilot exception and restore the loopback unit when the pilot ends. No blanket allow for RFC1918 addresses.
