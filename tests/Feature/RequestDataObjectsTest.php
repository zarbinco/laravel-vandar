<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use ReflectionMethod;
use Zarbinco\LaravelVandar\Contracts\VandarRequestData;
use Zarbinco\LaravelVandar\DTO\IpgSendData;
use Zarbinco\LaravelVandar\DTO\RefundCreateData;
use Zarbinco\LaravelVandar\DTO\SettlementCreateData;
use Zarbinco\LaravelVandar\DTO\VandarResponse;
use Zarbinco\LaravelVandar\Facades\Vandar;
use Zarbinco\LaravelVandar\Resources\IpgResource;
use Zarbinco\LaravelVandar\Resources\RefundResource;
use Zarbinco\LaravelVandar\Resources\SettlementResource;
use Zarbinco\LaravelVandar\Tests\TestCase;

final class RequestDataObjectsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('vandar.business', 'test-business');
        config()->set('vandar.ipg.api_key', 'fake-ipg-api-key');
        config()->set('vandar.ipg.callback_url', 'fake-config-callback-url');
        config()->set('vandar.tokens.access_token', 'fake-access-token');
        config()->set('vandar.tokens.refresh_token', 'fake-refresh-token');
    }

    public function test_ipg_send_data_serializes_known_fields_and_additional_values(): void
    {
        $data = new IpgSendData(
            amount: 0,
            callbackUrl: '',
            factorNumber: 'fake-factor-number',
            description: null,
            additional: [
                'amount' => 999,
                'callback_url' => 'conflicting-callback',
                'metadata' => false,
                'retry_count' => 0,
                'empty_note' => '',
            ],
        );

        $this->assertInstanceOf(VandarRequestData::class, $data);
        $this->assertSame([
            'amount' => 0,
            'callback_url' => '',
            'metadata' => false,
            'retry_count' => 0,
            'empty_note' => '',
            'factorNumber' => 'fake-factor-number',
        ], $data->toArray());
    }

    public function test_settlement_create_data_serializes_known_fields_and_additional_values(): void
    {
        $data = new SettlementCreateData(
            iban: '',
            amount: 0,
            trackId: null,
            additional: [
                'iban' => 'conflicting-iban',
                'amount' => 500,
                'send_sms' => false,
                'priority' => 0,
                'empty_note' => '',
            ],
        );

        $this->assertInstanceOf(VandarRequestData::class, $data);
        $this->assertSame([
            'iban' => '',
            'amount' => 0,
            'send_sms' => false,
            'priority' => 0,
            'empty_note' => '',
        ], $data->toArray());
    }

    public function test_refund_create_data_serializes_known_fields_and_additional_values(): void
    {
        $data = new RefundCreateData(
            amount: 0,
            trackId: '',
            additional: [
                'amount' => 500,
                'track_id' => 'conflicting-track-id',
                'notify' => false,
                'retry_count' => 0,
                'empty_note' => '',
            ],
        );

        $this->assertInstanceOf(VandarRequestData::class, $data);
        $this->assertSame([
            'amount' => 0,
            'track_id' => '',
            'notify' => false,
            'retry_count' => 0,
            'empty_note' => '',
        ], $data->toArray());
    }

    public function test_ipg_send_data_removes_nullable_reserved_key_collisions_from_additional_values(): void
    {
        $data = new IpgSendData(
            amount: 100000,
            callbackUrl: null,
            factorNumber: null,
            description: null,
            additional: [
                'callback_url' => 'conflicting-callback',
                'factorNumber' => 'conflicting-factor',
                'description' => 'conflicting-description',
                'custom_field' => 'kept',
            ],
        );

        $this->assertSame([
            'amount' => 100000,
            'custom_field' => 'kept',
        ], $data->toArray());
    }

    public function test_settlement_create_data_removes_nullable_reserved_key_collisions_from_additional_values(): void
    {
        $data = new SettlementCreateData(
            iban: 'fake-iban',
            amount: 100000,
            trackId: null,
            additional: [
                'track_id' => 'conflicting-track-id',
                'custom_field' => 'kept',
            ],
        );

        $this->assertSame([
            'iban' => 'fake-iban',
            'amount' => 100000,
            'custom_field' => 'kept',
        ], $data->toArray());
    }

    public function test_refund_create_data_removes_nullable_reserved_key_collisions_from_additional_values(): void
    {
        $data = new RefundCreateData(
            amount: null,
            trackId: null,
            additional: [
                'amount' => 100000,
                'track_id' => 'conflicting-track-id',
                'custom_field' => 'kept',
            ],
        );

        $this->assertSame([
            'custom_field' => 'kept',
        ], $data->toArray());
    }

    public function test_ipg_send_data_delegates_to_existing_array_method(): void
    {
        Http::fake(['https://ipg.vandar.io/*' => Http::response(['token' => 'fake-payment-token'], 200)]);

        $response = Vandar::ipg()->sendData(new IpgSendData(
            amount: 100000,
            callbackUrl: 'fake-callback-url',
            factorNumber: 'fake-factor-number',
            description: 'Fake payment description',
            additional: ['custom_field' => 'fake-custom-value'],
        ));

        $this->assertInstanceOf(VandarResponse::class, $response);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://ipg.vandar.io/api/v4/send'
            && ! $request->hasHeader('Authorization')
            && $request['amount'] === 100000
            && $request['callback_url'] === 'fake-callback-url'
            && $request['factorNumber'] === 'fake-factor-number'
            && $request['description'] === 'Fake payment description'
            && $request['custom_field'] === 'fake-custom-value'
            && $request['api_key'] === 'fake-ipg-api-key');
    }

    public function test_settlement_create_data_delegates_to_existing_array_method_and_alias(): void
    {
        Http::fake(['https://api.vandar.io/*' => Http::response(['ok' => true], 200)]);

        $data = new SettlementCreateData(
            iban: 'fake-iban',
            amount: 100000,
            trackId: 'fake-track-id',
            additional: ['custom_field' => 'fake-custom-value'],
        );

        $response = Vandar::settlements()->createData($data);
        Vandar::settlements()->storeData($data, business: 'explicit-business');

        $this->assertInstanceOf(VandarResponse::class, $response);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.vandar.io/v3/business/test-business/settlement/store'
            && $request->hasHeader('Authorization', 'Bearer fake-access-token')
            && $request['iban'] === 'fake-iban'
            && $request['amount'] === 100000
            && $request['track_id'] === 'fake-track-id'
            && $request['custom_field'] === 'fake-custom-value');
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.vandar.io/v3/business/explicit-business/settlement/store');
    }

    public function test_refund_create_data_delegates_to_existing_array_method_and_alias(): void
    {
        Http::fake(['https://api.vandar.io/*' => Http::response(['ok' => true], 200)]);

        $data = new RefundCreateData(
            amount: 100000,
            trackId: 'fake-track-id',
            additional: ['custom_field' => 'fake-custom-value'],
        );

        $response = Vandar::refunds()->createData('fake-transaction-id', $data);
        Vandar::refunds()->transactionData('fake-transaction-id', $data, business: 'explicit-business');

        $this->assertInstanceOf(VandarResponse::class, $response);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.vandar.io/v3/business/test-business/transaction/fake-transaction-id/refund'
            && $request->hasHeader('Authorization', 'Bearer fake-access-token')
            && $request['amount'] === 100000
            && $request['track_id'] === 'fake-track-id'
            && $request['custom_field'] === 'fake-custom-value');
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.vandar.io/v3/business/explicit-business/transaction/fake-transaction-id/refund');
    }

    public function test_existing_array_methods_and_aliases_keep_original_signatures_and_behavior(): void
    {
        $this->assertSame('array', (string) (new ReflectionMethod(IpgResource::class, 'send'))->getParameters()[0]->getType());
        $this->assertSame('array', (string) (new ReflectionMethod(SettlementResource::class, 'create'))->getParameters()[0]->getType());
        $this->assertSame('array', (string) (new ReflectionMethod(SettlementResource::class, 'store'))->getParameters()[0]->getType());
        $this->assertSame('array', (string) (new ReflectionMethod(RefundResource::class, 'create'))->getParameters()[1]->getType());
        $this->assertSame('array', (string) (new ReflectionMethod(RefundResource::class, 'transaction'))->getParameters()[1]->getType());

        Http::fake([
            'https://ipg.vandar.io/*' => Http::response(['token' => 'fake-payment-token'], 200),
            'https://api.vandar.io/*' => Http::response(['ok' => true], 200),
        ]);

        $this->assertInstanceOf(VandarResponse::class, Vandar::ipg()->send(['amount' => 100000]));
        $this->assertInstanceOf(VandarResponse::class, Vandar::settlements()->store([
            'iban' => 'fake-iban',
            'amount' => 100000,
        ]));
        $this->assertInstanceOf(VandarResponse::class, Vandar::refunds()->transaction('fake-transaction-id', [
            'amount' => 100000,
        ]));
    }
}
