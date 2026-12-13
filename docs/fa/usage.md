# راهنمای استفاده

[فارسی](usage.md) | [English](../en/usage.md)

Laravel Vandar SDK توسط شرکت توسعه فناوری اطلاعات زربین طراحی، توسعه و نگهداری می‌شود. مثال‌ها از مقدارهای fake استفاده می‌کنند و نباید با credential واقعی جایگزین شوند مگر داخل اپلیکیشن خودتان.

`zarbinco/laravel-vandar` برای این ساخته شده که اپلیکیشن Laravel بتواند با APIهای Vandar صحبت کند. پکیج request می‌سازد، response برمی‌گرداند، tokenها را مدیریت می‌کند، package logها را redact می‌کند و fakeهای تستی می‌دهد. اما workflow پرداخت، ثبت invoice/order، کیف پول، ledger، callback handler، reconciliation و سیاست لاگ همچنان متعلق به اپلیکیشن شماست.

## نصب

```bash
composer require zarbinco/laravel-vandar
php artisan vendor:publish --tag=vandar-config
```

## تنظیمات مهم

```env
VANDAR_BUSINESS=
VANDAR_ACCESS_TOKEN=
VANDAR_REFRESH_TOKEN=
VANDAR_ACCESS_TOKEN_EXPIRES_AT=
VANDAR_TOKEN_STORE=cache
VANDAR_AUTO_REFRESH=false
VANDAR_FAIL_FAST_WITHOUT_TOKEN=false
VANDAR_PERSIST_CONFIG_FALLBACK_TO_CACHE=false
VANDAR_WRAP_UNEXPECTED_EXCEPTIONS=true
VANDAR_RETRY_SAFE_REQUESTS_AFTER_UNAUTHORIZED=false
VANDAR_IBAN_DELETE_ENDPOINT_STYLE=path
VANDAR_API_URL=https://api.vandar.io
VANDAR_IPG_URL=https://ipg.vandar.io
VANDAR_BATCH_URL=https://batch.vandar.io
VANDAR_SUBSCRIPTION_URL=https://subscription.vandar.io
VANDAR_IPG_API_KEY=
VANDAR_IPG_CALLBACK_URL=https://example.com/payments/callback
VANDAR_HTTP_VERIFY_SSL=true
VANDAR_LOGGING_ENABLED=false
VANDAR_RETRY_MONEY_MOVING_REQUESTS=false
```

پکیج از token storeهای `config`، `cache` و `custom` پشتیبانی می‌کند. راهنمای قفل مشترک، اتصال به مخزن سفارشی و رسیدگی به خطاها در [تمدید توکن در محیط عملیاتی](token-refresh.md) آمده است.

`VANDAR_AUTO_REFRESH` به‌صورت پیش‌فرض `false` است. با فعال کردن آن، پکیج می‌تواند توکن دسترسی نزدیک به انقضا را پیش از ارسال درخواست احراز هویت‌شده تمدید کند. این قابلیت به توکن تمدید معتبر و مخزن توکن قابل‌نوشتن نیاز دارد.

`VANDAR_FAIL_FAST_WITHOUT_TOKEN=false` رفتار قبلی را حفظ می‌کند؛ یعنی اگر token قابل استفاده وجود نداشته باشد، request احراز هویت‌شده ممکن است بدون header احراز هویت ارسال شود. اگر این گزینه `true` شود، request احراز هویت‌شده بدون access token قابل استفاده قبل از network I/O با exception مخصوص token متوقف می‌شود. requestهایی که با `auth: false` ارسال می‌شوند تحت تأثیر این گزینه نیستند.

`VANDAR_WRAP_UNEXPECTED_EXCEPTIONS=true` رفتار قبلی wrapping exceptionهای غیرمنتظره را نگه می‌دارد. اگر آن را `false` کنید، exceptionهای برنامه‌نویسی یا application با type اصلی خودشان بیرون می‌آیند. خطاهای شناخته‌شده‌ی HTTP client مثل connection failure یا تمام شدن retryهای Laravel همچنان به exceptionهای request مربوط به پکیج تبدیل می‌شوند.

گزینهٔ `VANDAR_RETRY_SAFE_REQUESTS_AFTER_UNAUTHORIZED` به‌صورت پیش‌فرض `false` است. با فعال کردن آن، فقط درخواست‌های احراز هویت‌شدهٔ `GET`، `HEAD` و `OPTIONS` با `allowRetry: true` پس از پاسخ `401` و بازیابی موفق، حداکثر یک بار دوباره فرستاده می‌شوند. پکیج پیش از درخواست تمدید بررسی می‌کند که آیا توکن دسترسی جدیدی برای استفاده در مخزن موجود است. جزئیات در [تمدید توکن در محیط عملیاتی](token-refresh.md) آمده است.

`VANDAR_RETRY_MONEY_MOVING_REQUESTS=true` فقط یک opt-in سراسری برای requestهای unsafe است که خود endpoint هم اجازه‌ی retry داده باشد. این گزینه محافظت endpoint-level را دور نمی‌زند. هر endpoint که با `allowRetry: false` صدا زده شود، بعد از response با status `429` به‌صورت خودکار replay نمی‌شود و همان response rate-limited به اپلیکیشن برمی‌گردد تا اپلیکیشن reconciliation و تصمیم امن بعدی را انجام دهد.

`VANDAR_ACCESS_TOKEN_EXPIRES_AT` می‌تواند زمان واقعی انقضای access token را با ISO 8601 یا Unix timestamp مشخص کند. اگر مقدار نداشته باشد یا نامعتبر باشد، رفتار قبلی بر اساس `VANDAR_ACCESS_TOKEN_TTL_SECONDS` حفظ می‌شود.

`VANDAR_PERSIST_CONFIG_FALLBACK_TO_CACHE` به‌صورت پیش‌فرض `false` است. اگر با مخزن `cache` آن را فعال کنید، پکیج زمانی توکن‌های پشتیبان تنظیمات را می‌نویسد که کلید مخزن در کش وجود نداشته باشد و درایور بتواند آن را به‌شکل ایمن اضافه کند.

## استفاده‌ی پایه

```php
use Zarbinco\LaravelVandar\Facades\Vandar;

$balance = Vandar::business()->balance();

if ($balance->successful()) {
    $data = $balance->data();
}
```

همه‌ی resourceها `Zarbinco\LaravelVandar\DTO\VandarResponse` برمی‌گردانند:

```php
$response->status();
$response->json();
$response->data();
$response->message();
$response->errors();
$response->body();
$response->redactedBody();
$response->jsonParseFailed();
$response->successful();
$response->throw();
```

برای diagnostics مربوط به body خام، از `redactedBody()` استفاده کنید. در production، مقدارهای `$response->body()`، `$response->json()` یا `$response->toArray()` را مستقیم لاگ نکنید مگر اینکه JSON و headerها را جداگانه redact کرده باشید. `toArray()` برای سازگاری، JSON و headerها را حفظ می‌کند.

برای سازگاری، `json()` همچنان array-oriented است. اگر یک سرویس JSON معتبر scalar مثل `"ok"`، `123`، `true`، `false` یا `null` برگرداند، `json()` همچنان `[]` می‌دهد. برای این حالت‌ها از helperهای explicit استفاده کنید:

```php
if ($response->hasDecodedJson()) {
    $decoded = $response->decodedJson();
}

$scalar = $response->jsonScalar(default: null);
```

`hasDecodedJson()` برای هر JSON معتبر و non-empty، حتی JSON معتبر `null`، مقدار `true` می‌دهد. `decodedJson($default)` فقط وقتی default را برمی‌گرداند که JSON معتبری decode نشده باشد. `jsonScalar($default)` فقط string، integer، float یا boolean برمی‌گرداند. شکل خروجی `toArray()` تغییر نکرده است.

## Resourceها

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

endpointهای authentication و cash-in-code برای customer ممکن است نیاز به فعال‌سازی از سمت Vandar داشته باشند. پکیج فقط request را می‌فرستد و response را برمی‌گرداند؛ اعتماد کردن، ذخیره کردن یا استفاده‌ی عملی از نتیجه با اپلیکیشن شماست.

## Card و IBAN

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

`VANDAR_IBAN_DELETE_ENDPOINT_STYLE=path` پیش‌فرض است و endpoint قدیمی را نگه می‌دارد:

```text
DELETE /v3/business/{business}/customers/{customer}/ibans/{iban}
```

اگر بخواهید شکل دیگری را که در بعضی مستندات Vandar آمده امتحان کنید، می‌توانید مقدار را `documented` بگذارید:

```env
VANDAR_IBAN_DELETE_ENDPOINT_STYLE=documented
```

در این حالت endpoint زیر استفاده می‌شود و مقدار IBAN در body درخواست DELETE فرستاده می‌شود:

```text
DELETE /v3/business/{business}/customers/{customer}/ibans
```

این حالت را قبل از production حتما با API واقعی Vandar تست کنید.

## IPG

callback به‌تنهایی نشانه‌ی پرداخت نهایی نیست. حتی اگر callback وضعیت OK بدهد، اپلیکیشن باید پرداخت را verify کند و بعد مبلغ، factor/order، token و transaction id را با رکورد داخلی خودش مقایسه کند.

```php
$payment = Vandar::ipg()->send([
    'amount' => 100000,
    'callback_url' => 'https://example.com/payments/callback',
]);

$redirectUrl = Vandar::ipg()->redirectUrl('fake-payment-token');
```

الگوی امن این است که بعد از callback از `verifyCallback()` یا `verify()` استفاده کنید و تصمیم نهایی را داخل اپلیکیشن خودتان بگیرید.

## کدهای علت تسویه

`ReasonCodes` شامل ۴۱ کد جاری برای فرم تسویه و ۱۹ کد قدیمی برای رسیدها و گزارش‌هاست. این فهرست همراه پکیج عرضه می‌شود و به‌صورت آفلاین، بدون مایگریشن یا تنظیمات تازه، در دسترس است.

کدها و عنوان‌های فارسی از فهرست InBake آمده‌اند. هر ۴۱ کد جاری و عنوان فارسی آن‌ها به همان ترتیب با جدول‌های منتشرشدهٔ وندار مطابقت دارند. کدهای قدیمی از فهرست سوابق InBake آمده‌اند و ترجمه‌های انگلیسی را پکیج ارائه می‌کند. پذیرش هر کد تابع الزامات همان مسیر API وندار است. [مستندات تسویهٔ وندار](https://docs.vandar.io/payout_service/settlement/store)

برای فهرست کشویی، گزینه‌های جاری را به نمای Blade بدهید. از `code` برای مقدار ارسالی و از `name` برای عنوان گزینه استفاده کنید.

```php
use Zarbinco\LaravelVandar\Support\ReasonCodes;

$reasons = ReasonCodes::options();
$englishReasons = ReasonCodes::options(locale: 'en');
```

```blade
<label for="reason_code">علت تسویه</label>
<select id="reason_code" name="reason_code" required>
    <option value="">علت تسویه را انتخاب کنید</option>
    @foreach ($reasons as $reason)
        <option value="{{ $reason['code'] }}">{{ $reason['name'] }}</option>
    @endforeach
</select>
```

`isValid()` کدهای جاری، `isLegacy()` کدهای قدیمی و `isKnown()` هر دو را می‌شناسد. برای اجباری کردن کد جاری در فرم Laravel از `rules()` استفاده کنید. این قواعد مقدار ورودیِ اعتبارسنج را همان‌طور که هست بررسی می‌کنند و کدهای قدیمی یا نوشته‌شده با حروف کوچک را رد می‌کنند. اگر می‌خواهید فاصله‌های ابتدا و انتهای رشته حذف شوند یا رقم‌های فارسی و عربی به انگلیسی تبدیل شوند، پیش از اعتبارسنجی `normalize()` را فراخوانی کنید.

```php
$request->validate(['reason_code' => ReasonCodes::rules()]);
```

### ثبت تسویه تکی

برای `reasonCode` یک عضو `ReasonCode` یا رشته‌ای از کدهای جاری بدهید. متدهای `createData()` و `storeData()` پیش از ارسال، `toArray()` را صدا می‌زنند و در همین مرحله کد با `ReasonCodes::require()` بررسی می‌شود. برای مثال، `ReasonCode::GDDS` و `' GDDS '` هر دو به رشتهٔ `'GDDS'` تبدیل می‌شوند. کد قدیمی، ناشناخته، خالی یا نوشته‌شده با حروف کوچک باعث `InvalidArgumentException` می‌شود.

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

اگر `reasonCode` را ندهید یا مقدار آن `null` باشد، مقدار `additional['reason_code']` عیناً ارسال می‌شود، حتی اگر `null` باشد. اگر `reasonCode` مقدار داشته باشد و کلید `reason_code` هم در `additional` آمده باشد، مقدار `additional` باید دقیقاً با رشته‌ای که از بررسی `reasonCode` به دست آمده برابر باشد. رشتهٔ متفاوت، فاصلهٔ اضافه یا `null` در `additional` پیش از ارسال درخواست باعث `InvalidArgumentException` می‌شود. اگر `reasonCode` برابر `null` باشد و کلید `reason_code` در `additional` نباشد، درخواست بدون این فیلد ساخته می‌شود. انتخاب علت با برنامهٔ شماست.

متدهایی که آرایه می‌گیرند همان داده‌ها را ارسال می‌کنند. برای بررسی ورودی فرم پیش از ارسال، از `ReasonCodes::require()` استفاده کنید. این متد ورودی را یکدست می‌کند و اگر کد حاصل در فهرست کدهای جاری نباشد، `InvalidArgumentException` رخ می‌دهد.

```php
Vandar::settlements()->create([
    'iban' => $iban,
    'amount' => $amount,
    'track_id' => $trackId,
    'reason_code' => ReasonCodes::require($input),
]);
```

### تسویه در نوبت و تسویهٔ گروهی

برای هر پرداخت، `reason_code` خودش را مشخص کنید. می‌توانید مقدار رشته‌ای یک عضو enum را بفرستید یا مقدار واردشده در فرم را بررسی کنید. در نمونهٔ Laravel زیر، کد هر پرداخت بررسی می‌شود. اگر کدی معتبر نباشد، خطا روی فیلد همان پرداخت نمایش داده می‌شود و درخواست ارسال نمی‌شود.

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
        'reason_code' => $secondReason, // برای نمونه، 'POSA' برای پرداخت حقوق.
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

فهرست بررسی‌شده را به سرویس موردنظرتان بدهید. برای تسویه در نوبت، `group_track_id` و فهرست `settlements` را بفرستید. [مستندات تسویه در نوبت وندار](https://docs.vandar.io/payout_service/settlement_queued/store)

```php
$response = Vandar::queuedSettlements()->create([
    'group_track_id' => $groupTrackId,
    'settlements' => $items,
]);
```

برای تسویهٔ گروهی، فهرست را در `batches_settlement` بفرستید. مقدار `batch_id` هش SHA-512 نسخهٔ JSON فهرست نهایی است. ابتدا کدها را بررسی کنید و سپس هش را بسازید. [مستندات تسویهٔ گروهی وندار](https://docs.vandar.io/payout_service/settlement_batch/store)

```php
$response = Vandar::batchSettlements()->create([
    'batch_id' => hash('sha512', json_encode($items, JSON_THROW_ON_ERROR)),
    'batches_settlement' => $items,
]);
```

### نمایش سوابق تسویه

برای پرداخت ثبت‌شده، `title()` عنوان کد جاری یا قدیمی را پیدا می‌کند و برای کد ناشناخته `null` برمی‌گرداند. کدهای قدیمی پس از یکدست شدن همچنان دورقمی‌اند. برای نمونه، `۱۸` به `18` تبدیل می‌شود و همچنان به معنی «خرید کالا» است. اگر زبانی مشخص نکنید یا زبان انتخابی پشتیبانی نشود، عنوان فارسی (`fa`) برمی‌گردد. برای عنوان انگلیسی، مستقل از زبان برنامهٔ Laravel، `en` را مشخص کنید.

```php
use Zarbinco\LaravelVandar\Enums\LegacyReasonCode;

$title = ReasonCodes::title($payment->reason_code);
$isLegacy = ReasonCodes::isLegacy($payment->reason_code);
$legacyTitle = LegacyReasonCode::CODE_18->title(); // خرید کالا
$englishTitle = ReasonCode::GDDS->title('en'); // Purchase of goods and services
```

برای فیلتر سوابق از `legacyOptions()`، برای گزارش شامل هر دو دسته از `all()` و برای فرم تسویهٔ جدید از `options()` استفاده کنید. اگر برنامهٔ شما فهرست جداگانه‌ای دارد، می‌توانید آن را با `codes()`، `legacyCodes()` یا متدهای دریافت گزینه‌ها جایگزین کنید و پیاده‌سازی متدهای فعلی برنامه را به `ReasonCodes` بسپارید.

## Request-data DTOهای اختیاری

payloadهای آرایه‌ای همچنان API اصلی و پشتیبانی‌شده هستند. request-data DTOها helperهای اختیاری برای IDE completion و ساختار محلی‌اند و کدهای فعلی لازم نیست migrate شوند.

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

همه‌ی request-data DTOها `toArray()` دارند. فیلدهای اختیاری فقط وقتی `null` باشند حذف می‌شوند؛ مقدارهای معتبر مثل `0`، `false` و string خالی در payload باقی می‌مانند. آرایه‌ی `additional` برای fieldهای مستند یا آینده‌ی endpointها pass-through است، اما فیلدهای typed core نسبت به کلیدهای conflicting داخل `additional` اولویت دارند. کلیدهای reserved مربوط به فیلدهای typed حتی وقتی مقدار typed برابر `null` باشد از `additional` پذیرفته نمی‌شوند. DTOها remote business validation انجام نمی‌دهند، service resolve نمی‌کنند، network request نمی‌فرستند و payload را لاگ نمی‌کنند.

علت تسویه طبق [قواعد `reasonCode`](#ثبت-تسویه-تکی) به آرایه تبدیل می‌شود.

## Subscription / Direct Debit

Direct Debit و Subscription ممکن است نیاز به فعال‌سازی حساب یا merchant در Vandar داشته باشند. پکیج methodها را در اختیار شما می‌گذارد، اما نگهداری authorizationها، withdrawalها، refundها، وضعیت‌ها و reconciliation با اپلیکیشن شماست.

```php
$banks = Vandar::subscriptions()->activeBanks();

$authorization = Vandar::subscriptions()->createAuthorization([
    'track_id' => 'fake-track-id',
    'mobile' => 'fake-mobile',
    'national_code' => 'fake-national-code',
]);
```

withdrawal و refund مالی به‌صورت پیش‌فرض retry خودکار نمی‌شوند. حتی وقتی retry سراسری عملیات مالی را فعال کرده‌اید، veto در سطح endpoint نهایی است. اگر timeout یا response نامشخص گرفتید، قبل از تکرار عملیات مالی حتما reconciliation انجام دهید.
