# Codex instructions

- Read REQUIREMENTS.md, ARCHITECTURE.md and DEPLOYMENT.md before changes. Work in local workspace only unless explicitly authorized otherwise.
- Start with Laravel 12; use compatible dependencies, lockfiles and supported runtimes. Do not upgrade global tools or install Docker without approval.
- Never access production SSH, databases, credentials or network targets during local development. Never execute destructive commands, migrations against non-local databases, firewall changes or remote commands without explicit approval.
- Use mock fixtures by default locally; label mock data. Implement a provider interface and tests before live integration. Never represent missing data as zero or healthy.
- Use Laravel validation, policies/middleware, CSRF, escaped Blade output and parameterized database access. No public registration, arbitrary URL fetching, shell execution from HTTP requests or root credentials. Do not commit .env, secrets, real infrastructure inventory or private logs.
- Keep changes small and reviewable. Do not overwrite existing work. Explain proposed commands and side effects. Stop on unexpected errors rather than bypassing security checks.
- Add feature/unit tests for each change. Run relevant tests and frontend build; report actual results and unresolved issues. Do not claim unrun tests passed.
- Phase 1: scaffold app, authentication, mock dashboard, inventory and tests. Phase 2: live metrics and alert integration. Phase 3: approved deployment. No AI or auto-remediation in MVP.
