<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Zarbinco\LaravelVandar\Exceptions\VandarRequestException;
use Zarbinco\LaravelVandar\Exceptions\VandarTokenRefreshException;
use Zarbinco\LaravelVandar\Facades\Vandar;
use Zarbinco\LaravelVandar\Http\VandarClient;
use Zarbinco\LaravelVandar\Tests\TestCase;

final class UnauthorizedRecoveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Cache::flush();
        config()->set('vandar.tokens.store', 'cache');
        config()->set('vandar.tokens.cache_key', 'vandar.unauthorized-recovery-test.tokens');
        config()->set('vandar.tokens.access_token', 'fake-current-access-token');
        config()->set('vandar.tokens.refresh_token', 'fake-current-refresh-token');
        config()->set('vandar.tokens.auto_refresh', false);
        config()->set('vandar.tokens.retry_safe_requests_after_unauthorized', false);
        config()->set('vandar.rate_limit.max_retry_after_seconds', 0);
    }

    public function test_safe_request_recovery_after_unauthorized_is_disabled_by_default(): void
    {
        $resourceRequests = [];
        $refreshCount = 0;

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => function () use (&$refreshCount) {
                $refreshCount++;

                return Http::response([
                    'access_token' => 'fake-refreshed-access-token',
                    'refresh_token' => 'fake-refreshed-refresh-token',
                ], 200);
            },
            'https://api.vandar.io/v2/manual*' => function (Request $request) use (&$resourceRequests) {
                $resourceRequests[] = $request;

                return Http::response(['message' => 'Unauthorized'], 401);
            },
        ]);

        $response = $this->app->make(VandarClient::class)->get('api', '/v2/manual');

        $this->assertSame(401, $response->status());
        $this->assertCount(1, $resourceRequests);
        $this->assertSame(0, $refreshCount);
    }

    public function test_enabled_safe_request_recovery_refreshes_and_replays_once_with_new_header(): void
    {
        config()->set('vandar.tokens.retry_safe_requests_after_unauthorized', true);
        $resourceRequests = [];
        $refreshCount = 0;

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => function (Request $request) use (&$refreshCount) {
                $refreshCount++;

                $this->assertFalse($request->hasHeader('Authorization'));
                $this->assertSame('fake-current-refresh-token', $request['refreshtoken']);

                return Http::response([
                    'token_type' => 'Bearer',
                    'access_token' => 'fake-refreshed-access-token',
                    'refresh_token' => 'fake-refreshed-refresh-token',
                    'expires_in' => 7200,
                ], 200);
            },
            'https://api.vandar.io/v2/manual*' => function (Request $request) use (&$resourceRequests) {
                $resourceRequests[] = $request;

                return count($resourceRequests) === 1
                    ? Http::response(['message' => 'Unauthorized'], 401)
                    : Http::response(['data' => ['ok' => true]], 200);
            },
        ]);

        $response = $this->app->make(VandarClient::class)->get('api', '/v2/manual');

        $this->assertTrue($response->successful());
        $this->assertSame(['ok' => true], $response->data());
        $this->assertSame(1, $refreshCount);
        $this->assertCount(2, $resourceRequests);
        $this->assertTrue($resourceRequests[0]->hasHeader('Authorization', 'Bearer fake-current-access-token'));
        $this->assertTrue($resourceRequests[1]->hasHeader('Authorization', 'Bearer fake-refreshed-access-token'));
    }

    public function test_overlapping_unauthorized_requests_share_one_refresh(): void
    {
        config()->set('vandar.tokens.retry_safe_requests_after_unauthorized', true);
        $client = $this->app->make(VandarClient::class);

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::sequence()->push([
                'access_token' => 'fake-refreshed-access-token',
                'refresh_token' => 'fake-refreshed-refresh-token',
                'expires_in' => 7200,
            ]),
            'https://api.vandar.io/v2/first' => function (Request $request) use ($client) {
                if ($request->hasHeader('Authorization', 'Bearer fake-refreshed-access-token')) {
                    return Http::response(['data' => ['ok' => true]]);
                }

                $this->assertTrue($request->hasHeader('Authorization', 'Bearer fake-current-access-token'));
                $this->assertTrue($client->get('api', '/v2/second')->successful());

                return Http::response(['message' => 'Unauthorized'], 401);
            },
            'https://api.vandar.io/v2/second' => fn (Request $request) => $request->hasHeader('Authorization', 'Bearer fake-refreshed-access-token')
                ? Http::response(['data' => ['ok' => true]])
                : Http::response(['message' => 'Unauthorized'], 401),
        ]);

        $response = $client->get('api', '/v2/first');

        $this->assertTrue($response->successful());
        Http::assertSentCount(5);
        $this->assertCount(1, Http::recorded(static fn (Request $request): bool => str_ends_with($request->url(), '/v3/refreshtoken')));
        $this->assertCount(2, Http::recorded(static fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer fake-refreshed-access-token')));
    }

    public function test_unauthorized_recovery_precedes_generic_http_retry(): void
    {
        config()->set('vandar.http.retry.enabled', true);
        config()->set('vandar.http.retry.times', 2);
        config()->set('vandar.http.retry.sleep_ms', 0);
        config()->set('vandar.tokens.retry_safe_requests_after_unauthorized', true);
        $resourceRequests = [];
        $refreshCount = 0;

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => function () use (&$refreshCount) {
                $refreshCount++;

                return Http::response([
                    'token_type' => 'Bearer',
                    'access_token' => 'fake-refreshed-access-token',
                    'refresh_token' => 'fake-refreshed-refresh-token',
                    'expires_in' => 7200,
                ], 200);
            },
            'https://api.vandar.io/v2/manual*' => function (Request $request) use (&$resourceRequests) {
                $resourceRequests[] = $request;

                return count($resourceRequests) === 1
                    ? Http::response(['message' => 'Unauthorized'], 401)
                    : Http::response(['data' => ['ok' => true]], 200);
            },
        ]);

        $response = $this->app->make(VandarClient::class)->get('api', '/v2/manual');

        $this->assertTrue($response->successful());
        $this->assertSame(['ok' => true], $response->data());
        $this->assertSame(1, $refreshCount);
        $this->assertCount(2, $resourceRequests);
        $this->assertTrue($resourceRequests[0]->hasHeader('Authorization', 'Bearer fake-current-access-token'));
        $this->assertTrue($resourceRequests[1]->hasHeader('Authorization', 'Bearer fake-refreshed-access-token'));
        $this->assertCount(1, array_filter(
            $resourceRequests,
            static fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer fake-current-access-token'),
        ));
    }

    public function test_allow_retry_false_vetoes_unauthorized_recovery(): void
    {
        config()->set('vandar.tokens.retry_safe_requests_after_unauthorized', true);
        $resourceRequests = [];
        $refreshCount = 0;

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => function () use (&$refreshCount) {
                $refreshCount++;

                return Http::response([
                    'access_token' => 'fake-refreshed-access-token',
                    'refresh_token' => 'fake-refreshed-refresh-token',
                ], 200);
            },
            'https://api.vandar.io/v2/manual*' => function (Request $request) use (&$resourceRequests) {
                $resourceRequests[] = $request;

                return Http::response(['message' => 'Unauthorized'], 401);
            },
        ]);

        $response = $this->app->make(VandarClient::class)->get(
            'api',
            '/v2/manual',
            auth: true,
            allowRetry: false,
        );

        $this->assertSame(401, $response->status());
        $this->assertCount(1, $resourceRequests);
        $this->assertSame(0, $refreshCount);
    }

    public function test_unsafe_requests_never_recover_after_unauthorized(): void
    {
        config()->set('vandar.tokens.retry_safe_requests_after_unauthorized', true);
        config()->set('vandar.rate_limit.retry_money_moving_requests', true);
        $resourceRequests = [];
        $refreshCount = 0;

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => function () use (&$refreshCount) {
                $refreshCount++;

                return Http::response([
                    'access_token' => 'fake-refreshed-access-token',
                    'refresh_token' => 'fake-refreshed-refresh-token',
                ], 200);
            },
            'https://api.vandar.io/v2/manual*' => function (Request $request) use (&$resourceRequests) {
                $resourceRequests[] = $request;

                return Http::response(['message' => 'Unauthorized'], 401);
            },
        ]);

        $response = $this->app->make(VandarClient::class)->post(
            'api',
            '/v2/manual',
            ['amount' => 100000],
        );

        $this->assertSame(401, $response->status());
        $this->assertCount(1, $resourceRequests);
        $this->assertSame(0, $refreshCount);
    }

    public function test_settlement_refund_and_batch_settlement_creations_do_not_replay_after_unauthorized(): void
    {
        config()->set('vandar.tokens.retry_safe_requests_after_unauthorized', true);
        config()->set('vandar.rate_limit.retry_money_moving_requests', true);
        config()->set('vandar.http.retry.enabled', true);
        config()->set('vandar.http.retry.times', 2);

        Http::fake(fn () => Http::response(['message' => 'Unauthorized'], 401));

        $responses = [
            Vandar::settlements()->create(['amount' => 100000], 'fake-business'),
            Vandar::refunds()->create('fake-transaction', ['amount' => 100000], 'fake-business'),
            Vandar::batchSettlements()->create(['amount' => 100000], 'fake-business'),
        ];

        foreach ($responses as $response) {
            $this->assertSame(401, $response->status());
        }

        Http::assertSentCount(3);
        Http::assertNotSent(static fn (Request $request): bool => str_ends_with($request->url(), '/v3/refreshtoken'));
    }

    public function test_authentication_disabled_requests_never_recover_after_unauthorized(): void
    {
        config()->set('vandar.tokens.retry_safe_requests_after_unauthorized', true);
        $resourceRequests = [];
        $refreshCount = 0;

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => function () use (&$refreshCount) {
                $refreshCount++;

                return Http::response([
                    'access_token' => 'fake-refreshed-access-token',
                    'refresh_token' => 'fake-refreshed-refresh-token',
                ], 200);
            },
            'https://api.vandar.io/v2/manual*' => function (Request $request) use (&$resourceRequests) {
                $resourceRequests[] = $request;

                return Http::response(['message' => 'Unauthorized'], 401);
            },
        ]);

        $response = $this->app->make(VandarClient::class)->get('api', '/v2/manual', auth: false);

        $this->assertSame(401, $response->status());
        $this->assertCount(1, $resourceRequests);
        $this->assertSame(0, $refreshCount);
        $this->assertFalse($resourceRequests[0]->hasHeader('Authorization'));
    }

    public function test_repeated_unauthorized_response_is_bounded_to_one_replay(): void
    {
        config()->set('vandar.tokens.retry_safe_requests_after_unauthorized', true);
        $resourceRequests = [];
        $refreshCount = 0;

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => function () use (&$refreshCount) {
                $refreshCount++;

                return Http::response([
                    'token_type' => 'Bearer',
                    'access_token' => 'fake-refreshed-access-token',
                    'refresh_token' => 'fake-refreshed-refresh-token',
                    'expires_in' => 7200,
                ], 200);
            },
            'https://api.vandar.io/v2/manual*' => function (Request $request) use (&$resourceRequests) {
                $resourceRequests[] = $request;

                return Http::response(['message' => 'Unauthorized'], 401);
            },
        ]);

        $response = $this->app->make(VandarClient::class)->get('api', '/v2/manual');

        $this->assertSame(401, $response->status());
        $this->assertCount(2, $resourceRequests);
        $this->assertSame(1, $refreshCount);
    }

    public function test_repeated_unauthorized_is_bounded_when_http_retry_is_enabled(): void
    {
        config()->set('vandar.http.retry.enabled', true);
        config()->set('vandar.http.retry.times', 2);
        config()->set('vandar.http.retry.sleep_ms', 0);
        config()->set('vandar.tokens.retry_safe_requests_after_unauthorized', true);
        $resourceRequests = [];
        $refreshCount = 0;

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => function () use (&$refreshCount) {
                $refreshCount++;

                return Http::response([
                    'token_type' => 'Bearer',
                    'access_token' => 'fake-refreshed-access-token',
                    'refresh_token' => 'fake-refreshed-refresh-token',
                    'expires_in' => 7200,
                ], 200);
            },
            'https://api.vandar.io/v2/manual*' => function (Request $request) use (&$resourceRequests) {
                $resourceRequests[] = $request;

                return Http::response(['message' => 'Unauthorized'], 401);
            },
        ]);

        $response = $this->app->make(VandarClient::class)->get('api', '/v2/manual');

        $this->assertSame(401, $response->status());
        $this->assertCount(2, $resourceRequests);
        $this->assertSame(1, $refreshCount);
    }

    #[DataProvider('failedReplayStatuses')]
    public function test_replay_does_not_trigger_generic_or_rate_limit_retries(int $status): void
    {
        config()->set('vandar.http.retry.enabled', true);
        config()->set('vandar.http.retry.times', 2);
        config()->set('vandar.http.retry.sleep_ms', 0);
        config()->set('vandar.tokens.retry_safe_requests_after_unauthorized', true);

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response([
                'access_token' => 'fake-refreshed-access-token',
                'refresh_token' => 'fake-refreshed-refresh-token',
                'expires_in' => 7200,
            ]),
            'https://api.vandar.io/v2/manual' => Http::sequence()
                ->push(['message' => 'Unauthorized'], 401)
                ->push(['message' => 'Failure after replay'], $status)
                ->push(['data' => ['ok' => true]]),
        ]);

        $response = $this->app->make(VandarClient::class)->get('api', '/v2/manual');

        $this->assertSame($status, $response->status());
        Http::assertSentCount(3);
    }

    public function test_unauthorized_after_rate_limit_retry_can_still_recover(): void
    {
        config()->set('vandar.tokens.retry_safe_requests_after_unauthorized', true);

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response([
                'access_token' => 'fake-refreshed-access-token',
                'refresh_token' => 'fake-refreshed-refresh-token',
                'expires_in' => 7200,
            ]),
            'https://api.vandar.io/v2/manual' => Http::sequence()
                ->push(['message' => 'Too many requests'], 429)
                ->push(['message' => 'Unauthorized'], 401)
                ->push(['data' => ['ok' => true]]),
        ]);

        $response = $this->app->make(VandarClient::class)->get('api', '/v2/manual');

        $this->assertTrue($response->successful());
        Http::assertSentCount(4);
        Http::assertSent(static fn (Request $request): bool => str_ends_with($request->url(), '/v2/manual')
            && $request->hasHeader('Authorization', 'Bearer fake-refreshed-access-token'));
    }

    /**
     * @return array<string, array{int}>
     */
    public static function failedReplayStatuses(): array
    {
        return ['rate limited' => [429], 'server error' => [500]];
    }

    public function test_explicit_authorization_override_does_not_refresh_package_credentials(): void
    {
        config()->set('vandar.tokens.retry_safe_requests_after_unauthorized', true);

        Http::fake(fn () => Http::response(['message' => 'Unauthorized'], 401));

        $response = $this->app->make(VandarClient::class)->request(
            'GET',
            'api',
            '/v2/manual',
            ['headers' => ['authorization' => 'Bearer fake-external-access-token']],
        );

        $this->assertSame(401, $response->status());
        Http::assertSentCount(1);
        Http::assertSent(static fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer fake-external-access-token'));
    }

    public function test_server_retry_remains_available_when_unauthorized_recovery_is_enabled(): void
    {
        config()->set('vandar.http.retry.enabled', true);
        config()->set('vandar.http.retry.times', 2);
        config()->set('vandar.http.retry.sleep_ms', 0);
        config()->set('vandar.tokens.retry_safe_requests_after_unauthorized', true);
        $resourceRequests = [];
        $refreshCount = 0;

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => function () use (&$refreshCount) {
                $refreshCount++;

                return Http::response([
                    'token_type' => 'Bearer',
                    'access_token' => 'fake-refreshed-access-token',
                    'refresh_token' => 'fake-refreshed-refresh-token',
                    'expires_in' => 7200,
                ], 200);
            },
            'https://api.vandar.io/v2/manual*' => function (Request $request) use (&$resourceRequests) {
                $resourceRequests[] = $request;

                return count($resourceRequests) === 1
                    ? Http::response(['message' => 'Temporary upstream error'], 500)
                    : Http::response(['data' => ['ok' => true]], 200);
            },
        ]);

        $response = $this->app->make(VandarClient::class)->get('api', '/v2/manual');

        $this->assertTrue($response->successful());
        $this->assertSame(['ok' => true], $response->data());
        $this->assertCount(2, $resourceRequests);
        $this->assertSame(0, $refreshCount);
    }

    public function test_disabled_unauthorized_recovery_keeps_existing_generic_retry_behavior(): void
    {
        config()->set('vandar.http.retry.enabled', true);
        config()->set('vandar.http.retry.times', 2);
        config()->set('vandar.http.retry.sleep_ms', 0);
        config()->set('vandar.tokens.retry_safe_requests_after_unauthorized', false);
        $resourceRequests = [];
        $refreshCount = 0;

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => function () use (&$refreshCount) {
                $refreshCount++;

                return Http::response([
                    'token_type' => 'Bearer',
                    'access_token' => 'fake-refreshed-access-token',
                    'refresh_token' => 'fake-refreshed-refresh-token',
                    'expires_in' => 7200,
                ], 200);
            },
            'https://api.vandar.io/v2/manual*' => function (Request $request) use (&$resourceRequests) {
                $resourceRequests[] = $request;

                return Http::response(['message' => 'Unauthorized'], 401);
            },
        ]);

        try {
            $this->app->make(VandarClient::class)->get('api', '/v2/manual');
        } catch (VandarRequestException $exception) {
            $this->assertInstanceOf(RequestException::class, $exception->getPrevious());
            $this->assertCount(2, $resourceRequests);
            $this->assertSame(0, $refreshCount);
            $this->assertTrue($resourceRequests[0]->hasHeader('Authorization', 'Bearer fake-current-access-token'));
            $this->assertTrue($resourceRequests[1]->hasHeader('Authorization', 'Bearer fake-current-access-token'));

            return;
        }

        $this->fail('Expected exhausted generic retry to be normalized as a package request exception.');
    }

    public function test_refresh_failure_preserves_existing_exception_and_does_not_replay_request(): void
    {
        config()->set('vandar.tokens.retry_safe_requests_after_unauthorized', true);
        config()->set('vandar.tokens.refresh_attempts', 1);
        $resourceRequests = [];
        $refreshCount = 0;

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => function () use (&$refreshCount) {
                $refreshCount++;

                return Http::response(['message' => 'Unauthorized'], 401);
            },
            'https://api.vandar.io/v2/manual*' => function (Request $request) use (&$resourceRequests) {
                $resourceRequests[] = $request;

                return Http::response(['message' => 'Unauthorized'], 401);
            },
        ]);

        try {
            $this->app->make(VandarClient::class)->get('api', '/v2/manual');
        } catch (VandarTokenRefreshException $exception) {
            $this->assertSame(401, $exception->getCode());
            $this->assertCount(1, $resourceRequests);
            $this->assertSame(1, $refreshCount);

            return;
        }

        $this->fail('Expected Vandar token refresh exception was not thrown.');
    }
}
