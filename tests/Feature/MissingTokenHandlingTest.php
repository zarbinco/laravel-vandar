<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Zarbinco\LaravelVandar\Exceptions\VandarTokenUnavailableException;
use Zarbinco\LaravelVandar\Http\VandarClient;
use Zarbinco\LaravelVandar\Tests\TestCase;

final class MissingTokenHandlingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config()->set('vandar.tokens.store', 'cache');
        config()->set('vandar.tokens.cache_key', 'vandar.missing-token-test.tokens');
        config()->set('vandar.tokens.access_token', null);
        config()->set('vandar.tokens.refresh_token', null);
        config()->set('vandar.tokens.auto_refresh', false);
        config()->set('vandar.tokens.fail_fast_without_token', false);
    }

    public function test_authenticated_request_without_token_still_sends_by_default(): void
    {
        Http::fake([
            'https://api.vandar.io/v2/manual*' => Http::response(['ok' => true], 200),
        ]);

        $response = $this->app->make(VandarClient::class)->get('api', '/v2/manual');

        $this->assertTrue($response->successful());
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.vandar.io/v2/manual'
            && ! $request->hasHeader('Authorization'));
    }

    public function test_fail_fast_without_token_stops_before_network_when_enabled(): void
    {
        config()->set('vandar.tokens.fail_fast_without_token', true);
        Http::fake([
            'https://api.vandar.io/v2/manual*' => Http::response(['ok' => true], 200),
        ]);

        try {
            $this->app->make(VandarClient::class)->get('api', '/v2/manual');
        } catch (VandarTokenUnavailableException $exception) {
            $this->assertSame(
                'An authenticated Vandar request was attempted, but no usable access token is available.',
                $exception->getMessage(),
            );
            Http::assertNothingSent();

            return;
        }

        $this->fail('Expected Vandar token unavailable exception was not thrown.');
    }

    public function test_unauthenticated_request_bypasses_fail_fast_without_token(): void
    {
        config()->set('vandar.tokens.fail_fast_without_token', true);
        Http::fake([
            'https://api.vandar.io/v2/manual*' => Http::response(['ok' => true], 200),
        ]);

        $response = $this->app->make(VandarClient::class)->get('api', '/v2/manual', auth: false);

        $this->assertTrue($response->successful());
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.vandar.io/v2/manual'
            && ! $request->hasHeader('Authorization'));
    }

    public function test_valid_token_still_sends_authorization_header_when_fail_fast_enabled(): void
    {
        config()->set('vandar.tokens.fail_fast_without_token', true);
        config()->set('vandar.tokens.access_token', 'fake-current-access-token');
        config()->set('vandar.tokens.refresh_token', 'fake-current-refresh-token');
        Http::fake([
            'https://api.vandar.io/v2/manual*' => Http::response(['ok' => true], 200),
        ]);

        $response = $this->app->make(VandarClient::class)->get('api', '/v2/manual');

        $this->assertTrue($response->successful());
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.vandar.io/v2/manual'
            && $request->hasHeader('Authorization', 'Bearer fake-current-access-token'));
    }
}
