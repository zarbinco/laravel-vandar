<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Support;

use InvalidArgumentException;
use Zarbinco\LaravelVandar\Enums\LegacyReasonCode;
use Zarbinco\LaravelVandar\Enums\ReasonCode;

final class ReasonCodes
{
    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_map(static fn (ReasonCode $case): string => $case->value, ReasonCode::cases());
    }

    /**
     * @return list<string>
     */
    public static function legacyCodes(): array
    {
        return array_map(static fn (LegacyReasonCode $case): string => $case->value, LegacyReasonCode::cases());
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public static function options(string $locale = 'fa'): array
    {
        return self::optionsFor(ReasonCode::cases(), $locale);
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public static function legacyOptions(string $locale = 'fa'): array
    {
        return self::optionsFor(LegacyReasonCode::cases(), $locale);
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public static function all(string $locale = 'fa'): array
    {
        return self::optionsFor([...ReasonCode::cases(), ...LegacyReasonCode::cases()], $locale);
    }

    public static function normalize(mixed $value): ?string
    {
        if ($value instanceof ReasonCode || $value instanceof LegacyReasonCode) {
            return $value->value;
        }

        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return null;
        }

        $value = (string) $value;
        $value = preg_replace('/^\s+|\s+$/u', '', $value) ?? trim($value);

        if ($value === '') {
            return null;
        }

        $value = strtr($value, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);

        return preg_match('/^[0-9]\z/', $value) === 1 ? '0'.$value : $value;
    }

    public static function isValid(mixed $value): bool
    {
        return self::find($value) instanceof ReasonCode;
    }

    public static function isLegacy(mixed $value): bool
    {
        return self::find($value) instanceof LegacyReasonCode;
    }

    public static function isKnown(mixed $value): bool
    {
        return self::find($value) !== null;
    }

    /**
     * @phpstan-return ($value is ReasonCode|LegacyReasonCode ? string : ?string)
     */
    public static function title(mixed $value, string $locale = 'fa'): ?string
    {
        $case = self::find($value);

        return $case === null ? null : self::labels($locale)[$case->name];
    }

    /**
     * @throws InvalidArgumentException
     */
    public static function require(mixed $value): string
    {
        $case = self::find($value);

        if (! $case instanceof ReasonCode) {
            throw new InvalidArgumentException('انتخاب علت واریزی معتبر الزامی است.');
        }

        return $case->value;
    }

    /**
     * @return list<string>
     */
    public static function rules(): array
    {
        return ['required', 'string', 'in:'.implode(',', self::codes())];
    }

    private static function find(mixed $value): ReasonCode|LegacyReasonCode|null
    {
        if ($value instanceof ReasonCode || $value instanceof LegacyReasonCode) {
            return $value;
        }

        $code = self::normalize($value);

        return $code === null ? null : (ReasonCode::tryFrom($code) ?? LegacyReasonCode::tryFrom($code));
    }

    /**
     * @param  list<ReasonCode|LegacyReasonCode>  $cases
     * @return list<array{code: string, name: string}>
     */
    private static function optionsFor(array $cases, string $locale): array
    {
        $labels = self::labels($locale);

        return array_map(static fn (ReasonCode|LegacyReasonCode $case): array => [
            'code' => $case->value,
            'name' => $labels[$case->name],
        ], $cases);
    }

    /**
     * @return array<string, string>
     */
    private static function labels(string $locale): array
    {
        $locale = $locale === 'en' ? 'en' : 'fa';

        /** @var array<string, string> $labels */
        $labels = require dirname(__DIR__, 2).'/lang/'.$locale.'/reason_codes.php';

        return $labels;
    }
}
