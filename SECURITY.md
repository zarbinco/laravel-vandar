# Security Policy

Laravel Vandar SDK is developed and maintained by Zarbin ITD Company.

- Company website: https://zarbinco.com
- Repository: https://github.com/zarbinco/laravel-vandar

## Reporting Vulnerabilities

Please do not open public issues that include vulnerabilities, credentials, or private customer/payment data.

If GitHub security advisories are available for this repository, use a private advisory. If no private channel is configured, open a minimal public issue that does not disclose exploit details or sensitive data and ask the maintainers for a private reporting path.

Repository: https://github.com/zarbinco/laravel-vandar

## Secrets And Private Data

Never commit or paste real Vandar credentials or private data into issues, pull requests, fixtures, tests, logs, screenshots, zip files, or documentation examples.

Treat these values as sensitive:

- Access tokens and refresh tokens
- IPG API keys
- Authorization headers
- Payment tokens and transaction IDs
- Card numbers, IBANs, account numbers, CIDs, and reference numbers
- National codes, mobile numbers, postal codes, birth dates, identity images, and company signatures
- Statements, balances, settlement records, cash-in records, batch settlement records, labels, and suspicious-payment identifiers

Refresh tokens are especially sensitive because they can be used to obtain new access tokens. IPG API keys are secrets and must never be printed or logged.

## Logging

Package logging is disabled by default. When enabled, the package redacts known sensitive payload, response, header, query, exact dynamic URL path values, and detected standalone Iranian IBANs, card/PAN numbers, Iranian mobile numbers, and national-code-shaped values before writing request summaries.

This redaction is a defensive best-effort helper, not a complete application security policy. Do not log sensitive raw API responses directly in production. This hardening does not change runtime API behavior. Consuming applications must still protect their own logs, audit trails, exception reports, queue payloads, APM traces, and support exports.

## Money-Moving Operations

Payment, refund, settlement, queued settlement, batch settlement, Avand deposit, transaction-label writes, and suspicious-payment resolution can move money or change business state.

The package does not automatically retry known unsafe money-moving requests. Money-moving retries remain disabled by default, and enabling `VANDAR_RETRY_MONEY_MOVING_REQUESTS=true` does not override endpoint-level retry protection. An endpoint marked with `allowRetry: false` is never automatically replayed after a rate-limit response.

Optional `401` recovery is disabled by default through `VANDAR_RETRY_SAFE_REQUESTS_AFTER_UNAUTHORIZED=false`. If enabled, it is limited to authenticated safe methods with `allowRetry: true`, forces a token refresh, and replays at most once. When generic HTTP retry is also enabled, the first `401` is reserved for forced refresh so the rejected token is not resent before refresh. Unsafe and financial requests are never replayed after `401`, and applications must still use idempotency, reconciliation, and transaction-status checks before repeating money-moving actions.

Applications must enforce authorization, idempotency, duplicate-prevention, audit logging, reconciliation, operational review, and least-privilege access.

Optional typed request-data objects do not validate remote business rules, resolve services, send network requests, or log payload values. Existing array APIs remain supported. Public API compatibility is checked automatically so accidental signature changes are caught before release.

## Runtime Hardening Toggles

`VANDAR_FAIL_FAST_WITHOUT_TOKEN=false` preserves backward-compatible request behavior when no usable access token exists. If enabled, authenticated requests without a usable token fail before network I/O. Requests sent with `auth: false` remain unaffected.

`VANDAR_WRAP_UNEXPECTED_EXCEPTIONS=true` preserves existing wrapping for unexpected runtime failures. If disabled, unexpected application exceptions keep their original type, while known HTTP-client failures remain package request exceptions.

## Transport Security

SSL verification defaults to true through `VANDAR_HTTP_VERIFY_SSL=true`. Do not disable SSL verification in production.

## Application Responsibility

This package does not create application routes, controllers, migrations, models, callback handlers, webhook handlers, scheduled jobs, or persistence tables. Applications are responsible for their own storage, retention, access control, workflows, and incident response.
