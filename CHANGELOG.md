# Changelog

All notable changes to `zarbinco/laravel-vandar` will be documented in this file.

## Unreleased

### Added

- Added Laravel service provider, facade, publishable configuration, and package auto-discovery.
- Added configurable HTTP client with safe response handling.
- Added token refresh support with config, cache, and custom token stores.
- Added business, customer, card, IBAN, inquiry, IPG, refund, settlement, queued settlement, batch settlement, and Avand/Cash-in resources.
- Added safe response DTOs and exception mapping.
- Added testing utilities for faking Vandar API responses.
- Added release audit script and GitHub Actions workflow.
- Added Vandar endpoint support matrix and contract tests for implemented resources.
- Added customer authentication and customer cash-in-code endpoint coverage.
- Added Subscription / Direct Debit API coverage.
- Added Larastan/PHPStan static analysis and CI quality gates.
- Added upgrade, production, and release checklist documentation.
- Added focused IPG callback safety tests for verify failures, unverified responses, mismatch risks, duplicate callbacks, deprecated status checks, and malformed verify responses.
- Added focused token refresh, cache token store, HTTP retry, timeout, and unsafe money-moving retry tests.
- Added a production-oriented Laravel payment integration example for safe application-side IPG usage.
- Added opt-in per-request token auto-refresh through `VANDAR_AUTO_REFRESH=false` by default.
- Added `VANDAR_ACCESS_TOKEN_EXPIRES_AT` for real config fallback token expiry timestamps.
- Added `VANDAR_PERSIST_CONFIG_FALLBACK_TO_CACHE=false` to optionally seed the cache token store from config fallback tokens.
- Added `VANDAR_IBAN_DELETE_ENDPOINT_STYLE=path` with opt-in `documented` style for the ambiguous customer IBAN delete endpoint.
- Added Testbench 11 development support, a semantic package compatibility contract test, explicit Laravel/Testbench/PHP CI jobs, and a coverage smoke job.
- Added opt-in runtime hardening for missing-token fail-fast behavior, strict unexpected-exception propagation, and safe authenticated `401` recovery while preserving existing defaults.
- Added optional typed request-data objects for IPG send, settlement creation, and refund creation while keeping existing array payload APIs fully supported.
- Added explicit scalar JSON response helpers through `VandarResponse::hasDecodedJson()`, `decodedJson()`, and `jsonScalar()` while keeping `json()` and `toArray()` behavior unchanged.
- Added an automated public API compatibility audit and backward-compatibility policy documentation.
- Added constructor, public request-DTO property, and public exception hierarchy coverage to the API compatibility audit.
- Added opt-in strict token refresh locking with `VANDAR_TOKEN_STRICT_LOCKING`, `TokenManager::withRefreshLock()` for coordinating manual replacement, and `vandar:refresh-token --if-needed` for conditional scheduling.
- Added sanitized token refresh failure reasons and retry metadata for application monitoring, cooldown, and recovery.
- Added a settlement reason code catalog with PHP enums for current and legacy codes, Persian and English labels, normalization and validation helpers, and lookup for historical payments.
- Added the optional `SettlementCreateData::reasonCode` parameter for a current enum or code string. It validates during serialization and rejects conflicting `additional['reason_code']` values. Existing constructor calls, additional fields, and array requests retain their behavior.

### Changed

- Removed Laravel 11 support. Laravel 12 is now the minimum supported Laravel version.
- Removed Testbench 9 development support.
- Updated CI to cover Laravel 12 and Laravel 13 only, while keeping PHP 8.5 coverage for both supported Laravel lines.
- Repaired PHP 8.5 public API audit portability with deterministic Reflection type formatting.
- Kept Composer security advisory and malware policies enabled in GitHub Actions, including the lowest-dependency job.
- Updated documentation for Packagist installation and auto-update setup.
- Improved package documentation, security guidance, and contribution workflow.
- Clarified the SDK/client boundary, application-owned payment records, callback verification, idempotency, reconciliation, logging policy, and multi-server token cache guidance.
- Clarified IPG callback controller guidance for application-owned verification, matching, idempotency, and duplicate callback handling.
- Clarified production token cache guidance, file-cache multi-server risk, and unknown-state handling for timed-out money-moving requests.
- Corrected roadmap documentation to list Subscription / Direct Debit as available and keep Ravand as future work.
- Updated testing documentation for Subscription / Direct Debit fake labels.
- Allowed package HTTP fakes to return raw string bodies for malformed response tests.
- Improved URL and payload handling for package logs and exception context.
- Polished the endpoint support matrix for customer card and subscription/direct-debit coverage.
- Polished package documentation and release readiness checks.
- Clarified safe logging documentation for `VandarResponse::toArray()`, `redactedBody()`, and redacted exception context.
- Raised the minimum Laravel Pint dev-tool version and adjusted lowest-dependency CI quality gates.
- Hardened the local and GitHub Actions quality gate around strict Composer validation, Pint, PHPStan/Larastan, PHPUnit, release audit, stable PHP matrix coverage, and lowest-dependency compatibility checks.
- Corrected rate-limit retry handling so endpoint-level `allowRetry: false` always vetoes automatic retries, even when `VANDAR_RETRY_MONEY_MOVING_REQUESTS=true`; applications that relied on the global flag to replay protected endpoints now receive the original `429` response.
- Coordinated opt-in API `401` recovery with the actual access token used by the rejected request. The package can reuse a newer stored token and sends at most one recovery replay for an eligible safe request.
- Re-read credentials under the refresh lock and size the lock lease for HTTP and persistence. Retry only eligible rate limits and connection failures that occurred before connecting. Separate local write retries from remote refresh attempts and block refresh through the read-only config store before sending a request.
- Require a positive `expires_in` or a valid future `expires_at` before saving a refresh result. A successful response without usable expiry is classified as `invalid_response` with an unknown remote outcome and preserves the stored pair.
- Verify a refresh write that committed before throwing by comparing both credentials, the token type, and the absolute expiration at second precision. A database store may omit `expiresIn` on read-back.
- Seed optional config fallback credentials in the cache only when its key is absent. Treat a failed cache write as a persistence failure.
- Documented Laravel 12 and 13 compatibility with the corresponding Testbench majors and supported PHP versions.
- Kept Composer security blocking enabled in normal, lowest-dependency, quality, and coverage CI jobs.
- Raised PHPStan/Larastan analysis to level 8 and added the public API audit to local and GitHub Actions quality gates.
- Clarified that typed request-data keys are reserved and cannot be reintroduced through `additional` when the typed value is `null`.

### Security

- Added recursive sensitive data redaction for tokens, API keys, identity data, card/IBAN data, settlement data, and payment identifiers.
- Added URL query and sensitive path segment sanitization for package logs.
- Improved redaction to mask standalone Iranian IBANs, card/PAN numbers, Iranian mobile numbers, and national-code-shaped values in text and nested redaction contexts without changing runtime API behavior.
- Disabled automatic retries for money-moving endpoints.
- Ensured endpoint-level retry vetoes cannot be overridden by global money-moving retry configuration.
- Kept optional `401` recovery disabled by default, limited to authenticated safe methods with `allowRetry: true`, and unavailable for unsafe financial requests.
- Kept known Laravel HTTP-client request failures normalized as package exceptions even when unexpected application exception wrapping is disabled.
- Suppress repeats of rejected or potentially consumed refresh tokens on a best-effort basis in the shared cache. Keep refresh response bodies and credentials out of refresh exceptions, package logs, and command output.
