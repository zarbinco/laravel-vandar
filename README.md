English | [فارسی](README.fa.md)

# Laravel Vandar SDK

### A structured, secure, and Laravel-native integration with Vandar APIs.

[![Tests](https://github.com/zarbinco/laravel-vandar/actions/workflows/tests.yml/badge.svg)](https://github.com/zarbinco/laravel-vandar/actions/workflows/tests.yml)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/zarbinco/laravel-vandar.svg)](https://packagist.org/packages/zarbinco/laravel-vandar)
[![PHP Version](https://img.shields.io/packagist/dependency-v/zarbinco/laravel-vandar/php.svg)](https://packagist.org/packages/zarbinco/laravel-vandar)
[![License](https://img.shields.io/github/license/zarbinco/laravel-vandar.svg)](LICENSE.md)

Laravel Vandar SDK gives Laravel applications one place to build Vandar requests, handle structured responses and API errors, manage tokens, and test integrations offline. **Zarbin ITD Company** maintains the package.

## Quick Start

Install the package with Composer:

```bash
composer require zarbinco/laravel-vandar
```

Publish the Laravel configuration file:

```bash
php artisan vendor:publish --tag=vandar-config
```

Configure the values your application needs:

```env
VANDAR_BUSINESS=
VANDAR_ACCESS_TOKEN=
VANDAR_REFRESH_TOKEN=
VANDAR_TOKEN_STORE=cache
VANDAR_IPG_API_KEY=
VANDAR_IPG_CALLBACK_URL=
```

Use the facade from application code:

```php
use Zarbinco\LaravelVandar\Facades\Vandar;

$balance = Vandar::business()->balance();

if ($balance->successful()) {
    $data = $balance->data();
}
```

Before enabling money-moving requests, read the [security notes](docs/en/security.md) and [Laravel payment integration guide](docs/en/laravel-payment-integration.md).

## Core capabilities

<a href="docs/en/endpoint-support.md">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/api-coverage.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/api-coverage.light.svg">
    <img alt="API coverage map for payments and payouts, customer services, banking inquiries, Avand, and Direct Debit" src="assets/svg/api-coverage.light.svg">
  </picture>
</a>

The current implementation includes:

- IPG payment request, gateway URL generation, transaction lookup, verification, and safe callback verification helpers.
- Business information, users, balance, wallet alias, and transaction listing.
- Customers, customer fields, customer wallet operations, customer authentication, and customer cash-in code operations.
- Customer cards and customer IBAN operations.
- Banking and identity inquiries, including KYC, Shahkar, national ID, postal code, company, IBAN, card, and card-to-IBAN inquiries.
- Refund, settlement, queued settlement, and batch settlement operations.
- Avand / cash-in account, balance, statement, label, code, PIC transaction, and suspicious-payment operations.
- Subscription / Direct Debit banks, authorizations, withdrawals, and refunds.
- Secure access-token and refresh-token management with config, cache, and custom token stores.
- Structured `VandarResponse` DTOs and structured API exception handling.
- Sensitive-data redaction for package logs and exception context.
- Offline fakes, Laravel HTTP testing fakes, and request assertions.
- Raw API access for advanced cases that are not yet represented by named resource methods.

See the [endpoint support matrix](docs/en/endpoint-support.md) for individual operations. Ravand remains on the [roadmap](docs/en/roadmap.md).

## Value proposition

Reuse the same facade, service provider, configuration, request data, and error handling across Laravel projects. Exercise integrations with offline fakes and request assertions, or reach additional Vandar operations through the raw API resource.

## Project status

<a href="https://github.com/zarbinco/laravel-vandar/actions/workflows/tests.yml">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/quality-dashboard.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/quality-dashboard.light.svg">
    <img alt="Engineering quality dashboard with PHPUnit test and assertion counts, check results, and verification history" src="assets/svg/quality-dashboard.light.svg">
  </picture>
</a>

The dashboard records verification for the source revision shown. The [Tests workflow](https://github.com/zarbinco/laravel-vandar/actions/workflows/tests.yml) shows the latest CI runs.

## Compatibility

<a href="docs/en/backward-compatibility.md">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/support-matrix.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/support-matrix.light.svg">
    <img alt="PHP and Laravel compatibility matrix showing configured CI combinations and recorded results" src="assets/svg/support-matrix.light.svg">
  </picture>
</a>

| Laravel | Testbench used in package CI | Supported PHP |
| ------- | ---------------------------: | ------------- |
| 12      |                           10 | 8.2–8.5       |
| 13      |                           11 | 8.3–8.5       |

Laravel 12 is now the minimum supported Laravel version. Laravel 11 support was intentionally removed in v1.0.0. Laravel 12 or Laravel 13 is required for the current release line.

Testbench is a development dependency only. Applications do not install Testbench as a runtime package. Composer selects compatible dependencies according to the application's PHP and Laravel versions.

Laravel 13 requires PHP 8.3 or newer; Laravel 13 cannot be installed on PHP 8.2. Laravel 12 consumers can continue using PHP 8.2.

Laravel 11 applications must remain on the last Laravel-11-compatible package release, for example `composer require zarbinco/laravel-vandar:^0.4`, until the application upgrades to Laravel 12 or Laravel 13. Existing Laravel 11 installations do not fail immediately merely because a new package release exists, but their next unrestricted Composer update must not install this incompatible release.

## Token lifecycle

<a href="docs/en/token-refresh.md">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/token-lifecycle.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/token-lifecycle.light.svg">
    <img alt="Access-token resolution and request flow, including optional refresh, locking, and eligible recovery after a 401" src="assets/svg/token-lifecycle.light.svg">
  </picture>
</a>

The SDK can use a configured token store and supports scheduled refresh. Per-request refresh and safe-request recovery after a `401` require explicit opt-in. See the [production token refresh guide](docs/en/token-refresh.md) for shared locks, custom stores, and recovery.

## Money-moving safety

<a href="docs/en/production-checklist.md">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/money-moving-safety.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/money-moving-safety.light.svg">
    <img alt="Financial request safeguards covering retry controls, redaction, token coordination, validation, structured failures, and reconciliation" src="assets/svg/money-moving-safety.light.svg">
  </picture>
</a>

Protected financial requests use endpoint-specific retry controls. If a timeout leaves the outcome unclear, reconcile the operation with Vandar before sending it again. See the [production checklist](docs/en/production-checklist.md).

## Settlement Reason Codes

<a href="docs/en/usage.md#settlement-reason-codes">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/reason-codes.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/reason-codes.light.svg">
    <img alt="Settlement reason code catalog comparing current codes for validation with legacy codes for historical lookup" src="assets/svg/reason-codes.light.svg">
  </picture>
</a>

Use `ReasonCodes::options()` to fill a new settlement form and `ReasonCodes::title()` to display the reason on a saved payment. The package includes 41 current codes and 19 legacy codes for historical records, with Persian and English labels.

Pass a `ReasonCode` enum or a current code string as `SettlementCreateData`'s optional `reasonCode` parameter to validate it before sending. With an array request, call `ReasonCodes::require()` when you want the same check. Your application chooses the reason, and the catalog is ready to use after installation.

Find form examples, request payloads for all three settlement types, and historical lookups in the [settlement reason code guide](docs/en/usage.md#settlement-reason-codes).

## Architecture

<a href="docs/en/README.md#package-boundary">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/sdk-boundary.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/sdk-boundary.light.svg">
    <img alt="Responsibilities of the SDK and the consuming application across the API boundary" src="assets/svg/sdk-boundary.light.svg">
  </picture>
</a>

The SDK handles Vandar API requests and responses. Your application owns its financial ledger, reconciliation records, payment state, authorization rules, and business-level idempotency.

The package is exposed through the `Vandar` facade and resource-oriented entry points:

```php
Vandar::business();
Vandar::customers();
Vandar::cards();
Vandar::ibans();
Vandar::inquiries();
Vandar::ipg();
Vandar::refunds();
Vandar::settlements();
Vandar::queuedSettlements();
Vandar::batchSettlements();
Vandar::avand();
Vandar::cashIn();
Vandar::subscriptions();
Vandar::subscription();
Vandar::directDebit();
Vandar::tokens();
Vandar::raw();
```

`Vandar::tokens()` exposes advanced token utilities for applications that intentionally manage token lifecycle through the SDK. The accessor itself is part of the supported facade surface, but low-level `TokenManager` methods and token-store implementation details are not covered by the public API compatibility guarantee.

All named resources return `Zarbinco\LaravelVandar\DTO\VandarResponse` for HTTP responses, with helpers for status checks, JSON/data access, messages, errors, rate-limit metadata, raw body diagnostics, and redacted body output.

## Detailed documentation

- [English documentation](docs/en/README.md)
- [Persian documentation](docs/fa/README.md)
- [Installation and usage](docs/en/usage.md)
- [Backward compatibility policy](docs/en/backward-compatibility.md)
- [Endpoint support matrix](docs/en/endpoint-support.md)
- [Security notes](docs/en/security.md)
- [Testing with fakes](docs/en/testing.md)
- [Laravel payment integration guide](docs/en/laravel-payment-integration.md)
- [Production checklist](docs/en/production-checklist.md)
- [Upgrade guide](UPGRADE.md)
- [Changelog](CHANGELOG.md)
- [Maintaining the README visuals](https://github.com/zarbinco/laravel-vandar/blob/main/docs/en/readme-visuals.md)

## Developed and maintained by

**Zarbin ITD Company**

- Website: https://zarbinco.com
- GitHub: https://github.com/zarbinco
- Package repository: https://github.com/zarbinco/laravel-vandar

## Cooperation with Vandar

Zarbin is interested in technical collaboration with Vandar to keep the SDK aligned with the platform, improve documentation and integration standards, support new Vandar services faster, receive technical feedback, and explore a path toward formal recognition or support.

This section describes a cooperation objective. It does not state any current Vandar approval, endorsement, certification, or maintenance responsibility for the SDK.

## Trademark clarification

Vandar and its related trademarks belong to their respective legal owners. Their use in this repository is solely to identify the APIs and services supported by this SDK.

## License

The package is open-sourced software licensed under the [MIT license](LICENSE.md).
