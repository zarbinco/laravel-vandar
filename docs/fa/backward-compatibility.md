# سازگاری نسخه‌ها

[فارسی](backward-compatibility.md) | [English](../en/backward-compatibility.md)

`zarbinco/laravel-vandar` در اپلیکیشن‌های واقعی Laravel استفاده می‌شود؛ بنابراین تغییرات سازگاری باید آگاهانه، تست‌شده و مستند باشند.

## پشتیبانی Framework

| Laravel | Testbench استفاده‌شده در CI پکیج | PHP پشتیبانی‌شده |
| ------- | -------------------------------------: | ---------------- |
| 12      |                                    10 | 8.2–8.5          |
| 13      |                                    11 | 8.3–8.5          |

Laravel 12 حداقل نسخه‌ی Laravel پشتیبانی‌شده است. پشتیبانی Laravel 11 عمدا حذف شده است و این تغییر برای minor release بعدی، یعنی `v0.5.0`، مستند می‌شود. برای نصب آزاد این release line، Laravel 12 یا Laravel 13 لازم است.

Testbench فقط dependency توسعه است. اپلیکیشن‌ها Testbench را به‌عنوان package runtime نصب نمی‌کنند. Laravel 13 به PHP 8.3 یا جدیدتر نیاز دارد و مصرف‌کننده‌های Laravel 12 می‌توانند از PHP 8.2 استفاده کنند.

اپلیکیشن‌های Laravel 11 باید تا زمان upgrade به Laravel 12 یا Laravel 13 روی آخرین release سازگار با Laravel 11 بمانند؛ برای نمونه `composer require zarbinco/laravel-vandar:^0.4`.

## سیاست API عمومی

- APIهای عمومی فعلی که payload آرایه‌ای می‌گیرند همچنان پشتیبانی می‌شوند.
- request-data DTOهای typed فقط helper اختیاری هستند و کدهای فعلی لازم نیست از array مهاجرت کنند.
- methodها، DTOها، helperهای response و مستندات جدید می‌توانند به‌صورت additive در releaseهای minor اضافه شوند.
- نام methodهای عمومی، ترتیب پارامترها، نام پارامترها، type پارامترها، default valueها، return typeها، aliasها، نام resourceها، کلیدهای config، مسیر endpointها، رفتار token، رفتار retry و رفتار exception نباید بی‌صدا تغییر کنند.
- deprecationها باید در changelog، upgrade guide و مستندات مرتبط نوشته شوند.
- APIهای deprecated برای یک دوره‌ی migration مستند در دسترس می‌مانند.
- حذف عمدی API عمومی فقط برای major release نگه داشته می‌شود.
- اصلاحات امنیتی ممکن است رفتار edge-case ناامن را در صورت نیاز تغییر دهند، اما باید در changelog و upgrade notes توضیح داده شوند.
- سازگاری API عمومی به‌صورت خودکار بررسی می‌شود.

## سطح پایدار

مصرف‌کننده‌ها بهتر است به facadeها، resourceها، request-data DTOها، response DTOها، exceptionها، گزینه‌های config و helperهای تستی مستندشده وابسته باشند.

`Vandar::tokens()` به‌عنوان accessor روی facade محافظت می‌شود. methodهای سطح پایین `TokenManager` و جزئیات پیاده‌سازی token store ابزارهای advanced هستند و زیر پوشش تضمین compatibility API عمومی نیستند، مگر اینکه بعدا یک method مشخص صریحا stable مستند شود.

کلاس‌های داخلی transport، helperهای private، جزئیات پیاده‌سازی token store، internals مربوط به service provider و کلاس‌های مخصوص تست به‌صورت خودکار بخشی از API پایدار مصرف‌کننده نیستند. public بودن یک method روی کلاس داخلی به‌تنهایی به معنی API پشتیبانی‌شده نیست.

manifest سازگاری API عمومی عمدا entry pointهای پکیج، resourceهای عمومی expose شده توسط manager، `VandarResponse`، DTOهای response، exception typeها، contract مربوط به request-data، DTOهای اختیاری request-data و fake helperهای تست را پوشش می‌دهد. اضافه شدن method عمومی جدید مجاز است، اما حذف یا تغییر signature در سطح پشتیبانی‌شده باعث شکست audit سازگاری می‌شود.

## Request-data DTOها

DTOهای typed اختیاری هستند:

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

API آرایه‌ای قبلی همچنان پشتیبانی می‌شود:

```php
$response = Vandar::ipg()->send([
    'amount' => 100000,
    'callback_url' => 'https://example.com/payments/callback',
]);
```

متدهای `toArray()` در DTOها فقط مقدارهای اختیاری `null` را حذف می‌کنند. مقدارهای معتبر مثل `0`، `false` و string خالی باقی می‌مانند. فیلدهای اضافی برای fieldهای مستند یا آینده‌ی endpointها pass-through می‌شوند، اما فیلدهای typed core نسبت به کلیدهای conflicting در `additional` اولویت دارند. کلیدهای reserved مربوط به فیلدهای typed حتی وقتی مقدار typed برابر `null` باشد از `additional` پذیرفته نمی‌شوند؛ بنابراین typed `null` یعنی حذف آن کلید، نه fallback به مقدار conflicting داخل `additional`. DTOها remote business validation انجام نمی‌دهند، network request نمی‌فرستند، service resolve نمی‌کنند و payload را لاگ نمی‌کنند.

## Responseهای JSON scalar

`VandarResponse::json()` برای سازگاری همچنان array-oriented است. اگر JSON معتبر در سطح بالا scalar باشد، `json()` همچنان `[]` برمی‌گرداند.

برای endpointهایی که JSON scalar برمی‌گردانند از helperهای explicit استفاده کنید:

```php
if ($response->hasDecodedJson()) {
    $decoded = $response->decodedJson();
}

$scalar = $response->jsonScalar(default: null);
```

JSON معتبر `null` با `hasDecodedJson()` از JSON نامعتبر قابل تشخیص است. `toArray()` شکل کلیدهای قبلی خود را نگه می‌دارد و decoded scalar value را اضافه نمی‌کند.
