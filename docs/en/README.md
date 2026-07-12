# Laravel Vandar SDK Documentation

[Repository README](../../README.md) | [فارسی](../fa/README.md)

`zarbinco/laravel-vandar` is a structured Laravel SDK for Vandar APIs, developed and maintained by **Zarbin ITD Company**.

- Company website: https://zarbinco.com
- Repository: https://github.com/zarbinco/laravel-vandar

The SDK helps Laravel applications send Vandar API requests, receive structured responses, manage access and refresh tokens, redact package logs, and test integrations offline. It remains SDK-first: application payment records, callback decisions, wallet ledgers, reconciliation, authorization, business-level idempotency, and logging policy belong to the consuming application.

## Compatibility

| Laravel | Testbench used in package CI | Supported PHP |
| ------- | ---------------------------: | ------------- |
| 12      |                           10 | 8.2–8.5       |
| 13      |                           11 | 8.3–8.5       |

Laravel 12 is now the minimum supported Laravel version. Laravel 11 support was intentionally removed for the next minor release, recommended as `v0.5.0`. Laravel 12 or Laravel 13 is required for new unrestricted installs of this release line.

Testbench is a development dependency only. Applications do not install Testbench as a runtime package, and Composer selects compatible framework packages according to the application's PHP and Laravel versions.

Laravel 13 requires PHP 8.3 or newer. Laravel 13 cannot be installed on PHP 8.2. Laravel 12 consumers can continue using PHP 8.2.

Laravel 11 applications must remain on the last Laravel-11-compatible package release, for example `composer require zarbinco/laravel-vandar:^0.4`, until the application upgrades to Laravel 12 or Laravel 13. Existing Laravel 11 installations do not fail immediately merely because a new package release exists, but their next unrestricted Composer update must not install this incompatible release.

## Start Here

- [Installation and configuration](usage.md#installation)
- [Usage guide](usage.md)
- [Backward compatibility policy](backward-compatibility.md)
- [Security notes](security.md)
- [Testing with fakes](testing.md)
- [Endpoint support matrix](endpoint-support.md)
- [Laravel payment integration guide](laravel-payment-integration.md)
- [Production checklist](production-checklist.md)
- [Release checklist](release-checklist.md)
- [Roadmap](roadmap.md)

## Important Defaults

- Package logging is disabled by default.
- Redaction has been improved, but it remains defensive best effort.
- Do not log raw sensitive API responses directly in production.
- `VANDAR_AUTO_REFRESH=false` keeps per-request token auto-refresh opt-in.
- Auto-refresh does not retry every failed API request.
- `VANDAR_FAIL_FAST_WITHOUT_TOKEN=false` preserves existing missing-token request behavior unless explicitly enabled.
- `VANDAR_WRAP_UNEXPECTED_EXCEPTIONS=true` preserves existing package wrapping for unexpected runtime failures.
- `VANDAR_RETRY_SAFE_REQUESTS_AFTER_UNAUTHORIZED=false` keeps safe-method `401` replay recovery opt-in.
- Production token handling should use the cache token store plus the scheduled `vandar:refresh-token` command, or the cache token store plus explicitly enabled auto-refresh after testing.
- `VANDAR_ACCESS_TOKEN_EXPIRES_AT` can provide a real expiry timestamp for config fallback tokens.
- `VANDAR_PERSIST_CONFIG_FALLBACK_TO_CACHE=false` keeps config fallback persistence opt-in.
- `VANDAR_IBAN_DELETE_ENDPOINT_STYLE=path` keeps the existing IBAN delete endpoint behavior.
- `VANDAR_IBAN_DELETE_ENDPOINT_STYLE=documented` is opt-in and must be manually verified against the real Vandar API before production use.

## Package Boundary

This package sends Vandar API requests and returns Vandar responses. It does not create Laravel routes, controllers, migrations, models, payment tables, wallet ledgers, reconciliation jobs, or final paid-state decisions.

## Developed and maintained by

**Zarbin ITD Company**

- Website: https://zarbinco.com
- GitHub: https://github.com/zarbinco
- Package repository: https://github.com/zarbinco/laravel-vandar

## Trademark clarification

Vandar and its related trademarks belong to their respective legal owners. Their use in this repository is solely to identify the APIs and services supported by this SDK.
