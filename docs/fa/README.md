# مستندات Laravel Vandar SDK

[README فارسی مخزن](../../README.fa.md) | [English](../en/README.md)

`zarbinco/laravel-vandar` یک SDK ساختاریافته برای اتصال اپلیکیشن‌های Laravel به APIهای وندار است که توسط **شرکت توسعه فناوری اطلاعات زربین** طراحی، توسعه و نگهداری می‌شود.

- وب‌سایت شرکت: https://zarbinco.com
- مخزن پروژه: https://github.com/zarbinco/laravel-vandar

این SDK به اپلیکیشن‌های Laravel کمک می‌کند requestهای وندار را ارسال کنند، response ساختاریافته بگیرند، Access Token و Refresh Token را مدیریت کنند، لاگ‌های پکیج را redact کنند و integrationها را به‌صورت آفلاین تست کنند. مرز پروژه روشن است: رکوردهای پرداخت، تصمیم نهایی callback، ledger کیف پول، reconciliation، authorization، idempotency در سطح کسب‌وکار و سیاست لاگ متعلق به اپلیکیشن مصرف‌کننده است.

## از کجا شروع کنم؟

- [راهنمای نصب و استفاده](usage.md)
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
