<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Zarbinco\LaravelVandar\Enums\ReasonCode;
use Zarbinco\LaravelVandar\Facades\Vandar;
use Zarbinco\LaravelVandar\Support\ReasonCodes;
use Zarbinco\LaravelVandar\Tests\TestCase;

final class ReasonCodeValidationTest extends TestCase
{
    public function test_laravel_rules_accept_current_codes_and_reject_all_legacy_codes(): void
    {
        $rules = ['reason_code' => ReasonCodes::rules()];

        foreach (ReasonCodes::codes() as $code) {
            $this->assertTrue(Validator::make(['reason_code' => $code], $rules)->passes(), $code);
        }

        foreach (ReasonCodes::legacyCodes() as $code) {
            $this->assertTrue(Validator::make(['reason_code' => $code], $rules)->fails(), $code);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidInputs')]
    public function test_laravel_rules_require_an_exact_current_code_string(array $input): void
    {
        $validator = Validator::make($input, ['reason_code' => ReasonCodes::rules()]);

        $this->assertTrue($validator->fails());
        $this->assertTrue($validator->errors()->has('reason_code'));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidInputs(): array
    {
        return [
            'missing' => [[]],
            'null' => [['reason_code' => null]],
            'empty' => [['reason_code' => '']],
            'unknown' => [['reason_code' => 'ZZZZ']],
            'lowercase' => [['reason_code' => 'gdds']],
            'localized legacy' => [['reason_code' => '۱۸']],
            'integer' => [['reason_code' => 1]],
            'array' => [['reason_code' => ['GDDS']]],
        ];
    }

    public function test_laravel_rules_do_not_normalize_input(): void
    {
        $input = ['reason_code' => ' GDDS '];
        $rules = ['reason_code' => ReasonCodes::rules()];

        $this->assertTrue(Validator::make($input, $rules)->fails());

        $input['reason_code'] = ReasonCodes::normalize($input['reason_code']);
        $this->assertSame(['reason_code' => 'GDDS'], Validator::make($input, $rules)->validate());
    }

    public function test_laravel_application_locale_does_not_change_default_labels(): void
    {
        $this->app->setLocale('en');
        $this->assertSame('خرید کالا و خدمات', ReasonCodes::title('GDDS'));

        $this->app->setLocale('de');
        $this->assertSame('خرید کالا و خدمات', ReasonCodes::title('GDDS'));
        $this->assertSame('واریز حقوق', ReasonCodes::title('01'));
        $this->assertSame(['code' => 'REPM', 'name' => 'خرید اموال غیرمنقول'], ReasonCodes::options()[0]);
        $this->assertSame('Purchase of goods and services', ReasonCodes::title('GDDS', locale: 'en'));
    }

    /**
     * @param  array{reason_code?: string}  $reason
     */
    #[DataProvider('settlementReasons')]
    public function test_settlement_requests_send_the_supplied_payload(array $reason): void
    {
        config()->set('vandar.business', 'test-business');
        config()->set('vandar.tokens.access_token', 'fake-access-token');
        Http::fake(['https://api.vandar.io/*' => Http::response(['ok' => true], 200)]);

        $payload = ['iban' => 'fake-iban', 'amount' => 100000, ...$reason];
        Vandar::settlements()->create($payload);

        Http::assertSent(static fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.vandar.io/v3/business/test-business/settlement/store'
            && $request->data() === $payload);
    }

    /**
     * @return array<string, array{array{reason_code?: string}}>
     */
    public static function settlementReasons(): array
    {
        return [
            'omitted reason code' => [[]],
            'backed enum value' => [['reason_code' => ReasonCode::GDDS->value]],
            'unmodified legacy input' => [['reason_code' => ' ۱۸ ']],
        ];
    }
}
