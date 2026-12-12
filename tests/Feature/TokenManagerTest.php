<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Tests\Feature;

use Carbon\CarbonImmutable;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Zarbinco\LaravelVandar\Contracts\TokenStore;
use Zarbinco\LaravelVandar\DTO\TokenSet;
use Zarbinco\LaravelVandar\Exceptions\VandarTokenRefreshException;
use Zarbinco\LaravelVandar\Exceptions\VandarTokenUnavailableException;
use Zarbinco\LaravelVandar\Tests\TestCase;
use Zarbinco\LaravelVandar\Token\TokenManager;

final class TokenManagerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config()->set('vandar.tokens.store', 'cache');
        config()->set('vandar.tokens.access_token', 'fake-initial-access-token');
        config()->set('vandar.tokens.refresh_token', 'fake-initial-refresh-token');
        config()->set('vandar.tokens.cache_key', 'vandar.test.tokens');
    }

    protected function tearDown(): void
    {
        TokenManager::sleepUsing(null);

        parent::tearDown();
    }

    #[DataProvider('refreshExpiryDurations')]
    public function test_refresh_posts_to_refresh_endpoint_and_stores_new_tokens(int|string $duration, ?string $expiresAt): void
    {
        $earliestExpiry = CarbonImmutable::now()->addSeconds(7200);

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response([
                'token_type' => 'Bearer',
                'access_token' => 'fake-new-access-token',
                'refresh_token' => 'fake-new-refresh-token',
                'expires_in' => $duration,
                'expires_at' => $expiresAt,
            ], 200),
        ]);

        $manager = $this->app->make(TokenManager::class);
        $tokens = $manager->refresh(force: true);

        $this->assertSame('fake-new-access-token', $tokens->accessToken);
        $this->assertSame('fake-new-access-token', $manager->accessToken());
        $this->assertSame(7200, $tokens->expiresIn);
        $this->assertNotNull($tokens->expiresAt);
        $this->assertTrue($tokens->expiresAt->betweenIncluded($earliestExpiry, CarbonImmutable::now()->addSeconds(7200)));
        $this->assertSame($tokens->expiresAt->getTimestamp(), $manager->current()?->expiresAt?->getTimestamp());

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.vandar.io/v3/refreshtoken'
            && $request['refreshtoken'] === 'fake-initial-refresh-token'
            && ! $request->hasHeader('Authorization'));
    }

    /** @return array<string, array{int|string, ?string}> */
    public static function refreshExpiryDurations(): array
    {
        return [
            'integer duration' => [7200, null],
            'numeric string duration with malformed absolute expiry' => ['7200', 'fake-unparseable-expiry'],
        ];
    }

    #[DataProvider('durationsWithUsableAbsoluteExpiry')]
    public function test_refresh_stores_a_valid_future_absolute_expiration(int|string|null $duration): void
    {
        $expiresAt = CarbonImmutable::now()->addHours(2)->setMicrosecond(0);

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response([
                'access_token' => 'fake-new-access-token',
                'refresh_token' => 'fake-new-refresh-token',
                'expires_in' => $duration,
                'expires_at' => $expiresAt->toIso8601String(),
            ]),
        ]);

        $manager = $this->app->make(TokenManager::class);
        $tokens = $manager->refresh(force: true);

        $this->assertNull($tokens->expiresIn);
        $this->assertSame($expiresAt->getTimestamp(), $tokens->expiresAt?->getTimestamp());
        $this->assertSame($expiresAt->getTimestamp(), $manager->current()?->expiresAt?->getTimestamp());
        Http::assertSentCount(1);
    }

    /** @return array<string, array{int|string|null}> */
    public static function durationsWithUsableAbsoluteExpiry(): array
    {
        return [
            'absolute expiry alone' => [null],
            'absolute expiry with a negative duration' => [-7200],
            'absolute expiry with a malformed duration' => ['fake-unparseable-duration'],
        ];
    }

    public function test_refresh_without_force_reuses_valid_access_token(): void
    {
        Http::fake();

        $tokens = $this->app->make(TokenManager::class)->refresh();

        $this->assertSame('fake-initial-access-token', $tokens->accessToken);
        $this->assertSame('fake-initial-refresh-token', $tokens->refreshToken);
        Http::assertNothingSent();
    }

    public function test_stale_access_token_refreshes_without_force_and_stores_new_tokens(): void
    {
        config()->set('vandar.tokens.access_token_ttl_seconds', 60);

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response([
                'token_type' => 'Bearer',
                'access_token' => 'fake-refreshed-access-token',
                'refresh_token' => 'fake-refreshed-refresh-token',
                'expires_in' => 7200,
            ], 200),
        ]);

        $tokens = $this->app->make(TokenManager::class)->refresh();

        $this->assertSame('fake-refreshed-access-token', $tokens->accessToken);
        $this->assertSame('fake-refreshed-access-token', $this->app->make(TokenManager::class)->accessToken());
        $this->assertSame('fake-refreshed-refresh-token', $this->app->make(TokenManager::class)->current()?->refreshToken);
        Http::assertSentCount(1);
    }

    public function test_refresh_logging_redacts_raw_token_values(): void
    {
        config()->set('vandar.logging.enabled', true);
        $logger = Log::spy();

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response([
                'access_token' => 'fake-new-access-token',
                'refresh_token' => 'fake-new-refresh-token',
                'expires_in' => 7200,
            ], 200),
        ]);

        $this->app->make(TokenManager::class)->refresh(force: true);

        $logger->shouldHaveReceived('debug')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                $encoded = json_encode($context);

                return $message === 'Vandar HTTP request'
                    && is_string($encoded)
                    && ! str_contains($encoded, 'fake-initial-refresh-token')
                    && ! str_contains($encoded, 'fake-new-access-token')
                    && ! str_contains($encoded, 'fake-new-refresh-token');
            });
    }

    public function test_missing_refresh_token_throws(): void
    {
        config()->set('vandar.tokens.refresh_token', null);
        Http::fake();

        try {
            $this->app->make(TokenManager::class)->refresh(force: true);
        } catch (VandarTokenUnavailableException $exception) {
            $this->assertSame('missing_credentials', $exception->context()['reason'] ?? null);
            Http::assertNothingSent();

            return;
        }

        $this->fail('Expected Vandar token unavailable exception was not thrown.');
    }

    public function test_missing_token_state_is_predictable(): void
    {
        config()->set('vandar.tokens.access_token', null);
        config()->set('vandar.tokens.refresh_token', null);

        $manager = $this->app->make(TokenManager::class);

        $this->assertNull($manager->current());
        $this->assertNull($manager->accessToken());
        $this->assertNull($manager->authorizationHeader());
        $this->assertFalse($manager->hasToken());
        $this->assertFalse($manager->shouldRefresh());
    }

    /**
     * @param  array<string, mixed>|string  $body
     */
    #[DataProvider('malformedSuccessfulResponses')]
    public function test_invalid_refresh_response_is_classified_and_not_replayed(array|string $body): void
    {
        $original = new TokenSet(
            'Bearer',
            'fake-initial-access-token',
            'fake-initial-refresh-token',
            7200,
            CarbonImmutable::now()->addHours(2)->setMicrosecond(0),
        );
        $this->app->make(TokenStore::class)->save($original);
        $originalCacheEntry = Cache::get('vandar.test.tokens');

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response($body, 200),
        ]);

        $failure = $this->refreshFailure();

        $this->assertSame(200, $failure->getCode());
        $this->assertSame('invalid_response', $failure->context()['reason'] ?? null);
        $this->assertTrue($failure->context()['remote_outcome_unknown'] ?? false);
        $this->assertSame($original->toArray(), $this->app->make(TokenManager::class)->current()?->toArray());
        $this->assertSame($originalCacheEntry, Cache::get('vandar.test.tokens'));
        Http::assertSentCount(1);
    }

    /**
     * @return array<string, array{array<string, mixed>|string}>
     */
    public static function malformedSuccessfulResponses(): array
    {
        $credentials = [
            'access_token' => 'fake-malformed-access-token',
            'refresh_token' => 'fake-malformed-refresh-token',
        ];

        return [
            'missing credentials' => [['message' => 'ok']],
            'malformed JSON' => ['{"access_token":'],
            'missing expiry' => [$credentials],
            'null expiry' => [$credentials + ['expires_in' => null, 'expires_at' => null]],
            'zero duration' => [$credentials + ['expires_in' => 0]],
            'negative duration' => [$credentials + ['expires_in' => -7200]],
            'malformed duration' => [$credentials + ['expires_in' => '7200 seconds']],
            'malformed absolute expiry' => [$credentials + ['expires_at' => 'fake-unparseable-expiry']],
            'impossible calendar date' => [$credentials + ['expires_at' => '2096-02-31T12:00:00+00:00']],
            'relative expiry' => [$credentials + ['expires_at' => 'tomorrow']],
            'past absolute expiry' => [$credentials + ['expires_at' => '2000-01-01T00:00:00+00:00']],
        ];
    }

    public function test_failed_refresh_response_has_clear_exception_status_and_context(): void
    {
        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response([
                'message' => 'Unauthorized',
            ], 401),
        ]);

        try {
            $this->app->make(TokenManager::class)->refresh(force: true);
        } catch (VandarTokenRefreshException $exception) {
            $context = $exception->context();

            $this->assertSame('Unable to refresh Vandar token.', $exception->getMessage());
            $this->assertSame(401, $exception->getCode());
            $this->assertSame(401, $context['response']['status'] ?? null);
            $this->assertSame('unauthorized', $context['reason'] ?? null);
            $this->assertFalse($context['remote_outcome_unknown'] ?? true);
            $this->assertArrayNotHasKey('json', $context['response']);

            return;
        }

        $this->fail('Expected Vandar token refresh exception was not thrown.');
    }

    public function test_rejected_refresh_token_is_not_resubmitted_by_another_manager(): void
    {
        config()->set('vandar.tokens.refresh_attempts', 4);
        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response(['message' => 'Unauthorized'], 401),
        ]);
        $slept = [];
        TokenManager::sleepUsing(function (int $milliseconds) use (&$slept): void {
            $slept[] = $milliseconds;
        });

        $failure = $this->refreshFailure();
        $this->app->forgetInstance(TokenManager::class);
        $nextFailure = $this->refreshFailure();

        $this->assertSame(401, $failure->getCode());
        $this->assertSame(401, $nextFailure->getCode());
        $this->assertSame('unauthorized', $nextFailure->context()['reason'] ?? null);
        $this->assertSame([], $slept);
        $this->assertSame('fake-initial-refresh-token', $this->app->make(TokenManager::class)->current()?->refreshToken);
        Http::assertSentCount(1);
    }

    #[DataProvider('terminalHttpFailures')]
    public function test_forbidden_and_server_errors_are_not_replayed(int $status, string $reason, bool $unknown): void
    {
        config()->set('vandar.tokens.refresh_attempts', 4);
        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response(['message' => 'Failed'], $status),
        ]);

        $failure = $this->refreshFailure();

        $this->assertSame($status, $failure->getCode());
        $this->assertSame($reason, $failure->context()['reason'] ?? null);
        $this->assertSame($unknown, $failure->context()['remote_outcome_unknown'] ?? null);
        $this->assertSame('fake-initial-refresh-token', $this->app->make(TokenManager::class)->current()?->refreshToken);
        Http::assertSentCount(1);
    }

    /**
     * @return array<string, array{int, string, bool}>
     */
    public static function terminalHttpFailures(): array
    {
        return [
            'forbidden' => [403, 'forbidden', false],
            'server error' => [503, 'server_error', true],
        ];
    }

    #[DataProvider('ambiguousTransportFailures')]
    public function test_unknown_transport_outcome_is_not_replayed_or_exposed(string $message, string $reason, bool $guzzle = false): void
    {
        config()->set('vandar.tokens.refresh_attempts', 4);
        $requests = 0;
        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => function (Request $request) use (&$requests, $message, $guzzle): never {
                $requests++;
                $diagnostic = $message.' fake-initial-refresh-token';

                throw $guzzle
                    ? new ConnectException($diagnostic, $request->toPsrRequest())
                    : new ConnectionException($diagnostic);
            },
        ]);

        $failure = $this->refreshFailure();

        $this->assertSame(1, $requests);
        $this->assertSame(0, $failure->getCode());
        $this->assertSame($reason, $failure->context()['reason'] ?? null);
        $this->assertTrue($failure->context()['remote_outcome_unknown'] ?? false);
        $this->assertStringNotContainsString('fake-initial-refresh-token', (string) $failure);
        $this->assertStringNotContainsString('fake-initial-refresh-token', json_encode($failure->context(), JSON_THROW_ON_ERROR));
        $this->assertSame('fake-initial-refresh-token', $this->app->make(TokenManager::class)->current()?->refreshToken);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2?: bool}>
     */
    public static function ambiguousTransportFailures(): array
    {
        return [
            'timeout' => ['cURL error 28: Operation timed out with', 'timeout'],
            'reset' => ['Connection closed with', 'connection_failure'],
            'cURL timeout from Guzzle' => ['cURL error 28: I/O stalled with', 'timeout', true],
            'Guzzle connection failure without the cURL errno' => ['Could not resolve host with', 'connection_failure', true],
            'empty reply after connecting' => ['cURL error 52: Empty reply from server with', 'connection_failure', true],
            'cURL text without the Guzzle cause' => ['cURL error 6: Could not resolve host with', 'connection_failure'],
        ];
    }

    public function test_verified_preconnect_failure_uses_bounded_retries(): void
    {
        config()->set('vandar.tokens.refresh_attempts', 2);
        config()->set('vandar.tokens.refresh_retry_sleep_ms', 123);
        $requests = 0;
        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => function (Request $request) use (&$requests): never {
                $requests++;

                throw new ConnectException('cURL error 6: Could not resolve host', $request->toPsrRequest());
            },
        ]);
        $slept = [];
        TokenManager::sleepUsing(function (int $milliseconds) use (&$slept): void {
            $slept[] = $milliseconds;
        });

        $failure = $this->refreshFailure();

        $this->assertSame('connection_failure', $failure->context()['reason'] ?? null);
        $this->assertFalse($failure->context()['remote_outcome_unknown'] ?? true);
        $this->assertSame([123], $slept);
        $this->assertSame(2, $requests);
    }

    #[DataProvider('transportFailureWrappers')]
    public function test_transport_failure_cannot_reuse_preconnect_evidence_from_a_deeper_cause(bool $guzzle): void
    {
        config()->set('vandar.tokens.refresh_attempts', 2);
        $requests = 0;
        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => function (Request $request) use (&$requests, $guzzle): never {
                $requests++;
                $original = new ConnectException('cURL error 6: Could not resolve host', $request->toPsrRequest());

                throw $guzzle
                    ? new RequestException('Response processing failed', $request->toPsrRequest(), previous: $original)
                    : new RuntimeException('Request callback failed', previous: $original);
            },
        ]);

        $this->assertTrue($this->refreshFailure()->context()['remote_outcome_unknown'] ?? false);
        $this->assertSame(1, $requests);
    }

    /** @return array<string, array{bool}> */
    public static function transportFailureWrappers(): array
    {
        return [
            'Guzzle transfer failure' => [true],
            'application callback failure' => [false],
        ];
    }

    public function test_rate_limit_retries_respect_retry_after_and_the_attempt_limit(): void
    {
        config()->set('vandar.tokens.refresh_attempts', 2);
        config()->set('vandar.rate_limit.retry_money_moving_requests', true);
        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response([], 429, ['Retry-After' => '2']),
        ]);
        $slept = [];
        TokenManager::sleepUsing(function (int $milliseconds) use (&$slept): void {
            $slept[] = $milliseconds;
        });

        $failure = $this->refreshFailure();

        $this->assertSame(429, $failure->getCode());
        $this->assertSame('rate_limited', $failure->context()['reason'] ?? null);
        $this->assertSame(2, $failure->context()['retry_after_seconds'] ?? null);
        $this->assertFalse($failure->context()['remote_outcome_unknown'] ?? true);
        $this->assertSame([2000], $slept);
        Http::assertSentCount(2);
    }

    public function test_retry_after_above_delay_limit_is_reported_without_replaying(): void
    {
        config()->set('vandar.rate_limit.max_retry_after_seconds', 3);
        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response([], 429, ['Retry-After' => '60']),
        ]);
        $slept = [];
        TokenManager::sleepUsing(function (int $milliseconds) use (&$slept): void {
            $slept[] = $milliseconds;
        });

        $failure = $this->refreshFailure();

        $this->assertSame('rate_limited', $failure->context()['reason'] ?? null);
        $this->assertSame(60, $failure->context()['retry_after_seconds'] ?? null);
        $cooldown = $this->refreshFailure()->context();
        $this->assertSame('rate_limited', $cooldown['reason'] ?? null);
        $this->assertSame(0, $cooldown['attempts'] ?? null);
        $this->assertGreaterThan(0, $cooldown['retry_after_seconds'] ?? null);
        $this->assertSame([], $slept);
        Http::assertSentCount(1);
    }

    private function refreshFailure(): VandarTokenRefreshException
    {
        try {
            $this->app->make(TokenManager::class)->refresh(force: true);
        } catch (VandarTokenRefreshException $exception) {
            return $exception;
        }

        $this->fail('Expected Vandar token refresh exception was not thrown.');
    }
}
