[English](README.md) | فارسی

# Laravel Vandar SDK

### یکپارچه‌سازی ساختاریافته، امن و سازگار با معماری Laravel برای APIهای وندار

[![Tests](https://github.com/zarbinco/laravel-vandar/actions/workflows/tests.yml/badge.svg)](https://github.com/zarbinco/laravel-vandar/actions/workflows/tests.yml)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/zarbinco/laravel-vandar.svg)](https://packagist.org/packages/zarbinco/laravel-vandar)
[![PHP Version](https://img.shields.io/packagist/dependency-v/zarbinco/laravel-vandar/php.svg)](https://packagist.org/packages/zarbinco/laravel-vandar)
[![License](https://img.shields.io/github/license/zarbinco/laravel-vandar.svg)](LICENSE.md)

Laravel Vandar SDK توسط **شرکت توسعه فناوری اطلاعات زربین**
طراحی، توسعه و نگهداری می‌شود.

- وب‌سایت شرکت: https://zarbinco.com
- مخزن پروژه: https://github.com/zarbinco/laravel-vandar

Laravel Vandar SDK یک لایه‌ی ساختاریافته برای اتصال اپلیکیشن‌های Laravel به APIهای وندار فراهم می‌کند. پیاده‌سازی مستقیم APIهای مالی در هر پروژه معمولا نیازمند تکرار کارهایی مثل احراز هویت، مدیریت Access Token و Refresh Token، ساخت و ارسال درخواست‌ها، استانداردسازی پاسخ‌ها، مدیریت خطاهای API، محافظت از اطلاعات حساس، ملاحظات retry و idempotency، Logging، تست، و نگهداری Endpointها با تغییر API است.

این SDK این بخش‌های تکراری را متمرکز می‌کند تا تیم‌های توسعه بتوانند روی منطق کسب‌وکار اپلیکیشن خود تمرکز کنند. پکیج درخواست‌های وندار را ارسال می‌کند و پاسخ ساختاریافته برمی‌گرداند؛ اما ledger مالی، reconciliation، وضعیت پرداخت، قواعد authorization و idempotency در سطح کسب‌وکار همچنان مسئولیت اپلیکیشن مصرف‌کننده است.

## هدف پروژه

هدف این پروژه ساده‌تر کردن توسعه، تست، نگهداری و بازبینی یکپارچه‌سازی وندار در اپلیکیشن‌های Laravel است. به‌جای پخش شدن HTTP call، مدیریت token، تحلیل response و منطق redaction در بخش‌های مختلف اپلیکیشن، این پکیج یک سطح SDK سازگار با Laravel ارائه می‌دهد که شامل resourceها، DTOها، exceptionها، config قابل انتشار و fakeهای تستی است.

## قابلیت‌های اصلی

پیاده‌سازی فعلی شامل این بخش‌هاست:

- عملیات IPG شامل ارسال درخواست پرداخت، ساخت URL درگاه، دریافت اطلاعات تراکنش، verify و helperهای ایمن برای callback.
- اطلاعات کسب‌وکار، کاربران، موجودی، alias کیف پول و فهرست تراکنش‌ها.
- Customers، فیلدهای مشتری، عملیات کیف پول مشتری، احراز هویت مشتری و cash-in code مشتری.
- کارت‌ها و IBANهای مشتری.
- استعلام‌های بانکی و هویتی شامل KYC، Shahkar، شناسه ملی، کد پستی، اطلاعات شرکت، IBAN، کارت و تبدیل کارت به IBAN.
- عملیات refund، settlement، queued settlement و batch settlement.
- عملیات Avand / cash-in شامل حساب، موجودی، statement، label، code، تراکنش‌های PIC و suspicious payment.
- Subscription / Direct Debit شامل بانک‌ها، authorizationها، withdrawalها و refundها.
- مدیریت امن Access Token و Refresh Token با token storeهای `config`، `cache` و `custom`.
- DTO ساختاریافته‌ی `VandarResponse` و مدیریت ساختاریافته‌ی exceptionهای API.
- redaction اطلاعات حساس در لاگ‌های پکیج و context خطاها.
- fakeهای آفلاین، Laravel HTTP testing fake و assertionهای مربوط به درخواست‌ها.
- دسترسی raw API برای سناریوهای پیشرفته‌ای که هنوز resource اختصاصی ندارند.

Ravand به‌صورت شفاف به‌عنوان کار آینده مستند شده و به‌عنوان قابلیت موجود معرفی نمی‌شود.

## ارزش پیشنهادی

- کاهش کدهای تکراری برای اتصال به APIهای وندار در پروژه‌های Laravel.
- تجربه‌ی توسعه‌ی یکنواخت با facade، service provider، config قابل انتشار، resourceها، DTOها و exceptionها.
- متمرکز شدن احراز هویت، refresh token، پردازش response، نگاشت خطاها و redaction.
- تست‌پذیری بهتر با fakeهای آفلاین و assertionهای مربوط به درخواست‌ها.
- معماری قابل توسعه بر پایه‌ی resourceها و raw API access.
- آمادگی بیشتر برای اضافه کردن قابلیت‌های آینده‌ی وندار، بدون انتقال workflowهای اختصاصی اپلیکیشن به داخل SDK.

## معماری

پکیج از طریق facade به نام `Vandar` و entry pointهای resource محور در دسترس است:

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

`Vandar::tokens()` برای اپلیکیشن‌هایی است که عمدا lifecycle مربوط به token را از طریق SDK مدیریت می‌کنند. خود accessor بخشی از سطح پشتیبانی‌شده‌ی facade است، اما methodهای سطح پایین `TokenManager` و جزئیات پیاده‌سازی token store زیر پوشش تضمین compatibility API عمومی نیستند.

تمام resourceهای نام‌گذاری‌شده برای پاسخ‌های HTTP مقدار `Zarbinco\LaravelVandar\DTO\VandarResponse` برمی‌گردانند. این DTO برای بررسی status، خواندن JSON/data، پیام‌ها، خطاها، اطلاعات rate limit، diagnostics مربوط به body خام و خروجی redacted helper دارد.

## وضعیت پروژه

پکیج در مرحله‌ی توسعه‌ی فعال پیش از نسخه‌ی 1.0 قرار دارد. شواهد فعلی مخزن شامل تست‌های PHPUnit، تحلیل PHPStan/Larastan، public API compatibility audit، بررسی فرمت با Laravel Pint، Composer validation، CI در GitHub Actions، مستندات فارسی و انگلیسی، changelog، security policy، upgrade guide، مستندات endpointها، ابزارهای تست و نکات ایمنی مناسب production است.

از آن‌جا که این پروژه یک SDK برای APIهای مالی است، بهتر است اپلیکیشن‌های مصرف‌کننده پیش از هر upgrade، جدول endpointهای پشتیبانی‌شده و راهنمای امنیتی را دوباره بررسی کنند.

## سازگاری

| Laravel | Testbench استفاده‌شده در CI پکیج | PHP پشتیبانی‌شده |
| ------- | -------------------------------------: | ---------------- |
| 12      |                                    10 | 8.2–8.5          |
| 13      |                                    11 | 8.3–8.5          |

Laravel 12 حداقل نسخه‌ی Laravel پشتیبانی‌شده است. پشتیبانی Laravel 11 عمدا حذف شده است و این تغییر برای minor release بعدی، یعنی `v0.5.0`، مستند می‌شود. برای نصب آزاد این release line، Laravel 12 یا Laravel 13 لازم است.

Testbench فقط dependency توسعه است. اپلیکیشن‌ها Testbench را به‌عنوان package runtime نصب نمی‌کنند. Composer بر اساس نسخه‌ی PHP و Laravel اپلیکیشن، dependencyهای سازگار را انتخاب می‌کند.

Laravel 13 به PHP 8.3 یا جدیدتر نیاز دارد و روی PHP 8.2 نصب نمی‌شود. مصرف‌کننده‌های Laravel 12 می‌توانند از PHP 8.2 استفاده کنند.

اپلیکیشن‌های Laravel 11 باید تا زمان upgrade به Laravel 12 یا Laravel 13 روی آخرین release سازگار با Laravel 11 بمانند؛ برای نمونه `composer require zarbinco/laravel-vandar:^0.4`. نصب‌های فعلی Laravel 11 فقط به‌خاطر وجود release جدید ناگهان fail نمی‌شوند، اما update آزاد بعدی Composer نباید این release ناسازگار را نصب کند.

## شروع سریع

نصب پکیج با Composer:

```bash
composer require zarbinco/laravel-vandar
```

انتشار فایل تنظیمات Laravel:

```bash
php artisan vendor:publish --tag=vandar-config
```

مقدارهای موردنیاز اپلیکیشن را تنظیم کنید:

```env
VANDAR_BUSINESS=
VANDAR_ACCESS_TOKEN=
VANDAR_REFRESH_TOKEN=
VANDAR_TOKEN_STORE=cache
VANDAR_IPG_API_KEY=
VANDAR_IPG_CALLBACK_URL=
```

استفاده از facade در کد اپلیکیشن:

```php
use Zarbinco\LaravelVandar\Facades\Vandar;

$balance = Vandar::business()->balance();

if ($balance->successful()) {
    $data = $balance->data();
}
```

برای سیستم‌های production، قبل از فعال کردن flowهای مالی، نکات امنیتی، راهنمای integration پرداخت و جدول endpointهای پشتیبانی‌شده را بررسی کنید.

## کدهای علت تسویه

برای ساخت فهرست کشویی فرم تسویه از `ReasonCodes::options()` و برای نمایش علت یک پرداخت ثبت‌شده از `ReasonCodes::title()` استفاده کنید. پکیج ۴۱ کد جاری و ۱۹ کد قدیمی برای سوابق پرداخت دارد. عنوان همهٔ کدها به فارسی و انگلیسی در دسترس است.

برای اعتبارسنجی پیش از ارسال تسویه، یک عضو `ReasonCode` یا رشته‌ای از کدهای جاری را به پارامتر اختیاری `reasonCode` در `SettlementCreateData` بدهید. اگر درخواست را به‌صورت آرایه می‌سازید، همین بررسی را با `ReasonCodes::require()` انجام دهید. انتخاب علت با برنامهٔ شماست و فهرست کدها از زمان نصب پکیج در دسترس است.

نمونه‌های فرم، انواع درخواست تسویه و نمایش سوابق را در [راهنمای کدهای علت تسویه](docs/fa/usage.md#کدهای-علت-تسویه) ببینید.

## مستندات تکمیلی

- [مستندات فارسی](docs/fa/README.md)
- [مستندات انگلیسی](docs/en/README.md)
- [نصب و استفاده](docs/fa/usage.md)
- [سیاست سازگاری نسخه‌ها](docs/fa/backward-compatibility.md)
- [جدول endpointهای پشتیبانی‌شده](docs/fa/endpoint-support.md)
- [نکات امنیتی](docs/fa/security.md)
- [تست با fakeها](docs/fa/testing.md)
- [نمونه‌ی integration پرداخت در Laravel](docs/fa/laravel-payment-integration.md)
- [چک‌لیست production](docs/fa/production-checklist.md)
- [راهنمای upgrade](UPGRADE.md)
- [Changelog](CHANGELOG.md)

## توسعه‌دهنده و نگهدارنده

**شرکت توسعه فناوری اطلاعات زربین**

- وب‌سایت: https://zarbinco.com
- گیت‌هاب: https://github.com/zarbinco
- مخزن پکیج: https://github.com/zarbinco/laravel-vandar

## چشم‌انداز همکاری با وندار

شرکت توسعه فناوری اطلاعات زربین علاقه‌مند است با همکاری فنی مجموعه وندار، تطابق این SDK با APIهای وندار را حفظ کند، تجربه‌ی توسعه‌دهندگان Laravel را بهبود دهد، پشتیبانی از سرویس‌های جدید وندار را سریع‌تر کند، بازخورد فنی دریافت کند و مسیر لازم برای حمایت یا تأیید رسمی این پروژه را بررسی کند.

این بخش یک هدف همکاری را توضیح می‌دهد و به معنی وجود تأیید، endorsement، certification یا نگهداری فعلی پروژه توسط وندار نیست.

## توضیح درباره نام وندار

نام و علائم تجاری وندار متعلق به صاحبان قانونی آن است و استفاده از آن‌ها در این مخزن صرفاً برای معرفی APIها و سرویس‌های سازگار با این SDK انجام شده است.

## مجوز

این پکیج با مجوز [MIT](LICENSE.md) منتشر شده است.
