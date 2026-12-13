<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use TypeError;
use Zarbinco\LaravelVandar\DTO\SettlementCreateData;
use Zarbinco\LaravelVandar\Enums\LegacyReasonCode;
use Zarbinco\LaravelVandar\Enums\ReasonCode;

final class SettlementCreateDataTest extends TestCase
{
    public function test_existing_positional_arguments_keep_reserved_field_precedence(): void
    {
        $data = new SettlementCreateData('test-iban', '100000', 'test-track-id', [
            'iban' => 'different-iban',
            'amount' => 1,
            'track_id' => 'different-track-id',
            'reason_code' => ' ۱۸ ',
            'description' => 'settlement description',
        ]);

        $this->assertSame([
            'iban' => 'test-iban',
            'amount' => '100000',
            'reason_code' => ' ۱۸ ',
            'description' => 'settlement description',
            'track_id' => 'test-track-id',
        ], $data->toArray());
    }

    public function test_existing_named_arguments_can_still_produce_the_original_minimal_payload(): void
    {
        $data = new SettlementCreateData(amount: 100000, iban: 'test-iban');

        $this->assertSame(['iban' => 'test-iban', 'amount' => 100000], $data->toArray());
    }

    public function test_dto_serialized_without_the_reason_code_property_can_still_be_used(): void
    {
        $class = new ReflectionClass(SettlementCreateData::class);
        $data = $class->newInstanceWithoutConstructor();
        $class->getProperty('iban')->setValue($data, 'test-iban');
        $class->getProperty('amount')->setValue($data, 100000);
        $class->getProperty('trackId')->setValue($data, null);
        $class->getProperty('additional')->setValue($data, ['reason_code' => '18']);

        $restored = unserialize(serialize($data), ['allowed_classes' => [SettlementCreateData::class]]);

        $this->assertInstanceOf(SettlementCreateData::class, $restored);
        $this->assertSame([
            'iban' => 'test-iban',
            'amount' => 100000,
            'reason_code' => '18',
        ], $restored->toArray());
    }

    public function test_all_current_enum_cases_and_strings_serialize_as_backed_values(): void
    {
        foreach (ReasonCode::cases() as $code) {
            $expected = ['iban' => 'test-iban', 'amount' => 100000, 'reason_code' => $code->value];
            $enumData = new SettlementCreateData('test-iban', 100000, reasonCode: $code);
            $stringData = new SettlementCreateData('test-iban', 100000, reasonCode: $code->value);

            $this->assertSame($expected, $enumData->toArray());
            $this->assertSame($expected, $stringData->toArray());
        }
    }

    public function test_additional_reason_is_preserved_if_the_explicit_reason_is_null(): void
    {
        foreach (['GDDS', ' ۱۸ ', 'ZZZZ', null] as $reason) {
            $data = new SettlementCreateData(
                iban: 'test-iban',
                amount: 100000,
                additional: ['reason_code' => $reason, 'metadata' => false],
                reasonCode: null,
            );

            $this->assertSame([
                'iban' => 'test-iban',
                'amount' => 100000,
                'reason_code' => $reason,
                'metadata' => false,
            ], $data->toArray());
        }
    }

    public function test_additional_reason_can_exactly_match_the_normalized_explicit_value(): void
    {
        $data = new SettlementCreateData(
            iban: 'test-iban',
            amount: 100000,
            additional: ['reason_code' => 'GDDS', 'metadata' => false],
            reasonCode: ' GDDS ',
        );

        $this->assertSame([
            'iban' => 'test-iban',
            'amount' => 100000,
            'reason_code' => 'GDDS',
            'metadata' => false,
        ], $data->toArray());
    }

    #[DataProvider('invalidExplicitReasons')]
    public function test_invalid_explicit_reason_is_rejected_at_serialization(string $reason): void
    {
        $data = new SettlementCreateData('test-iban', 100000, reasonCode: $reason);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('انتخاب علت واریزی معتبر الزامی است.');

        $data->toArray();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidExplicitReasons(): iterable
    {
        foreach (LegacyReasonCode::cases() as $case) {
            yield "legacy {$case->value}" => [$case->value];
        }

        yield 'legacy in Persian digits' => ['۱۸'];
        yield 'unknown' => ['ZZZZ'];
        yield 'lowercase' => ['gdds'];
        yield 'empty' => [''];
        yield 'whitespace' => ['   '];
    }

    public function test_legacy_enum_is_outside_the_explicit_parameter_type(): void
    {
        $class = new ReflectionClass(SettlementCreateData::class);

        $this->expectException(TypeError::class);

        $class->newInstanceArgs(['test-iban', 100000, null, [], LegacyReasonCode::CODE_01]);
    }

    #[DataProvider('conflictingAdditionalReasons')]
    public function test_conflicting_additional_reason_is_rejected_at_serialization(ReasonCode|string|null $reason): void
    {
        $data = new SettlementCreateData(
            iban: 'test-iban',
            amount: 100000,
            additional: ['reason_code' => $reason],
            reasonCode: ReasonCode::GDDS,
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The additional reason_code must match the explicit reasonCode.');

        $data->toArray();
    }

    /**
     * @return array<string, array{ReasonCode|string|null}>
     */
    public static function conflictingAdditionalReasons(): array
    {
        return [
            'different valid code' => ['POSA'],
            'value requiring normalization' => [' GDDS '],
            'enum object' => [ReasonCode::GDDS],
            'null' => [null],
        ];
    }
}
