[English](README.md) | فارسی

<div dir="rtl">

# Laravel Vandar SDK

### یکپارچه‌سازی ساختاریافته، امن و سازگار با معماری Laravel برای APIهای وندار

[![Tests](https://github.com/zarbinco/laravel-vandar/actions/workflows/tests.yml/badge.svg)](https://github.com/zarbinco/laravel-vandar/actions/workflows/tests.yml)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/zarbinco/laravel-vandar.svg)](https://packagist.org/packages/zarbinco/laravel-vandar)
[![PHP Version](https://img.shields.io/packagist/dependency-v/zarbinco/laravel-vandar/php.svg)](https://packagist.org/packages/zarbinco/laravel-vandar)
[![License](https://img.shields.io/github/license/zarbinco/laravel-vandar.svg)](LICENSE.md)

این SDK به برنامه‌های Laravel کمک می‌کند درخواست‌های وندار را بسازند، پاسخ‌ها و خطاهای API را به‌شکل ساختاریافته دریافت کنند، توکن‌ها را مدیریت کنند و اتصال به وندار را آفلاین آزمایش کنند. **شرکت توسعه فناوری اطلاعات زربین** نگهدارندهٔ این پکیج است.

## شروع سریع

پکیج را نصب کنید و فایل تنظیمات را منتشر کنید.

<div dir="ltr">

```bash
composer require zarbinco/laravel-vandar
php artisan vendor:publish --tag=vandar-config
```

</div>

مقدارهای موردنیاز اپلیکیشن را تنظیم کنید:

<div dir="ltr">

```env
VANDAR_BUSINESS=
VANDAR_ACCESS_TOKEN=
VANDAR_REFRESH_TOKEN=
VANDAR_TOKEN_STORE=cache
VANDAR_IPG_API_KEY=
VANDAR_IPG_CALLBACK_URL=
```

</div>

استفاده از facade در کد اپلیکیشن:

<div dir="ltr">

```php
use Zarbinco\LaravelVandar\Facades\Vandar;

$balance = Vandar::business()->balance();

if ($balance->successful()) {
    $data = $balance->data();
}
```

</div>

پیش از فعال کردن درخواست‌های انتقال وجه، [نکات امنیتی](docs/fa/security.md) و [راهنمای اتصال پرداخت در Laravel](docs/fa/laravel-payment-integration.md) را بخوانید.

## وضعیت پروژه

<a href="https://github.com/zarbinco/laravel-vandar/actions/workflows/tests.yml">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/quality-dashboard.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/quality-dashboard.light.svg">
    <img alt="تعداد تست‌ها و assertionهای ثبت‌شدهٔ PHPUnit و نتایج بررسی کیفیت" src="assets/svg/quality-dashboard.light.svg">
  </picture>
</a>

اگر آماری نمایش داده شود، حاصل یک اجرای PHPUnit با PHP 8.3 و Laravel 13 روی کامیت درج‌شده است. [آخرین اجراهای تست](https://github.com/zarbinco/laravel-vandar/actions/workflows/tests.yml)

## قابلیت‌های اصلی

<a href="docs/fa/endpoint-support.md">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/api-coverage.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/api-coverage.light.svg">
    <img alt="نقشهٔ APIهای پرداخت و تسویه، خدمات مشتری، استعلام‌های بانکی، آوند و برداشت مستقیم" src="assets/svg/api-coverage.light.svg">
  </picture>
</a>

جزئیات هر عملیات در [جدول APIهای پشتیبانی‌شده](docs/fa/endpoint-support.md) آمده است. راوند در [نقشهٔ راه](docs/fa/roadmap.md) قرار دارد.

## ارزش پیشنهادی

- مدیریت امن Access Token و Refresh Token با مخزن مبتنی بر تنظیمات، کش یا مخزن سفارشی.
- ساختار یکسان برای درخواست‌ها، DTO پاسخ `VandarResponse` و exceptionهای API، همراه با دسترسی مستقیم به API در صورت نیاز.
- redaction اطلاعات حساس در لاگ‌های پکیج و جزئیات خطاها.
- fakeهای آفلاین و HTTP در Laravel برای آزمودن درخواست‌ها.

## سازگاری

<a href="docs/fa/backward-compatibility.md">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/support-matrix.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/support-matrix.light.svg">
    <img alt="جدول سازگاری PHP و Laravel همراه با ترکیب‌های تعریف‌شده برای CI و نتیجه‌های ثبت‌شده" src="assets/svg/support-matrix.light.svg">
  </picture>
</a>

Laravel 12 حداقل نسخه‌ی Laravel پشتیبانی‌شده است و با PHP 8.2 کار می‌کند. Laravel 13 به PHP 8.3 یا جدیدتر نیاز دارد. Testbench فقط برای توسعه و تست پکیج استفاده می‌شود. [جدول و سیاست سازگاری](docs/fa/backward-compatibility.md)

اگر از Laravel 11 استفاده می‌کنید، تا زمان ارتقا می‌توانید پکیج را با `composer require zarbinco/laravel-vandar:^0.4` نصب کنید. [راهنمای ارتقا](UPGRADE.md)

## چرخهٔ توکن

<a href="docs/fa/token-refresh.md">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/token-lifecycle.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/token-lifecycle.light.svg">
    <img alt="مراحل خواندن توکن دسترسی و ارسال درخواست، با تمدید اختیاری، قفل مشترک و شرایط بازیابی پس از پاسخ ۴۰۱" src="assets/svg/token-lifecycle.light.svg">
  </picture>
</a>

تمدید توکن هنگام درخواست اختیاری است. بازیابی درخواست‌های مجاز `GET`، `HEAD` و `OPTIONS` پس از پاسخ `401` هم تنظیم جداگانه‌ای دارد. برای زمان‌بندی تمدید، قفل مشترک یا مخزن سفارشی، [راهنمای تمدید توکن](docs/fa/token-refresh.md) را ببینید.

## ایمنی درخواست‌های مالی

<a href="docs/fa/production-checklist.md">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/money-moving-safety.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/money-moving-safety.light.svg">
    <img alt="سازوکارهای ایمنی درخواست‌های مالی شامل کنترل ارسال دوباره، پوشاندن داده‌های حساس، هماهنگی توکن، اعتبارسنجی، گزارش خطا و تطبیق مالی" src="assets/svg/money-moving-safety.light.svg">
  </picture>
</a>

امکان ارسال دوباره به نوع عملیات بستگی دارد. اگر مهلت درخواست تمام شد و نتیجه مشخص نبود، پیش از ارسال دوباره، وضعیت عملیات را با وندار تطبیق دهید. [چک‌لیست محیط عملیاتی](docs/fa/production-checklist.md)

## کدهای علت تسویه

<a href="docs/fa/usage.md#کدهای-علت-تسویه">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/reason-codes.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/reason-codes.light.svg">
    <img alt="فهرست کدهای علت تسویه، شامل کدهای جاری برای اعتبارسنجی و کدهای قدیمی برای نمایش سوابق" src="assets/svg/reason-codes.light.svg">
  </picture>
</a>

برای گزینه‌های فرم از `ReasonCodes::options()` و برای نمایش علت پرداخت‌های ثبت‌شده از `ReasonCodes::title()` استفاده کنید. برای اعتبارسنجی پیش از ارسال، یک عضو `ReasonCode` یا رشته‌ای از کدهای جاری را در پارامتر اختیاری `reasonCode` از `SettlementCreateData` بگذارید. برای درخواست آرایه‌ای، از `ReasonCodes::require()` استفاده کنید. [راهنمای کدهای علت تسویه](docs/fa/usage.md#کدهای-علت-تسویه)

## معماری

<a href="docs/fa/README.md#مرز-مسئولیت-پکیج">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/sdk-boundary.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/sdk-boundary.light.svg">
    <img alt="مرز مسئولیت SDK و برنامهٔ مصرف‌کننده در ارتباط با APIهای وندار" src="assets/svg/sdk-boundary.light.svg">
  </picture>
</a>

برنامهٔ شما پس از تأیید تراکنش دربارهٔ به‌روزرسانی وضعیت پرداخت و ثبت در دفتر مالی تصمیم می‌گیرد. تطبیق تراکنش‌ها، مجوز دسترسی و جلوگیری از پردازش تکراری نیز بر عهدهٔ برنامه است.

<details>
<summary>متدهای facade و نوع پاسخ‌ها</summary>

متدهای زیر از طریق facade به نام `Vandar` در دسترس‌اند.

<div dir="ltr">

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

</div>

`Vandar::tokens()` برای اپلیکیشن‌هایی است که عمدا lifecycle مربوط به token را از طریق SDK مدیریت می‌کنند. خود accessor بخشی از سطح پشتیبانی‌شده‌ی facade است، اما methodهای سطح پایین `TokenManager` و جزئیات پیاده‌سازی token store زیر پوشش تضمین compatibility API عمومی نیستند.

تمام resourceهای نام‌گذاری‌شده برای پاسخ‌های HTTP مقدار `Zarbinco\LaravelVandar\DTO\VandarResponse` برمی‌گردانند. این DTO برای بررسی status، خواندن JSON/data، پیام‌ها، خطاها، اطلاعات rate limit، diagnostics مربوط به body خام و خروجی redacted helper دارد.

</details>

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
- [راهنمای نگهداری نمودارهای README (انگلیسی)](https://github.com/zarbinco/laravel-vandar/blob/main/docs/en/readme-visuals.md)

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

</div>
