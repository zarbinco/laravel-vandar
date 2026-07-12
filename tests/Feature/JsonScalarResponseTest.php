<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Tests\Feature;

use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Zarbinco\LaravelVandar\Exceptions\VandarAuthenticationException;
use Zarbinco\LaravelVandar\Http\VandarClient;
use Zarbinco\LaravelVandar\Tests\TestCase;

final class JsonScalarResponseTest extends TestCase
{
    /**
     * @param  array<array-key, mixed>  $expectedJson
     * @param  array<string, string>  $headers
     */
    #[DataProvider('jsonBodies')]
    public function test_decoded_json_api_handles_all_valid_json_shapes(
        string $body,
        mixed $expectedDecoded,
        array $expectedJson,
        bool $expectScalar,
        mixed $expectedScalar,
        bool $parseFailed,
        bool $hasDecodedJson,
        array $headers = ['Content-Type' => 'application/json'],
    ): void {
        Http::fake([
            'https://api.vandar.io/*' => Http::response($body, 200, $headers),
        ]);

        $response = $this->app->make(VandarClient::class)->get('api', '/v2/manual', auth: false);

        $this->assertSame($expectedJson, $response->json());
        $this->assertSame($hasDecodedJson, $response->hasDecodedJson());
        $this->assertSame($expectedDecoded, $response->decodedJson('fallback'));
        $this->assertSame($expectScalar ? $expectedScalar : 'fallback', $response->jsonScalar('fallback'));
        $this->assertSame($parseFailed, $response->jsonParseFailed());
    }

    /**
     * @return array<string, array{string, mixed, array<array-key, mixed>, bool, mixed, bool, bool, 7?: array<string, string>}>
     */
    public static function jsonBodies(): array
    {
        return [
            'object' => ['{"ok":true}', ['ok' => true], ['ok' => true], false, null, false, true],
            'array' => ['[1,2]', [1, 2], [1, 2], false, null, false, true],
            'string' => ['"ok"', 'ok', [], true, 'ok', false, true],
            'integer' => ['123', 123, [], true, 123, false, true],
            'float' => ['12.5', 12.5, [], true, 12.5, false, true],
            'true' => ['true', true, [], true, true, false, true],
            'false' => ['false', false, [], true, false, false, true],
            'null' => ['null', null, [], false, null, false, true],
            'invalid json' => ['{"ok":', 'fallback', [], false, null, true, false],
            'empty body' => ['', 'fallback', [], false, null, false, false],
            'json content type with charset' => ['"ok"', 'ok', [], true, 'ok', false, true, ['Content-Type' => 'application/json; charset=utf-8']],
            'valid scalar without content type' => ['"ok"', 'ok', [], true, 'ok', false, true, []],
        ];
    }

    public function test_to_array_shape_remains_unchanged_for_decoded_scalar_json(): void
    {
        Http::fake([
            'https://api.vandar.io/*' => Http::response('"ok"', 200, ['Content-Type' => 'application/json']),
        ]);

        $response = $this->app->make(VandarClient::class)->get('api', '/v2/manual', auth: false);

        $this->assertSame([
            'status',
            'json',
            'headers',
            'redacted_body',
            'json_parse_failed',
            'content_type',
        ], array_keys($response->toArray()));
        $this->assertSame([], $response->toArray()['json']);
        $this->assertFalse($response->toArray()['json_parse_failed']);
    }

    public function test_existing_object_helpers_and_throw_mapping_remain_unchanged(): void
    {
        Http::fake([
            'https://api.vandar.io/*' => Http::response([
                'message' => 'Unauthorized',
                'data' => ['id' => 123],
                'track_id' => 'fake-track-id',
            ], 401),
        ]);

        $response = $this->app->make(VandarClient::class)->get('api', '/v2/manual', auth: false);

        $this->assertSame('Unauthorized', $response->message());
        $this->assertSame(123, $response->data('id'));
        $this->assertSame('fake-track-id', $response->trackId());

        $this->expectException(VandarAuthenticationException::class);

        $response->throw();
    }
}
