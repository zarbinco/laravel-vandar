# مستندات Laravel Vandar SDK

[README فارسی مخزن](../../README.fa.md) | [English](../en/README.md)

`zarbinco/laravel-vandar` یک SDK ساختاریافته برای اتصال اپلیکیشن‌های Laravel به APIهای وندار است که توسط **شرکت توسعه فناوری اطلاعات زربین** طراحی، توسعه و نگهداری می‌شود.

- وب‌سایت شرکت: https://zarbinco.com
- مخزن پروژه: https://github.com/zarbinco/laravel-vandar

این SDK به اپلیکیشن‌های Laravel کمک می‌کند requestهای وندار را ارسال کنند، response ساختاریافته بگیرند، Access Token و Refresh Token را مدیریت کنند، لاگ‌های پکیج را redact کنند و integrationها را به‌صورت آفلاین تست کنند. مرز پروژه روشن است: رکوردهای پرداخت، تصمیم نهایی callback، ledger کیف پول، reconciliation، authorization، idempotency در سطح کسب‌وکار و سیاست لاگ متعلق به اپلیکیشن مصرف‌کننده است.

## سازگاری

| Laravel | Testbench استفاده‌شده در CI پکیج | PHP پشتیبانی‌شده |
| ------- | -------------------------------------: | ---------------- |
| 12      |                                    10 | 8.2–8.5          |
| 13      |                                    11 | 8.3–8.5          |

Laravel 12 حداقل نسخه‌ی Laravel پشتیبانی‌شده است. پشتیبانی Laravel 11 عمدا حذف شده است و این تغییر برای minor release بعدی، یعنی `v0.5.0`، مستند می‌شود. برای نصب آزاد این release line، Laravel 12 یا Laravel 13 لازم است.

Testbench فقط dependency توسعه است. اپلیکیشن‌ها Testbench را به‌عنوان package runtime نصب نمی‌کنند و Composer بر اساس نسخه‌ی PHP و Laravel اپلیکیشن، packageهای framework سازگار را انتخاب می‌کند.

Laravel 13 به PHP 8.3 یا جدیدتر نیاز دارد و روی PHP 8.2 نصب نمی‌شود. مصرف‌کننده‌های Laravel 12 می‌توانند از PHP 8.2 استفاده کنند.

اپلیکیشن‌های Laravel 11 باید تا زمان upgrade به Laravel 12 یا Laravel 13 روی آخرین release سازگار با Laravel 11 بمانند؛ برای نمونه `composer require zarbinco/laravel-vandar:^0.4`. نصب‌های فعلی Laravel 11 فقط به‌خاطر وجود release جدید ناگهان fail نمی‌شوند، اما update آزاد بعدی Composer نباید این release ناسازگار را نصب کند.

## از کجا شروع کنم؟

- [راهنمای نصب و استفاده](usage.md)
- [سیاست سازگاری نسخه‌ها](backward-compatibility.md)
- [نکات امنیتی](security.md)
- [تست کردن با fakeها](testing.md)
- [جدول endpointهای پشتیبانی‌شده](endpoint-support.md)
- [نمونه‌ی integration پرداخت در Laravel](laravel-payment-integration.md)
- [چک‌لیست production](production-checklist.md)
- [چک‌لیست release](release-checklist.md)
- [Roadmap](roadmap.md)

## چند نکته‌ی مهم

- package logging به‌صورت پیش‌فرض خاموش است.
- redaction بهتر شده، اما همچنان defensive best effort است.
- response خام و حساس API را در production مستقیم لاگ نکنید.
- `VANDAR_AUTO_REFRESH=false` مقدار پیش‌فرض است و auto-refresh فقط وقتی فعال می‌شود که خودتان روشنش کنید.
- auto-refresh هر API request ناموفق را دوباره retry نمی‌کند.
- `VANDAR_FAIL_FAST_WITHOUT_TOKEN=false` رفتار قبلی request بدون token را حفظ می‌کند مگر اینکه خودتان آن را فعال کنید.
- `VANDAR_WRAP_UNEXPECTED_EXCEPTIONS=true` رفتار قبلی wrapping exceptionهای غیرمنتظره را حفظ می‌کند.
- `VANDAR_RETRY_SAFE_REQUESTS_AFTER_UNAUTHORIZED=false` recovery بعد از `401` برای methodهای safe را opt-in نگه می‌دارد.
- برای production بهتر است از cache token store همراه با دستور زمان‌بندی‌شده‌ی `vandar:refresh-token` استفاده کنید، یا بعد از تست در اپلیکیشن خودتان auto-refresh را صریحا فعال کنید.
- `VANDAR_ACCESS_TOKEN_EXPIRES_AT` می‌تواند زمان واقعی انقضای access tokenهای config fallback را مشخص کند.
- `VANDAR_PERSIST_CONFIG_FALLBACK_TO_CACHE=false` یعنی persist کردن fallback tokenها در cache به‌صورت پیش‌فرض خاموش است.
- `VANDAR_IBAN_DELETE_ENDPOINT_STYLE=path` رفتار پیش‌فرض و سازگار با نسخه‌های قبلی است.
- حالت `VANDAR_IBAN_DELETE_ENDPOINT_STYLE=documented` اختیاری است و قبل از استفاده در production باید با API واقعی Vandar تست شود.

## مرز مسئولیت پکیج

این پکیج requestهای وندار را ارسال می‌کند و response وندار را برمی‌گرداند. پکیج route، controller، migration، model، جدول پرداخت، ledger کیف پول، jobهای reconciliation یا تصمیم نهایی paid-state ایجاد نمی‌کند.

## توسعه‌دهنده و نگهدارنده

**شرکت توسعه فناوری اطلاعات زربین**

- وب‌سایت: https://zarbinco.com
- گیت‌هاب: https://github.com/zarbinco
- مخزن پکیج: https://github.com/zarbinco/laravel-vandar

## توضیح درباره نام وندار

نام و علائم تجاری وندار متعلق به صاحبان قانونی آن است و استفاده از آن‌ها در این مخزن صرفاً برای معرفی APIها و سرویس‌های سازگار با این SDK انجام شده است.
