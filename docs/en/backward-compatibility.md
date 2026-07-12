# Backward Compatibility

[English](backward-compatibility.md) | [فارسی](../fa/backward-compatibility.md)

`zarbinco/laravel-vandar` is used by real Laravel applications, so compatibility changes must be deliberate, tested, and documented.

## Framework support

| Laravel | Testbench used in package CI | Supported PHP |
| ------- | ---------------------------: | ------------- |
| 12      |                           10 | 8.2–8.5       |
| 13      |                           11 | 8.3–8.5       |

Laravel 12 is now the minimum supported Laravel version. Laravel 11 support was intentionally removed for the next minor release, recommended as `v0.5.0`. Laravel 12 or Laravel 13 is required for new unrestricted installs of this release line.

Testbench is a development dependency only. Applications do not install Testbench as a runtime package. Laravel 13 requires PHP 8.3 or newer, and Laravel 12 consumers can continue using PHP 8.2.

Laravel 11 applications must remain on the last Laravel-11-compatible package release, for example `composer require zarbinco/laravel-vandar:^0.4`, until the application upgrades to Laravel 12 or Laravel 13.

## Public API policy

- Existing public array-based APIs remain supported.
- New typed request-data objects are optional conveniences. Existing code does not need to migrate from arrays.
- Additive resource methods, DTOs, response helpers, and documentation may be introduced in minor releases.
- Existing public method names, parameter order, parameter names, parameter types, default values, return types, aliases, resource names, configuration keys, endpoint paths, token behavior, retry behavior, and exception behavior must not change silently.
- Deprecations must be documented in the changelog, upgrade guide, and relevant usage documentation.
- Deprecated APIs remain available for a documented migration period.
- Intentional public API removals are reserved for a major release.
- Security corrections may alter unsafe edge-case behavior when necessary, with explicit changelog and upgrade notes.
- Public API compatibility is checked automatically.

## Stable surface

Consumers should depend on documented facades, resources, request-data DTOs, response DTOs, exceptions, configuration options, and testing helpers.

`Vandar::tokens()` is guarded as a facade accessor. The low-level `TokenManager` methods and token-store implementation details are advanced utilities and are not covered by the public API compatibility guarantee unless a method is explicitly documented as stable later.

Internal transport classes, private support helpers, token-store implementation details, service-provider internals, and test-only classes are not automatically part of the stable consumer API. Public methods on an internal class are not treated as supported merely because PHP can call them.

The public API manifest intentionally covers the package entry points, public resources exposed by the manager, `VandarResponse`, response DTOs, exception types, the request-data contract, optional request-data DTOs, and test fake helpers. Additive public methods are allowed, but removals or signature changes in the supported manifest fail the compatibility audit.

## Request data objects

Typed request-data objects are optional:

```php
use Zarbinco\LaravelVandar\DTO\IpgSendData;
use Zarbinco\LaravelVandar\Facades\Vandar;

$response = Vandar::ipg()->sendData(new IpgSendData(
    amount: 100000,
    callbackUrl: 'https://example.com/payments/callback',
    factorNumber: 'fake-factor-number',
    description: 'Fake payment description',
    additional: ['custom_field' => 'fake-custom-value'],
));
```

The existing array API remains supported:

```php
$response = Vandar::ipg()->send([
    'amount' => 100000,
    'callback_url' => 'https://example.com/payments/callback',
]);
```

DTO `toArray()` methods omit only `null` optional values. Valid `0`, `false`, and empty-string values remain present. Additional fields are passed through for documented or future endpoint fields, but typed core fields take precedence over conflicting additional keys. Reserved typed keys are ignored from `additional` even when the typed value is `null`, so a typed `null` omits the key instead of falling back to a conflicting additional value. DTOs do not perform remote business validation, send network requests, resolve services, or log payload values.

## Scalar JSON responses

`VandarResponse::json()` remains array-oriented for compatibility. Valid top-level scalar JSON still returns `[]` from `json()`.

Use the explicit decoded JSON helpers when an endpoint returns scalar JSON:

```php
if ($response->hasDecodedJson()) {
    $decoded = $response->decodedJson();
}

$scalar = $response->jsonScalar(default: null);
```

Valid JSON `null` is distinguished from invalid JSON by `hasDecodedJson()`. `toArray()` keeps its existing key shape and does not add decoded scalar values.
