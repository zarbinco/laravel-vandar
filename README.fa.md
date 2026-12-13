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

نصب پکیج با Composer:

<div dir="ltr">

```bash
composer require zarbinco/laravel-vandar
```

</div>

انتشار فایل تنظیمات Laravel:

<div dir="ltr">

```bash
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

## قابلیت‌های اصلی

<a href="docs/fa/endpoint-support.md">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/api-coverage.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/api-coverage.light.svg">
    <img alt="نقشهٔ APIهای پرداخت و تسویه، خدمات مشتری، استعلام‌های بانکی، آوند و برداشت مستقیم" src="assets/svg/api-coverage.light.svg">
  </picture>
</a>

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

جزئیات هر عملیات در [جدول APIهای پشتیبانی‌شده](docs/fa/endpoint-support.md) آمده است. راوند در [نقشهٔ راه](docs/fa/roadmap.md) قرار دارد.

## ارزش پیشنهادی

در پروژه‌های Laravel می‌توانید از facade، service provider، تنظیمات، داده‌های درخواست و مدیریت خطای یکسان استفاده کنید. برای آزمایش اتصال، fakeهای آفلاین و بررسی درخواست‌ها در دسترس‌اند. از طریق resource خام هم می‌توانید دیگر عملیات وندار را فراخوانی کنید.

## وضعیت پروژه

<a href="https://github.com/zarbinco/laravel-vandar/actions/workflows/tests.yml">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/quality-dashboard.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/quality-dashboard.light.svg">
    <img alt="داشبورد کیفیت با تعداد تست‌ها و assertionهای PHPUnit، نتیجهٔ کنترل‌های کیفیت و سوابق اجرا" src="assets/svg/quality-dashboard.light.svg">
  </picture>
</a>

نتیجه‌های داشبورد به کامیت مشخص‌شده در تصویر مربوط‌اند. آخرین اجراها را در [گردش‌کار تست](https://github.com/zarbinco/laravel-vandar/actions/workflows/tests.yml) ببینید.

## سازگاری

<a href="docs/fa/backward-compatibility.md">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/support-matrix.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/support-matrix.light.svg">
    <img alt="جدول سازگاری PHP و Laravel همراه با ترکیب‌های تعریف‌شده برای CI و نتیجه‌های ثبت‌شده" src="assets/svg/support-matrix.light.svg">
  </picture>
</a>

| Laravel | Testbench استفاده‌شده در CI پکیج | PHP پشتیبانی‌شده |
| ------- | -------------------------------------: | ---------------- |
| 12      |                                    10 | 8.2–8.5          |
| 13      |                                    11 | 8.3–8.5          |

Laravel 12 حداقل نسخه‌ی Laravel پشتیبانی‌شده است. پشتیبانی Laravel 11 عمدا حذف شده است و این تغییر از نسخهٔ 1.0.0 اعمال شد. برای نسخه‌های فعلی، Laravel 12 یا Laravel 13 لازم است.

Testbench فقط dependency توسعه است. اپلیکیشن‌ها Testbench را به‌عنوان package runtime نصب نمی‌کنند. Composer بر اساس نسخه‌ی PHP و Laravel اپلیکیشن، dependencyهای سازگار را انتخاب می‌کند.

Laravel 13 به PHP 8.3 یا جدیدتر نیاز دارد و روی PHP 8.2 نصب نمی‌شود. مصرف‌کننده‌های Laravel 12 می‌توانند از PHP 8.2 استفاده کنند.

اپلیکیشن‌های Laravel 11 باید تا زمان upgrade به Laravel 12 یا Laravel 13 روی آخرین release سازگار با Laravel 11 بمانند؛ برای نمونه `composer require zarbinco/laravel-vandar:^0.4`. نصب‌های فعلی Laravel 11 فقط به‌خاطر وجود release جدید ناگهان fail نمی‌شوند، اما update آزاد بعدی Composer نباید این release ناسازگار را نصب کند.

## چرخهٔ توکن

<a href="docs/fa/token-refresh.md">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/token-lifecycle.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/token-lifecycle.light.svg">
    <img alt="مراحل خواندن توکن دسترسی و ارسال درخواست، با تمدید اختیاری، قفل مشترک و شرایط بازیابی پس از پاسخ ۴۰۱" src="assets/svg/token-lifecycle.light.svg">
  </picture>
</a>

پکیج از مخزن توکن تنظیم‌شده و تمدید زمان‌بندی‌شده پشتیبانی می‌کند. تمدید هنگام درخواست و بازیابی درخواست‌های مجاز پس از پاسخ `401` را می‌توانید جداگانه فعال کنید. جزئیات قفل مشترک، مخزن سفارشی و بازیابی در [راهنمای تمدید توکن](docs/fa/token-refresh.md) آمده است.

## ایمنی درخواست‌های مالی

<a href="docs/fa/production-checklist.md">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/money-moving-safety.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/money-moving-safety.light.svg">
    <img alt="سازوکارهای ایمنی درخواست‌های مالی شامل کنترل ارسال دوباره، پوشاندن داده‌های حساس، هماهنگی توکن، اعتبارسنجی، گزارش خطا و تطبیق مالی" src="assets/svg/money-moving-safety.light.svg">
  </picture>
</a>

سیاست ارسال دوباره برای درخواست‌های مالی محافظت‌شده به عملیات مربوط بستگی دارد. اگر با پایان مهلت درخواست نتیجه نامعلوم ماند، پیش از ارسال دوباره وضعیت عملیات را با وندار تطبیق دهید. جزئیات در [چک‌لیست محیط عملیاتی](docs/fa/production-checklist.md) آمده است.

## کدهای علت تسویه

<a href="docs/fa/usage.md#کدهای-علت-تسویه">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/reason-codes.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/reason-codes.light.svg">
    <img alt="فهرست کدهای علت تسویه، شامل کدهای جاری برای اعتبارسنجی و کدهای قدیمی برای نمایش سوابق" src="assets/svg/reason-codes.light.svg">
  </picture>
</a>

برای ساخت فهرست کشویی فرم تسویه از `ReasonCodes::options()` و برای نمایش علت یک پرداخت ثبت‌شده از `ReasonCodes::title()` استفاده کنید. پکیج ۴۱ کد جاری و ۱۹ کد قدیمی برای سوابق پرداخت دارد. عنوان همهٔ کدها به فارسی و انگلیسی در دسترس است.

برای اعتبارسنجی پیش از ارسال تسویه، یک عضو `ReasonCode` یا رشته‌ای از کدهای جاری را به پارامتر اختیاری `reasonCode` در `SettlementCreateData` بدهید. اگر درخواست را به‌صورت آرایه می‌سازید، همین بررسی را با `ReasonCodes::require()` انجام دهید. انتخاب علت با برنامهٔ شماست و فهرست کدها از زمان نصب پکیج در دسترس است.

نمونه‌های فرم، انواع درخواست تسویه و نمایش سوابق را در [راهنمای کدهای علت تسویه](docs/fa/usage.md#کدهای-علت-تسویه) ببینید.

## معماری

<a href="docs/fa/README.md#مرز-مسئولیت-پکیج">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/svg/sdk-boundary.dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="assets/svg/sdk-boundary.light.svg">
    <img alt="مرز مسئولیت SDK و برنامهٔ مصرف‌کننده در ارتباط با APIهای وندار" src="assets/svg/sdk-boundary.light.svg">
  </picture>
</a>

این SDK درخواست‌ها و پاسخ‌های API وندار را مدیریت می‌کند. ثبت و مدیریت وضعیت پرداخت، دفتر مالی، تطبیق تراکنش‌ها، قواعد دسترسی و جلوگیری از پردازش تکراری بر عهدهٔ برنامهٔ شماست.

پکیج از طریق facade به نام `Vandar` و entry pointهای resource محور در دسترس است:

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
