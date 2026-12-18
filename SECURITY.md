# Security Policy

Network Command Center (NCC) is a self-hosted web application at [github.com/NimbusSage/NetworkCommandCenter](https://github.com/NimbusSage/NetworkCommandCenter). If you find a security vulnerability in the repository or in a deployed instance, please report it privately. We take reports seriously and review them on a best-effort basis.

## Reporting

Report using [GitHub Security Advisories](https://github.com/NimbusSage/NetworkCommandCenter/security/advisories/new). Do not open a public GitHub issue for a vulnerability.

Include in your report:

- Steps to reproduce
- The affected commit hash or version
- Your assessment of the impact
- Sanitized logs or screenshots if they help

Do not include real credentials, tokens, customer data or any other sensitive material in your report.

Only test systems you own or have explicit permission to test. Use a disposable lab instance or your own deployment, not a system you do not control.

We review reports on a best-effort basis. There is no guaranteed response time.

## Scope

### Security model

The NCC web UI and all APIs are designed for LAN or private-network use. Exposing them directly to the internet is outside the intended deployment model.

### Public surface

The following endpoints are the only ones intended to be reachable from the internet:

- Script fetch: `/scripts/*.rsc`
- n8n webhook endpoints: `/webhook/*` and `/webhook-waiting/*`
- n8n form endpoints: `/form/*` and `/form-waiting/*`
- n8n OAuth callback: `/rest/oauth2-credential/callback`
- n8n static assets: `/assets/*`

The NCC login, NCC UI, all NCC APIs and the n8n editor are for private-network access only.

### Ports that must stay private

Do not expose the following ports to the internet:

- n8n service port 5678
- Private n8n editor port 9443 (default)
- Collab service port 8787

### Encryption at rest

SSH, SMTP, UISP and TOTP secrets are stored encrypted with AES-256-GCM. Values written by older versions using AES-256-CBC are migrated to AES-256-GCM automatically on upgrade.

### Request protection

State-changing API requests require a POST request, an authenticated session and a valid CSRF token.

### Supported versions

Security fixes are made on the main branch. There are no long-term support branches.

## Out of scope

The following are out of scope:

- Findings that require a compromised host, browser or user account to exploit
- Automated scanner output submitted without manual validation and analysis
- Social engineering
- Denial-of-service testing against systems you do not own

## Disclosure

Please allow time to investigate a report and ship a fix before disclosing the vulnerability publicly. Security fixes land on the main branch, and coordinated disclosure gives operators time to update before the details are public.

We review reports on a best-effort basis. There is no guaranteed response time or SLA.

NCC is licensed under Apache-2.0.
