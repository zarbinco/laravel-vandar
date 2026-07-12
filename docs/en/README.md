# Laravel Vandar SDK Documentation

[Repository README](../../README.md) | [فارسی](../fa/README.md)

`zarbinco/laravel-vandar` is a structured Laravel SDK for Vandar APIs, developed and maintained by **Zarbin Information Technology Development Company**.

- Company website: https://zarbinco.com
- Repository: https://github.com/zarbinco/laravel-vandar

The SDK helps Laravel applications send Vandar API requests, receive structured responses, manage access and refresh tokens, redact package logs, and test integrations offline. It remains SDK-first: application payment records, callback decisions, wallet ledgers, reconciliation, authorization, business-level idempotency, and logging policy belong to the consuming application.

## Compatibility

| Laravel | Testbench configured in CI | Supported PHP |
| ------- | ----------------------------: | ------------- |
| 11 | 9 | 8.2–8.4 |
| 12 | 10 | 8.2–8.5 |
| 13 | 11 | 8.3–8.5 |

The package declares support for Laravel 11, Laravel 12, and Laravel 13. The GitHub Actions matrix is configured to test those framework lines with Testbench 9, Testbench 10, and Testbench 11 respectively.

The Testbench column describes package development and CI. Consuming Laravel applications do not install Testbench as a runtime dependency, and Composer selects compatible framework packages according to the application's PHP and Laravel versions.

Laravel 13 requires PHP 8.3 or newer. Laravel 13 cannot be installed on PHP 8.2. Adding Testbench 11 to package development dependencies does not require application code changes.

## Start Here

- [Installation and configuration](usage.md#installation)
- [Usage guide](usage.md)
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

**Zarbin Information Technology Development Company**

- Website: https://zarbinco.com
- GitHub: https://github.com/zarbinco
- Package repository: https://github.com/zarbinco/laravel-vandar

## Trademark clarification

Vandar and its related trademarks belong to their respective legal owners. Their use in this repository is solely to identify the APIs and services supported by this SDK.
