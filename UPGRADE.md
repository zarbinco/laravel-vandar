# Upgrade Guide

This guide highlights compatibility and safety notes for early `zarbinco/laravel-vandar` releases.

## From pre-1.0 versions

Pre-1.0 releases may add resources, tighten safety defaults, or expand documentation before the package reaches a stable API promise. Review `CHANGELOG.md`, rerun your package tests with `Vandar::fake()`, and re-check production payment flows before upgrading.

### Laravel compatibility

| Laravel | Testbench used in package CI | Supported PHP |
| ------- | ---------------------------: | ------------- |
| 12      |                           10 | 8.2–8.5       |
| 13      |                           11 | 8.3–8.5       |

Laravel 12 is now the minimum supported Laravel version. Laravel 11 support was intentionally removed for the next minor release, recommended as `v0.5.0`. Laravel 12 or Laravel 13 is required for new unrestricted installs of this release line.

Testbench is a development dependency only. Applications do not install Testbench as a runtime package. Composer selects compatible dependencies according to the application's PHP and Laravel versions.

Laravel 13 requires PHP 8.3 or newer and cannot be installed on PHP 8.2. Laravel 12 consumers can continue using PHP 8.2.

Before upgrading this package release, upgrade the consuming application to Laravel 12 or Laravel 13.

Laravel 11 applications must remain on the last Laravel-11-compatible package release until the application upgrades Laravel. The latest compatible tag present before this change is `0.4.0`, so Laravel 11 applications should pin the package line explicitly:

```bash
composer require zarbinco/laravel-vandar:^0.4
```

Existing Laravel 11 installations do not fail immediately merely because a new package release exists, but their next unrestricted Composer update must not install this incompatible release.

### IPG callback safety

`callbackSucceeded()` is deprecated for final payment decisions. It only reflects raw callback status and must not be used to mark invoices or orders as paid.

Use `callbackHasOkStatus()` when you only need to inspect the callback status. Use `verifyCallback()` before any paid-state transition, then compare the verified amount, factor number/order id, token, transaction id, and your local payment record. Update application payment records idempotently.

### Raw response body handling

`VandarResponse::body()` exposes the raw upstream response body for diagnostics. Do not log raw bodies in production.

`VandarResponse::toArray()` includes `redacted_body` instead of raw body, but parsed JSON and headers remain preserved for compatibility. Do not treat direct `toArray()` output as fully redacted. Use `redactedBody()` for raw body diagnostics and redact parsed JSON before logging.

Package exception context is redacted by the package. Direct response arrays in application logs are still your application's responsibility.

### Token refresh and rate-limit configuration

Token refresh is lock-protected when the configured cache store supports locks. Use a shared atomic-lock backend even with a custom database token store. Set `VANDAR_TOKEN_STRICT_LOCKING=true` to require locking in refresh paths. Route application-owned manual token writes through `TokenManager::withRefreshLock()` so they participate in the same coordination. See [production token refresh and custom stores](docs/en/token-refresh.md).

Per-request token auto-refresh is opt-in with `VANDAR_AUTO_REFRESH=false` by default. `vandar:refresh-token` keeps its forced-refresh behavior. Schedulers can use `vandar:refresh-token --if-needed` to refresh only when due. Both modes require a writable store when they need to rotate credentials. Applications with custom stores can continue using their existing bindings and encryption.

Env/config fallback tokens remain supported. `VANDAR_ACCESS_TOKEN_EXPIRES_AT` can provide a real expiry timestamp for fallback access tokens, and `VANDAR_PERSIST_CONFIG_FALLBACK_TO_CACHE=false` can be explicitly enabled to seed the cache token store from config fallback tokens on first read. These options are opt-in; existing applications do not need code changes.

Additional runtime-hardening options are opt-in except for the existing unexpected-exception wrapping behavior, which remains enabled:

```env
VANDAR_FAIL_FAST_WITHOUT_TOKEN=false
VANDAR_WRAP_UNEXPECTED_EXCEPTIONS=true
VANDAR_RETRY_SAFE_REQUESTS_AFTER_UNAUTHORIZED=false
```

With the defaults above, authenticated requests with no usable token retain the current behavior, unexpected exceptions remain wrapped as package request exceptions, and `401` responses do not trigger token refresh or replay.

If `VANDAR_FAIL_FAST_WITHOUT_TOKEN=true`, authenticated requests without a usable access token stop before network I/O with a package token exception. Requests using `auth: false` are unchanged.

If `VANDAR_WRAP_UNEXPECTED_EXCEPTIONS=false`, unexpected application exceptions keep their original type. Known HTTP-client failures, including connection exceptions and exhausted Laravel request retries, remain normalized as package request exceptions.

If `VANDAR_RETRY_SAFE_REQUESTS_AFTER_UNAUTHORIZED=true`, authenticated safe methods using package credentials and `allowRetry: true` can recover after a `401` by reusing a newer access token or refreshing under the lock. The package sends at most one recovery replay. Generic retry remains available for eligible transient responses on the initial send.

Refresh errors now report a sanitized reason. Only eligible rate limits and connection failures before connection can be retried remotely. If Vandar may have rotated the token, handle the failure using an application-owned cooldown or administrator recovery workflow. A failed local write after successful rotation can only retry the local write. See [failure handling and uncertain outcomes](docs/en/token-refresh.md#handle-classified-refresh-failures).

### IBAN delete endpoint strategy

`VANDAR_IBAN_DELETE_ENDPOINT_STYLE=path` is the default and preserves the existing `/ibans/{iban}` delete endpoint. Existing applications do not need code changes. `VANDAR_IBAN_DELETE_ENDPOINT_STYLE=documented` opts into the alternative `/ibans` endpoint shape shown in some Vandar documentation and sends the IBAN in the DELETE request body. Manually verify that documented style against the real Vandar API before production use.

Rate-limit handling is conservative. Safe methods may respect `Retry-After`, but money-moving retries are disabled by default:

```env
VANDAR_RETRY_MONEY_MOVING_REQUESTS=false
```

Only enable money-moving retries when your application has explicit idempotency, duplicate-prevention, reconciliation, and operational controls. The global money-moving retry flag is not a force override: endpoints that explicitly pass `allowRetry: false` are never automatically replayed after `429`, even when `VANDAR_RETRY_MONEY_MOVING_REQUESTS=true`.

This is a retry-safety correction. Projects that expected the global flag to replay protected endpoints now receive the original `429` response and should reconcile state before deciding whether any manual retry is safe.

### Additive request-data DTOs and scalar JSON helpers

Typed request-data objects are optional helpers for IPG send, settlement creation, and refund creation. Existing array payload methods remain supported and keep their signatures, defaults, aliases, endpoint paths, payload casing, authentication behavior, and retry behavior.

No application migration is required. New code may use `IpgSendData`, `SettlementCreateData`, or `RefundCreateData` with the additive `sendData()`, `createData()`, `storeData()`, or `transactionData()` resource methods. DTO `toArray()` output omits only `null` optional values; valid `0`, `false`, and empty strings remain present, and typed core fields take precedence over conflicting `additional` keys. Reserved typed keys are ignored from `additional` even when the typed value is `null`.

`VandarResponse::json()` remains array-oriented, and `VandarResponse::toArray()` keeps its existing key shape. If an upstream service returns valid top-level scalar JSON, use `hasDecodedJson()`, `decodedJson()`, or `jsonScalar()` explicitly. Valid JSON `null` can be distinguished from invalid JSON by checking `hasDecodedJson()`.

### Endpoint support matrix

Review [docs/endpoint-support.md](docs/endpoint-support.md) after every upgrade. It records implemented resource methods, aliases, known documentation ambiguities, and future modules.

### Subscription / Direct Debit resource

Subscription / Direct Debit APIs are exposed through:

```text
Vandar::subscriptions()
Vandar::subscription()
Vandar::directDebit()
```

Direct Debit authorization, withdrawal, and refund identifiers are sensitive. Store them safely and avoid logging raw values.

Merchant or account activation may be required on Vandar's side. The package exposes client methods only; your application still owns mandate records, withdrawal records, refunds, status updates, reconciliation, and duplicate prevention.

### Static analysis and CI

The package includes Larastan/PHPStan static analysis and CI quality gates. Run these checks before publishing or upgrading application integrations:

```bash
composer validate --strict
composer format:test
composer analyse
composer audit:api
composer test
composer audit:release
```
