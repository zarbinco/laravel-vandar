<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Zarbinco\LaravelVandar\Exceptions\VandarRequestException;
use Zarbinco\LaravelVandar\Exceptions\VandarTokenRefreshException;
use Zarbinco\LaravelVandar\Http\VandarClient;
use Zarbinco\LaravelVandar\Tests\TestCase;

final class UnauthorizedRecoveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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
