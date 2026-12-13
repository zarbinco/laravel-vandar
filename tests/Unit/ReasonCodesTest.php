<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Zarbinco\LaravelVandar\Enums\LegacyReasonCode;
use Zarbinco\LaravelVandar\Enums\ReasonCode;
use Zarbinco\LaravelVandar\Support\ReasonCodes;

final class ReasonCodesTest extends TestCase
{
    private const CURRENT_LABELS = [
        'REPM' => 'خرید اموال غیرمنقول',
        'RENT' => 'اجاره اموال غیرمنقول',
        'DEIP' => 'ودیعه پرداختی بابت اجاره اموال غیرمنقول',
        'MOPP' => 'خرید اموال منقول',
        'LEAS' => 'اجاره اموال منقول',
        'DEMP' => 'ودیعه پرداختی بابت اجاره اموال منقول',
        'BULL' => 'معاملات فلزات گران‌بها و گوهرسنگ‌ها',
        'GDDS' => 'خرید کالا و خدمات',
        'FXAP' => 'خرید و فروش ارز',
        'CRYP' => 'پرداخت تعهدات کارگزار رمزپول مجاز',
        'INVF' => 'سرمایه‌گذاری نزد نهاد مالی مجاز',
        'INVR' => 'بازپرداخت اصل سرمایه نهاد مالی مجاز',
        'INVI' => 'بازپرداخت سود سرمایه نهاد مالی مجاز',
        'PRIN' => 'سرمایه‌گذاری نزد سرمایه‌پذیر (به جز نهاد مالی مجاز)',
        'PRIR' => 'بازپرداخت اصل سرمایه نزد سرمایه‌پذیر (به جز نهاد مالی مجاز)',
        'PRII' => 'بازپرداخت سود سرمایه نزد سرمایه‌پذیر (به جز نهاد مالی مجاز)',
        'POSA' => 'حقوق و جبران خدمت (نظیر مزایا و پاداش)',
        'RTAP' => 'امور بازنشستگی',
        'IHRP' => 'پرداخت حق بیمه',
        'INSR' => 'بازپرداخت تعهدات شرکت بیمه',
        'CDAP' => 'عوارض',
        'TCAP' => 'مالیات',
        'GEAC' => 'سایر پرداخت‌های دولتی',
        'QFCL' => 'صندوق قرض‌الحسنه',
        'QFCR' => 'بازپرداخت تعهدات صندوق قرض‌الحسنه',
        'LRPA' => 'بانک/مؤسسه اعتباری غیر بانکی',
        'CPAC' => 'خیریه',
        'NGOP' => 'نهاد عمومی و غیردولتی',
        'LMAP' => 'انتقال به حساب خود (حساب مبدأ و مقصد متعلق به یک شخص باشد)',
        'FAML' => 'پرداخت به اعضای خانوار خود',
        'LOAN' => 'پرداخت قرض',
        'LOAR' => 'عودت (برگشت) قرض',
        'ALMY' => 'مهریه',
        'INHE' => 'ارث',
        'COMP' => 'دیه و جبران خسارت',
        'RELF' => 'وجوهات شرعی',
        'LIQP' => 'تأمین نقدینگی',
        'LIQR' => 'عودت (برگشت) نقدینگی',
        'IMPR' => 'شارژ حساب تنخواه‌گردان',
        'COLD' => 'وثیقه نقدی',
        'COLR' => 'عودت (برگشت) وثیقه نقدی',
    ];

    private const LEGACY_LABELS = [
        '01' => 'واریز حقوق',
        '02' => 'امور بیمه خدمات',
        '03' => 'امور درمانی',
        '04' => 'امور سرمایه گذاری و بورس',
        '05' => 'امور ارزی در چارچوب ضوابط و مقررات',
        '06' => 'پرداخت قرض و تادیه دیون',
        '07' => 'امور بازنشستگی',
        '08' => 'معاملات اموال منقول',
        '09' => 'معاملات اموال غیر منقول',
        '10' => 'مدیریت نقدینگی',
        '11' => 'عوارض گمرکی',
        '12' => 'تسویه مالیاتی',
        '13' => 'سایر خدمات دولتی',
        '14' => 'تسهیلات و تعهدات',
        '15' => 'تودیع وثیقه',
        '16' => 'هزینه عمومی و امور روزمره',
        '17' => 'کمک‌های خیریه',
        '18' => 'خرید کالا',
        '19' => 'خرید خدمات',
    ];

    public function test_catalog_preserves_codes_order_and_persian_labels(): void
    {
        $current = ReasonCodes::codes();
        $legacy = ReasonCodes::legacyCodes();

        $this->assertCount(41, $current);
        $this->assertCount(19, $legacy);
        $this->assertCount(60, ReasonCodes::all());
        $this->assertSame(array_keys(self::CURRENT_LABELS), $current);
        $this->assertSame(array_map('strval', array_keys(self::LEGACY_LABELS)), $legacy);
        $this->assertSame($current, array_unique($current));
        $this->assertSame($legacy, array_unique($legacy));

        $currentOptions = self::expectedOptions(self::CURRENT_LABELS);
        $legacyOptions = self::expectedOptions(self::LEGACY_LABELS);

        $this->assertSame($currentOptions, ReasonCodes::options());
        $this->assertSame($legacyOptions, ReasonCodes::legacyOptions());
        $this->assertSame([...$currentOptions, ...$legacyOptions], ReasonCodes::all());
    }

    public function test_every_enum_case_has_a_non_empty_label_in_each_locale(): void
    {
        $cases = [...ReasonCode::cases(), ...LegacyReasonCode::cases()];
        $expectedKeys = array_map(static fn (ReasonCode|LegacyReasonCode $case): string => $case->name, $cases);

        foreach (['fa', 'en'] as $locale) {
            $labels = require dirname(__DIR__, 2)."/lang/{$locale}/reason_codes.php";

            $this->assertIsArray($labels);
            $this->assertEqualsCanonicalizing($expectedKeys, array_keys($labels));

            $expectedOptions = [];

            foreach ($cases as $case) {
                $label = $labels[$case->name];
                $this->assertIsString($label);
                $this->assertNotSame('', trim($label), "{$locale} label for {$case->value}");
                $this->assertSame($label, $case->title($locale));
                $this->assertSame($label, ReasonCodes::title($case, locale: $locale));

                $expectedOptions[] = ['code' => $case->value, 'name' => $label];
            }

            $this->assertSame($expectedOptions, ReasonCodes::all($locale));
        }
    }

    public function test_persian_is_the_default_and_the_fallback_locale(): void
    {
        $this->assertSame('خرید کالا و خدمات', ReasonCodes::title('GDDS'));
        $this->assertSame('خرید کالا و خدمات', ReasonCode::GDDS->title());
        $this->assertSame('واریز حقوق', LegacyReasonCode::CODE_01->title());
        $this->assertSame('Purchase of goods and services', ReasonCodes::title('GDDS', locale: 'en'));
        $this->assertSame('Purchase of goods and services', ReasonCode::GDDS->title('en'));
        $this->assertSame(ReasonCodes::title('18'), ReasonCodes::title('18', locale: 'de'));
        $this->assertSame(ReasonCodes::options('fa'), ReasonCodes::options('de'));
        $this->assertSame(ReasonCodes::legacyOptions('fa'), ReasonCodes::legacyOptions('de'));
        $this->assertSame(ReasonCodes::all('fa'), ReasonCodes::all('de'));
    }

    #[DataProvider('normalizationInputs')]
    public function test_normalizes_reason_code_input(mixed $value, ?string $expected): void
    {
        $this->assertSame($expected, ReasonCodes::normalize($value));
    }

    /**
     * @return array<string, array{mixed, string|null}>
     */
    public static function normalizationInputs(): array
    {
        return [
            'current code' => ['GDDS', 'GDDS'],
            'surrounding whitespace' => [" \tGDDS\n", 'GDDS'],
            'Persian digits' => ['۱۸', '18'],
            'Persian digits with leading zero' => ['۰۱', '01'],
            'Arabic digit' => ['١', '01'],
            'single digit' => ['1', '01'],
            'two digits' => ['19', '19'],
            'integer' => [1, '01'],
            'float' => [1.0, '01'],
            'current enum' => [ReasonCode::GDDS, 'GDDS'],
            'legacy enum' => [LegacyReasonCode::CODE_01, '01'],
            'lowercase' => ['gdds', 'gdds'],
            'unknown code' => [' ZZZZ ', 'ZZZZ'],
            'unknown numeric code' => ['99', '99'],
            'null' => [null, null],
            'empty' => ['', null],
            'whitespace only' => [" \t\n", null],
            'false' => [false, null],
            'true' => [true, null],
            'array' => [['GDDS'], null],
            'object' => [new stdClass, null],
        ];
    }

    public function test_checks_which_codes_are_current_legacy_or_known(): void
    {
        foreach (ReasonCodes::codes() as $code) {
            $this->assertTrue(ReasonCodes::isValid($code), $code);
            $this->assertFalse(ReasonCodes::isLegacy($code), $code);
            $this->assertTrue(ReasonCodes::isKnown($code), $code);
        }

        foreach (ReasonCodes::legacyCodes() as $code) {
            $this->assertFalse(ReasonCodes::isValid($code), $code);
            $this->assertTrue(ReasonCodes::isLegacy($code), $code);
            $this->assertTrue(ReasonCodes::isKnown($code), $code);
        }

        foreach (['ZZZZ', 'gdds', '99', '', null] as $input) {
            $this->assertFalse(ReasonCodes::isValid($input));
            $this->assertFalse(ReasonCodes::isLegacy($input));
            $this->assertFalse(ReasonCodes::isKnown($input));
            $this->assertNull(ReasonCodes::title($input));
        }

        $this->assertTrue(ReasonCodes::isValid(ReasonCode::GDDS));
        $this->assertTrue(ReasonCodes::isLegacy(LegacyReasonCode::CODE_01));
        $this->assertTrue(ReasonCodes::isLegacy(1));
        $this->assertTrue(ReasonCodes::isKnown('۱۸'));
        $this->assertFalse(ReasonCodes::isValid('۱۸'));
    }

    public function test_looks_up_historical_labels_without_converting_the_codes(): void
    {
        foreach (self::expectedOptions(self::LEGACY_LABELS) as ['code' => $code, 'name' => $label]) {
            $this->assertSame($code, ReasonCodes::normalize($code));
            $this->assertSame($label, ReasonCodes::title($code));
            $this->assertSame($label, ReasonCodes::title((int) $code));
        }

        $this->assertSame('خرید کالا', ReasonCodes::title('۱۸'));
        $this->assertSame('خرید خدمات', ReasonCodes::title('١٩'));
    }

    public function test_require_returns_normalized_current_codes(): void
    {
        $this->assertSame('GDDS', ReasonCodes::require('GDDS'));
        $this->assertSame('POSA', ReasonCodes::require(' POSA '));
        $this->assertSame('GDDS', ReasonCodes::require(ReasonCode::GDDS));
    }

    #[DataProvider('invalidCurrentInputs')]
    public function test_require_rejects_non_current_codes(mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/\Aانتخاب علت واریزی معتبر الزامی است\.\z/u');

        ReasonCodes::require($value);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidCurrentInputs(): array
    {
        return [
            'legacy' => ['18'],
            'localized legacy' => ['۱۸'],
            'legacy enum' => [LegacyReasonCode::CODE_01],
            'unknown' => ['ZZZZ'],
            'lowercase' => ['gdds'],
            'null' => [null],
            'empty' => [''],
        ];
    }

    /**
     * @param  array<array-key, string>  $labels
     * @return list<array{code: string, name: string}>
     */
    private static function expectedOptions(array $labels): array
    {
        $options = [];

        foreach ($labels as $code => $name) {
            $options[] = ['code' => (string) $code, 'name' => $name];
        }

        return $options;
    }
}
