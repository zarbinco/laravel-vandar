# Usage Guide

[English](usage.md) | [فارسی](../fa/usage.md)

Laravel Vandar SDK is developed and maintained by Zarbin ITD Company. Examples use fake placeholder values only.

Before upgrading, check the [changelog](../../CHANGELOG.md), [upgrade guide](../../UPGRADE.md), and [endpoint support matrix](endpoint-support.md).

## Package Boundary

`zarbinco/laravel-vandar` is a Laravel SDK/client for Vandar APIs. It builds requests, sends them, returns `VandarResponse`, refreshes tokens, redacts package logs, and provides test fakes.

It does not create a payment workflow, mark invoices/orders as paid, update wallets or ledgers, replace application payment records, or define routes, controllers, models, migrations, jobs, or reconciliation logic.

Your application must verify callbacks, handle idempotency, match amount, factor number/order id, token, and transaction id, update invoice/wallet/payment records, reconcile with Vandar, and decide what can be logged.

## Installation

The package is available on Packagist:

```bash
composer require zarbinco/laravel-vandar
```

Useful token refresh and rate-limit settings:

```env
VANDAR_TOKEN_LOCK_WAIT_SECONDS=5
VANDAR_TOKEN_REFRESH_ATTEMPTS=3
VANDAR_TOKEN_REFRESH_RETRY_SLEEP_MS=250
VANDAR_ACCESS_TOKEN_EXPIRES_AT=
VANDAR_AUTO_REFRESH=false
VANDAR_FAIL_FAST_WITHOUT_TOKEN=false
VANDAR_PERSIST_CONFIG_FALLBACK_TO_CACHE=false
VANDAR_WRAP_UNEXPECTED_EXCEPTIONS=true
VANDAR_RETRY_SAFE_REQUESTS_AFTER_UNAUTHORIZED=false
VANDAR_IBAN_DELETE_ENDPOINT_STYLE=path
VANDAR_RATE_LIMIT_AWARE=true
VANDAR_RESPECT_RETRY_AFTER=true
VANDAR_MAX_RETRY_AFTER_SECONDS=3
VANDAR_RETRY_SAFE_METHODS=true
VANDAR_RETRY_MONEY_MOVING_REQUESTS=false
```

Vandar applies API request limits. Safe methods may be retried once on `429`, and money-moving requests are not retried by default. For shared locking, custom stores, refresh failures, and recovery, see [token refresh in production](token-refresh.md).

`VANDAR_RETRY_MONEY_MOVING_REQUESTS=true` is a global opt-in for unsafe requests that also allow retry at the endpoint level. It does not override endpoint-level retry protection. Any endpoint called with `allowRetry: false` is never automatically replayed after a `429` response, so protected financial operations return the original rate-limited response for the application to reconcile and handle.

`VANDAR_AUTO_REFRESH` defaults to `false`. When set to `true`, the package may refresh an expiring access token before sending an authenticated API request. This requires a valid refresh token and a writable token store.

`VANDAR_FAIL_FAST_WITHOUT_TOKEN=false` preserves the existing behavior where an authenticated request may be sent without an `Authorization` header if no usable token is available. When set to `true`, an authenticated request without a usable access token fails before network I/O with a package token exception. Requests sent with `auth: false` are unaffected.

`VANDAR_WRAP_UNEXPECTED_EXCEPTIONS=true` preserves the existing package-level wrapping for unexpected HTTP runtime failures. When set to `false`, unexpected application or programming exceptions keep their original type. Known HTTP-client failures, such as connection errors or exhausted Laravel request retries, are still normalized as package request exceptions.

`VANDAR_RETRY_SAFE_REQUESTS_AFTER_UNAUTHORIZED=false` keeps `401` recovery disabled by default. When enabled, authenticated requests using `GET`, `HEAD`, or `OPTIONS` with `allowRetry: true` can be replayed once after recovery. The package checks whether a newer access token can be reused before attempting a refresh. This recovery applies only to safe methods. See [recovery after an API request returns `401`](token-refresh.md#recovery-after-an-api-request-returns-401).

Env/config fallback tokens remain supported, mainly for bootstrapping or development. Set `VANDAR_ACCESS_TOKEN_EXPIRES_AT` to an ISO 8601 datetime or Unix timestamp when you know the real token expiry. Otherwise, the package uses `VANDAR_ACCESS_TOKEN_TTL_SECONDS`. With `VANDAR_PERSIST_CONFIG_FALLBACK_TO_CACHE=true`, the cache token store seeds config credentials only when the cache key is absent and the driver can add the entry safely. The option defaults to `false`.

In multi-server production deployments, back the `cache` token store with a shared cache such as Redis so refreshed tokens and locks are visible to every worker.

Do not use file cache as the token store across multiple servers. Each server would have its own local token state and refresh locks, which can cause stale tokens or duplicate refresh attempts.

## API Resources

Available resource entry points:

```text
Vandar::business()
Vandar::customers()
Vandar::cards()
Vandar::ibans()
Vandar::inquiries()
Vandar::ipg()
Vandar::refunds()
Vandar::settlements()
Vandar::queuedSettlements()
Vandar::batchSettlements()
Vandar::avand()
Vandar::cashIn()
Vandar::subscriptions()
Vandar::subscription()
Vandar::directDebit()
```

Ravand is not implemented and remains future work.

## Basic Request

```php
use Zarbinco\LaravelVandar\Facades\Vandar;

$balance = Vandar::business()->balance();

if ($balance->successful()) {
    $data = $balance->data();
}
```

## Business

```php
$balance = Vandar::business()->balance();
$transactions = Vandar::business()->transactions(['page' => 1]);
```

## Customers

```php
$customer = Vandar::customers()->createIndividual([
    'first_name' => 'Fake',
    'last_name' => 'User',
    'mobile' => 'fake-mobile',
    'individual_national_code' => 'fake-national-code',
]);

$found = Vandar::customers()->find('fake-customer-id');
```

Customer authentication and customer cash-in-code endpoints are customer-scoped. Authentication services may require activation by Vandar support. The package sends the request and returns `VandarResponse`; your application decides how to store, trust, or act on the result.

```php
$kyc = Vandar::customers()->authenticationKyc('fake-customer-id', [
    'national_code' => 'fake-national-code',
    'birth_date' => 'fake-birth-date',
]);

$shahkar = Vandar::customers()->authenticationShahkar('fake-customer-id', [
    'mobile' => 'fake-mobile',
    'national_code' => 'fake-national-code',
]);

$customerCashInCode = Vandar::customers()->cashInCode('fake-customer-id');

$deletedCustomerCashInCode = Vandar::customers()->deleteCashInCode('fake-customer-id');
```

Customer cash-in-code is different from business-level Avand cash-in code. Do not log sensitive identity payloads without redaction.

Customer wallet deposit/withdraw endpoints only send Vandar requests. Your application remains responsible for local wallet balances, ledger entries, duplicate prevention, and reconciliation.

## Cards And IBANs

```php
$card = Vandar::cards()->create('fake-customer-id', [
    'card' => 'fake-card',
    'track_id' => 'fake-track-id',
]);

$iban = Vandar::ibans()->create('fake-customer-id', [
    'iban' => 'fake-iban',
    'track_id' => 'fake-track-id',
]);
```

`VANDAR_IBAN_DELETE_ENDPOINT_STYLE=path` is the default and keeps the existing delete endpoint shape: `DELETE /v3/business/{business}/customers/{customer}/ibans/{iban}`. Set `VANDAR_IBAN_DELETE_ENDPOINT_STYLE=documented` only if you want the alternative style shown in some Vandar documentation: `DELETE /v3/business/{business}/customers/{customer}/ibans` with the IBAN sent in the DELETE request body. Existing apps do not need code changes, and the documented style should be manually verified against the real Vandar API before production use.

## Inquiries

```php
$shahkar = Vandar::inquiries()->shahkar([
    'mobile' => 'fake-mobile',
    'national_code' => 'fake-national-code',
]);

$ibanInquiry = Vandar::inquiries()->iban([
    'iban' => 'fake-iban',
    'track_id' => 'fake-track-id',
]);
```

## IPG And Refunds

```php
$payment = Vandar::ipg()->send([
    'amount' => 100000,
    'callback_url' => 'https://example.com/payments/callback',
]);

$redirectUrl = Vandar::ipg()->redirectUrl('fake-payment-token');
$verified = Vandar::ipg()->verify('fake-payment-token');

$refund = Vandar::refunds()->create('fake-transaction-id', [
    'amount' => 100000,
    'track_id' => 'fake-track-id',
]);
```

IPG callback status is only callback status. It is not final payment success, and this package does not mark invoices or orders as paid.

Wrong pattern:

```php
if (Vandar::ipg()->callbackSucceeded($request)) {
    // Do not mark as paid here.
}
```

Correct pattern:

```php
$result = Vandar::ipg()->verifyCallback($request);

if (! $result->verified()) {
    // Keep invoice pending/failed.
}

$response = $result->response();
$transactionId = $result->transactionId();
$amount = $result->amount();
$factorNumber = $result->factorNumber();

// Application must still compare expected invoice/order amount,
// factor number/order id, token, and transaction id,
// then update payment idempotently.
```

Your application must call verify after the callback and must handle idempotency, amount matching, invoice/order matching, transaction/token comparison, persistence, and reconciliation.

For a fuller application-side example with a local payments table and controller skeleton, see [laravel-payment-integration.md](laravel-payment-integration.md).

### Safe callback controller skeleton

This skeleton keeps the SDK boundary visible: verify before marking anything paid. The SDK returns Vandar responses only; the DB transaction belongs to your application.

```php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Zarbinco\LaravelVandar\Exceptions\VandarIpgCallbackException;
use Zarbinco\LaravelVandar\Facades\Vandar;

public function callback(Request $request)
{
    try {
        $result = Vandar::ipg()->verifyCallback($request);
    } catch (VandarIpgCallbackException) {
        return response()->noContent();
    }

    if (! $result->verified()) {
        return response()->noContent();
    }

    DB::transaction(function () use ($result): void {
        // Load your local payment by stored Vandar token with a row lock.
        // Duplicate callbacks must be handled idempotently.
        // Compare amount, factorNumber/order id, token, and transaction id.
        // Normalize numeric strings before comparing amounts.
        // Update your own payment, invoice, order, or wallet records here.
    });

    return response()->noContent();
}
```

Do not treat the skeleton as package behavior. The package does not persist records, deduplicate callbacks, or decide whether a local invoice/order/wallet update is valid.

## Settlements

```php
$settlement = Vandar::settlements()->create([
    'iban' => 'fake-iban',
    'amount' => 100000,
    'track_id' => 'fake-track-id',
]);

$status = Vandar::settlements()->find('fake-track-id');
```

### Settlement Reason Codes

`ReasonCodes` gives you 41 current codes for new settlement forms and 19 legacy codes for receipts and reports. The catalog ships with the package and works offline, with no migrations or additional configuration.

The codes and Persian labels come from InBake. All 41 current codes and their Persian labels match the published Vandar tables in the same order. The legacy codes come from InBake's historical list, and the English labels are package translations. Each Vandar endpoint has its own acceptance requirements. [Vandar settlement documentation](https://docs.vandar.io/payout_service/settlement/store)

Pass the current options to your Blade view. Each option has a `code` for the submitted value and a `name` for the label.

```php
use Zarbinco\LaravelVandar\Support\ReasonCodes;

$reasons = ReasonCodes::options();
$englishReasons = ReasonCodes::options(locale: 'en');
```

```blade
<label for="reason_code">Settlement reason</label>
<select id="reason_code" name="reason_code" required>
    <option value="">Choose a reason</option>
    @foreach ($reasons as $reason)
        <option value="{{ $reason['code'] }}">{{ $reason['name'] }}</option>
    @endforeach
</select>
```

Use `isValid()` for current codes, `isLegacy()` for legacy codes, and `isKnown()` when either is acceptable. For Laravel form validation, apply `rules()` to require a current code. The rules check the value passed to the validator as supplied and reject legacy and lowercase codes. Call `normalize()` first if your application needs to trim whitespace or handle Persian or Arabic digits.

```php
$request->validate(['reason_code' => ReasonCodes::rules()]);
```

#### Standard settlements

Pass an enum or a current code string as `reasonCode`. The DTO validates it through `ReasonCodes::require()` in `toArray()`, which `createData()` and `storeData()` call before sending. For example, `ReasonCode::GDDS` and `' GDDS '` both become the string `'GDDS'`. A legacy, unknown, lowercase, or blank code raises `InvalidArgumentException`.

```php
use Zarbinco\LaravelVandar\DTO\SettlementCreateData;
use Zarbinco\LaravelVandar\Enums\ReasonCode;
use Zarbinco\LaravelVandar\Facades\Vandar;

$response = Vandar::settlements()->createData(new SettlementCreateData(
    iban: $iban,
    amount: 100000,
    trackId: $trackId,
    reasonCode: ReasonCode::GDDS,
));

$withString = new SettlementCreateData(
    iban: $iban,
    amount: 100000,
    trackId: $trackId,
    reasonCode: 'GDDS',
);

$withAdditional = new SettlementCreateData(
    iban: $iban,
    amount: 100000,
    trackId: $trackId,
    additional: ['reason_code' => 'GDDS'],
);
```

When `reasonCode` is omitted or `null`, the DTO sends `additional['reason_code']` exactly as supplied, including a `null` value. With a non-null `reasonCode`, any `additional['reason_code']` must exactly match the normalized string. A different string, extra whitespace in the additional value, or `null` raises `InvalidArgumentException` before the request. The payload omits `reason_code` when `reasonCode` is `null` and the key is absent from `additional`. Your application chooses the appropriate reason.

The array methods send the payload you supply. To validate form input before sending, use `ReasonCodes::require()`. It normalizes the input and raises `InvalidArgumentException` if the result is outside the current catalog.

```php
Vandar::settlements()->create([
    'iban' => $iban,
    'amount' => $amount,
    'track_id' => $trackId,
    'reason_code' => ReasonCodes::require($input),
]);
```

#### Queued and batch settlements

Give each item its own `reason_code`. Use an enum's string value for a code your application already knows, or validate submitted values before sending. This Laravel example checks every item and attaches any error to that item's reason field, so the request stops before dispatch.

```php
use Illuminate\Validation\ValidationException;

$items = [
    [
        'iban' => $firstIban,
        'amount' => 100000,
        'track_id' => $firstTrackId,
        'reason_code' => ReasonCode::GDDS->value,
    ],
    [
        'iban' => $secondIban,
        'amount' => 200000,
        'track_id' => $secondTrackId,
        'reason_code' => $secondReason, // For example, 'POSA' for payroll.
    ],
];

foreach ($items as $index => $item) {
    try {
        $items[$index]['reason_code'] = ReasonCodes::require($item['reason_code'] ?? null);
    } catch (\InvalidArgumentException $exception) {
        throw ValidationException::withMessages([
            "settlements.$index.reason_code" => $exception->getMessage(),
        ]);
    }
}
```

Use the validated items with the endpoint you intend to call. Queued settlements take `group_track_id` and a list under `settlements`. [Vandar queued settlement documentation](https://docs.vandar.io/payout_service/settlement_queued/store)

```php
$response = Vandar::queuedSettlements()->create([
    'group_track_id' => $groupTrackId,
    'settlements' => $items,
]);
```

Batch settlements take `batches_settlement` and a `batch_id` computed as the SHA-512 hash of the final item list encoded as JSON. Validate the codes before computing the hash. [Vandar batch settlement documentation](https://docs.vandar.io/payout_service/settlement_batch/store)

```php
$response = Vandar::batchSettlements()->create([
    'batch_id' => hash('sha512', json_encode($items, JSON_THROW_ON_ERROR)),
    'batches_settlement' => $items,
]);
```

#### Historical lookups

For saved payments, `title()` looks up both sets of codes and returns `null` when the code is unknown. Normalization keeps legacy codes as two-digit codes. For example, `۱۸` becomes `18`, which still means `خرید کالا`. Labels default to Persian (`fa`), including when you request an unsupported locale. Use `en` for English regardless of the Laravel application's locale.

```php
use Zarbinco\LaravelVandar\Enums\LegacyReasonCode;

$title = ReasonCodes::title($payment->reason_code);
$isLegacy = ReasonCodes::isLegacy($payment->reason_code);
$legacyTitle = LegacyReasonCode::CODE_18->title(); // خرید کالا
$englishTitle = ReasonCode::GDDS->title('en'); // Purchase of goods and services
```

Use `legacyOptions()` for historical filters and `all()` for reporting or inspection across both sets of codes. Use `options()` for new settlement forms. If your application keeps its own list, replace it with `codes()`, `legacyCodes()`, or the options methods, and forward existing helper calls to `ReasonCodes`.

## Optional Typed Request Data Objects

Array payloads remain the primary supported API. The optional request-data objects are additive helpers for IDE completion and local structure; existing applications do not need to migrate.

```php
use Zarbinco\LaravelVandar\DTO\IpgSendData;
use Zarbinco\LaravelVandar\DTO\RefundCreateData;
use Zarbinco\LaravelVandar\DTO\SettlementCreateData;
use Zarbinco\LaravelVandar\Facades\Vandar;

$payment = Vandar::ipg()->sendData(new IpgSendData(
    amount: 100000,
    callbackUrl: 'https://example.com/payments/callback',
    factorNumber: 'fake-factor-number',
    description: 'Fake payment description',
    additional: ['custom_field' => 'fake-custom-value'],
));

$settlement = Vandar::settlements()->createData(new SettlementCreateData(
    iban: 'fake-iban',
    amount: 100000,
    trackId: 'fake-track-id',
));

$refund = Vandar::refunds()->createData(
    transactionId: 'fake-transaction-id',
    data: new RefundCreateData(
        amount: 100000,
        trackId: 'fake-track-id',
    ),
);
```

Every request-data object implements `toArray()`. Optional fields are omitted only when they are `null`; valid `0`, `false`, and empty-string values remain in the payload. The `additional` array is passed through for documented or future endpoint fields, while typed core fields keep precedence over conflicting additional keys. Reserved typed keys are ignored from `additional` even when the typed value is `null`. DTOs do not perform remote business validation, resolve services, send network requests, or log payload values.

A settlement's optional reason follows the [rules for `reasonCode`](#standard-settlements).

## Subscription / Direct Debit

Direct Debit / Subscription services may require merchant or account activation from Vandar. The authorization redirect URL is for sending the user to the Vandar or bank authorization flow. The package only sends requests and returns `VandarResponse`; your application must store authorization IDs, withdrawal IDs, track IDs, refund IDs, and statuses safely.

```php
$banks = Vandar::subscriptions()->activeBanks();

$authorization = Vandar::subscriptions()->createAuthorization([
    'track_id' => 'fake-track-id',
    'mobile' => 'fake-mobile',
    'national_code' => 'fake-national-code',
]);

$authorizationUrl = Vandar::subscriptions()->authorizationUrl(
    $authorization->string('token') ?? 'fake-authorization-token',
);

$verified = Vandar::subscriptions()->verifyAuthorization('fake-authorization-id', [
    'track_id' => 'fake-track-id',
]);

$withdrawal = Vandar::subscriptions()->createWithdrawal([
    'authorization_id' => 'fake-authorization-id',
    'amount' => 100000,
    'track_id' => 'fake-track-id',
]);

$refund = Vandar::subscriptions()->createRefund([
    'withdrawal_id' => 'fake-withdrawal-id',
    'amount' => 100000,
    'track_id' => 'fake-track-id',
]);
```

Money-moving direct debit withdrawal and refund calls are not retried automatically by default. Even when global money-moving retries are enabled, endpoint-level retry vetoes remain final. Your application still needs idempotency, authorization, reconciliation, and duplicate-prevention. Do not log sensitive bank, account, card, IBAN, mobile, national-code, authorization, withdrawal, refund, or customer values without redaction.

## Avand/Cash-In

```php
$account = Vandar::avand()->account();
$balance = Vandar::avand()->balance(['track_id' => 'fake-track-id']);
$statement = Vandar::avand()->statement(['page' => 1]);
$code = Vandar::cashIn()->code();
```

All resource calls return `Zarbinco\LaravelVandar\DTO\VandarResponse`.

`json()` returns the parsed JSON array when available. `body()` keeps the raw response body for debugging, and `redactedBody()` returns a safer text body for logs. Use `jsonParseFailed()` to detect malformed JSON or unexpected upstream response bodies. Never log raw response bodies in production.

Do not log `$response->body()`, `$response->json()`, or `$response->toArray()` directly in production unless parsed JSON and headers have been redacted. `toArray()` includes `redacted_body` instead of raw body, but it preserves parsed JSON and headers for compatibility. Package exception context is redacted automatically.

For backward compatibility, `json()` remains array-oriented. If a service returns valid top-level scalar JSON such as `"ok"`, `123`, `true`, `false`, or `null`, `json()` still returns `[]`. Use the explicit decoded helpers when scalar JSON matters:

```php
if ($response->hasDecodedJson()) {
    $decoded = $response->decodedJson();
}

$scalar = $response->jsonScalar(default: null);
```

`hasDecodedJson()` is true for any non-empty valid JSON value, including valid JSON `null`. `decodedJson($default)` returns the default only when no valid JSON value was decoded. `jsonScalar($default)` returns only string, integer, float, or boolean values. `toArray()` keeps its existing key shape.

```php
$response = Vandar::ipg()->verify($token);

if ($response->jsonParseFailed()) {
    logger()->warning('Unexpected Vandar response body', [
        'status' => $response->status(),
        'content_type' => $response->contentType(),
        'body' => $response->redactedBody(),
    ]);
}
```

Use response helpers to inspect rate limits:

```php
if ($response->rateLimited()) {
    $retryAfter = $response->retryAfter();
}
```

Applications should implement queue throttling and idempotency for high-volume or financial workflows. A retried financial operation is only safe when your application provides the idempotency guarantees.

Treat timeouts and unknown responses from money-moving requests as unknown state. Reconcile local records with Vandar before repeating refunds, settlements, withdrawals, deposits, or payment verification calls.

## Testing With Fakes

Use `Vandar::fake()` to test application code without real HTTP calls.

```php
Vandar::fake([
    'ipg.send' => [
        'status' => 200,
        'body' => [
            'status' => 1,
            'token' => 'fake-payment-token',
        ],
    ],
]);

$response = Vandar::ipg()->send([
    'amount' => 100000,
    'callback_url' => 'https://example.com/payments/callback',
]);

Vandar::assertSent('ipg.send');
Vandar::assertSentCount('ipg.send', 1);
Vandar::assertNotSent('ipg.verify');
```

URL-based fakes are also supported:

```php
Vandar::fake([
    'POST https://ipg.vandar.io/api/v4/send' => [
        'body' => ['token' => 'fake-payment-token'],
    ],
]);
```

See [testing.md](testing.md) for more testing examples.
