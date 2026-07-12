# Contributing

Thanks for helping improve Laravel Vandar SDK.

## Local Setup

```bash
composer install
composer ci
```

Use `vendor/bin/pint` to apply formatting fixes.

## Quality Checks

Before opening a pull request, run:

```bash
composer ci
```

`composer ci` runs strict Composer validation, Pint format checks, PHPStan/Larastan, the public API audit, PHPUnit, and the release audit. The GitHub lowest-dependency job focuses on runtime/test compatibility and skips dev-tool-only checks such as formatting and static analysis.

## Compatibility Checks

The GitHub workflow defines explicit Laravel, Testbench, and PHP combinations for supported development environments:

| Laravel | Testbench used in package CI | Supported PHP |
| ------- | ---------------------------: | ------------- |
| 12      |                           10 | 8.2–8.5       |
| 13      |                           11 | 8.3–8.5       |

Laravel 12 is now the minimum supported Laravel version. Laravel 11 support was intentionally removed. Testbench is a development dependency only. Applications do not install Testbench as a runtime package. Laravel 13 requires PHP 8.3 or newer, so PHP 8.2 is intentionally absent from the Laravel 13 matrix. Laravel 12 consumers can continue using PHP 8.2.

## Pull Requests

- Keep the package SDK-first and app-agnostic.
- Add or update tests for behavior changes.
- Do not add routes, controllers, migrations, views, models, scheduled jobs, or app-specific workflows.
- Do not use real Vandar credentials, API keys, cards, IBANs, national codes, mobile numbers, callback URLs, or private customer/payment data in tests, docs, issues, or pull requests.
- Keep tests offline with Laravel HTTP fakes or `Vandar::fake()`.
- Update docs when public APIs or security guidance changes.
- Keep public API changes additive when possible, and update the public API manifest intentionally when a supported signature changes.

## Release Checks

Before opening a release-oriented pull request, run:

```bash
composer ci
```
