<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Tests\Feature;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\NullStore;
use Illuminate\Cache\Repository as LaravelCacheRepository;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Zarbinco\LaravelVandar\Contracts\TokenStore;
use Zarbinco\LaravelVandar\DTO\TokenSet;
use Zarbinco\LaravelVandar\Exceptions\VandarTokenRefreshException;
use Zarbinco\LaravelVandar\Http\VandarClient;
use Zarbinco\LaravelVandar\Tests\TestCase;
use Zarbinco\LaravelVandar\Token\TokenManager;

final class TokenRefreshConcurrencyTest extends TestCase
{
    protected function tearDown(): void
    {
        TokenManager::sleepUsing(null);

        parent::tearDown();
    }

    public function test_valid_token_returns_without_attempting_refresh(): void
    {
        Http::fake();
        $store = new TokenRefreshTestTokenStore($this->token('fake-valid-access-token', 'fake-valid-refresh-token', 7200));
        $lock = new TokenRefreshTestLock([true]);

        $tokens = $this->manager($store, $lock)->refresh();

        $this->assertSame('fake-valid-access-token', $tokens->accessToken);
        $this->assertSame(0, $lock->getCalls);
        Http::assertNothingSent();
    }

    public function test_refresh_happens_once_when_lock_is_acquired(): void
    {
        config()->set('vandar.tokens.lock_seconds', 1);
        config()->set('vandar.http.timeout', 80);

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response([
                'token_type' => 'Bearer',
                'access_token' => 'fake-new-access-token',
                'refresh_token' => 'fake-new-refresh-token',
                'expires_in' => 432000,
            ], 200),
        ]);
        $store = new TokenRefreshTestTokenStore($this->token('fake-stale-access-token', 'fake-stale-refresh-token', 60));
        $lock = new TokenRefreshTestLock([true]);

        $tokens = $this->manager($store, $lock)->refresh();

        $this->assertSame('fake-new-access-token', $tokens->accessToken);
        $this->assertSame(1, $store->saveCalls);
        $this->assertSame(1, $lock->getCalls);
        $this->assertSame(1, $lock->releaseCalls);
        $this->assertGreaterThan(80, $lock->leaseSeconds);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.vandar.io/v3/refreshtoken'
            && $request['refreshtoken'] === 'fake-stale-refresh-token');
    }

    public function test_waiting_for_lock_returns_token_refreshed_by_another_process(): void
    {
        config()->set('vandar.tokens.lock_wait_seconds', 1);
        config()->set('vandar.tokens.refresh_attempts', 2);
        config()->set('vandar.tokens.refresh_retry_sleep_ms', 250);
        Http::fake();

        $store = new TokenRefreshTestTokenStore($this->token('fake-stale-access-token', 'fake-stale-refresh-token', 60));
        $fresh = $this->token('fake-other-access-token', 'fake-other-refresh-token', 7200);
        $lock = new TokenRefreshTestLock([false, true]);
        $slept = [];

        TokenManager::sleepUsing(function (int $milliseconds) use ($store, $fresh, &$slept): void {
            $slept[] = $milliseconds;
            $store->tokens = $fresh;
        });

        $tokens = $this->manager($store, $lock)->refresh();

        $this->assertSame('fake-other-access-token', $tokens->accessToken);
        $this->assertSame([250], $slept);
        $this->assertSame(2, $lock->getCalls);
        Http::assertNothingSent();
    }

    public function test_forced_refresh_reuses_tokens_replaced_before_lock_acquisition(): void
    {
        Http::fake();
        $store = new TokenRefreshTestTokenStore($this->token('fake-stale-access-token', 'fake-stale-refresh-token', 60));
        $fresh = $this->token('fake-other-access-token', 'fake-other-refresh-token', 7200);
        $lock = new TokenRefreshTestLock([true], function () use ($store, $fresh): void {
            $store->save($fresh);
        });

        $tokens = $this->manager($store, $lock)->refresh(force: true);

        $this->assertSame($fresh, $tokens);
        $this->assertSame(1, $store->saveCalls);
        $this->assertSame(1, $lock->releaseCalls);
        Http::assertNothingSent();
    }

    public function test_refresh_does_not_overwrite_tokens_replaced_during_the_remote_request(): void
    {
        $store = new TokenRefreshTestTokenStore($this->token('fake-stale-access-token', 'fake-stale-refresh-token', 60));
        $fresh = $this->token('fake-manual-access-token', 'fake-manual-refresh-token', 7200);
        $lock = new TokenRefreshTestLock([true]);
        Http::fake(function () use ($store, $fresh) {
            $store->save($fresh);

            return Http::response([
                'access_token' => 'fake-remote-access-token',
                'refresh_token' => 'fake-remote-refresh-token',
                'expires_in' => 432000,
            ]);
        });

        try {
            $this->manager($store, $lock)->refresh(force: true);
        } catch (VandarTokenRefreshException $exception) {
            $this->assertSame('persistence_failed', $exception->context()['reason'] ?? null);
            $this->assertSame($fresh, $store->tokens);
            $this->assertSame(1, $store->saveCalls);
            $this->assertSame(1, $lock->releaseCalls);
            Http::assertSentCount(1);

            return;
        }

        $this->fail('Expected the superseded remote response to fail persistence.');
    }

    public function test_unauthorized_refresh_reuses_the_valid_replacement_in_the_store(): void
    {
        $store = new TokenRefreshTestTokenStore($this->token('fake-stale-access-token', 'fake-stale-refresh-token', 60));
        $fresh = $this->token('fake-manual-access-token', 'fake-manual-refresh-token', 7200);
        $lock = new TokenRefreshTestLock([true]);
        Http::fake(function () use ($store, $fresh) {
            $store->save($fresh);

            return Http::response([], 401);
        });

        $tokens = $this->manager($store, $lock)->refresh(force: true);

        $this->assertSame($fresh, $tokens);
        $this->assertSame(1, $store->saveCalls);
        $this->assertSame(1, $lock->releaseCalls);
        Http::assertSentCount(1);
    }

    public function test_persistence_failure_preserves_existing_tokens_and_never_resends_refresh(): void
    {
        $original = $this->token('fake-stale-access-token', 'fake-stale-refresh-token', 60);
        $store = new TokenRefreshTestTokenStore(
            $original,
            static fn (int $attempt): never => throw new RuntimeException('Cannot persist fake-new-access-token fake-new-refresh-token'),
        );
        $lock = new TokenRefreshTestLock([true, true]);
        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response([
                'access_token' => 'fake-new-access-token',
                'refresh_token' => 'fake-new-refresh-token',
                'expires_in' => 432000,
            ]),
        ]);
        $manager = $this->manager($store, $lock);

        for ($invocation = 0; $invocation < 2; $invocation++) {
            try {
                $manager->refresh(force: true);
                $this->fail('Expected exhausted local persistence to fail.');
            } catch (VandarTokenRefreshException $exception) {
                $this->assertSame('persistence_failed', $exception->context()['reason'] ?? null);
                $safeDetails = (string) $exception.json_encode($exception->context(), JSON_THROW_ON_ERROR);
                $this->assertStringNotContainsString('fake-new-access-token', $safeDetails);
                $this->assertStringNotContainsString('fake-new-refresh-token', $safeDetails);
            }
        }

        $this->assertSame($original, $store->tokens);
        $this->assertSame(2, $store->saveCalls);
        $this->assertSame($lock->getCalls, $lock->releaseCalls);
        Http::assertSentCount(1);
    }

    public function test_refresh_can_retry_local_persistence_without_repeating_the_http_request(): void
    {
        $lock = new TokenRefreshTestLock([true]);
        $store = new TokenRefreshTestTokenStore(
            $this->token('fake-stale-access-token', 'fake-stale-refresh-token', 60),
            function (int $attempt) use ($lock): void {
                $this->assertSame(0, $lock->releaseCalls);

                if ($attempt === 1) {
                    throw new RuntimeException('Simulated transient storage failure.');
                }
            },
        );
        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response([
                'access_token' => 'fake-new-access-token',
                'refresh_token' => 'fake-new-refresh-token',
                'expires_in' => 432000,
            ]),
        ]);

        $tokens = $this->manager($store, $lock)->refresh(force: true);

        $this->assertSame($tokens, $store->tokens);
        $this->assertSame('fake-new-access-token', $tokens->accessToken);
        $this->assertSame(2, $store->saveCalls);
        $this->assertSame(1, $lock->releaseCalls);
        Http::assertSentCount(1);
    }

    public function test_refresh_uses_an_encrypted_custom_store_with_the_original_contract(): void
    {
        $store = new TokenRefreshEncryptedTestStore(new Encrypter(str_repeat('x', 32), 'AES-256-CBC'));
        $store->save($this->token('fake-stale-access-token', 'fake-stale-refresh-token', 60));
        config()->set('vandar.tokens.store', 'custom');
        $this->app->instance(TokenStore::class, $store);

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response([
                'access_token' => 'fake-encrypted-access-token',
                'refresh_token' => 'fake-encrypted-refresh-token',
                'expires_in' => 432000,
            ]),
        ]);

        $token = $this->app->make(TokenManager::class)->refresh(force: true);

        $this->assertSame('fake-encrypted-access-token', $token->accessToken);
        $this->assertSame('fake-encrypted-access-token', $store->accessToken());
        $this->assertSame('fake-encrypted-refresh-token', $store->refreshToken());
        $this->assertNotNull($store->encryptedTokens);
        $this->assertStringNotContainsString('fake-encrypted-access-token', $store->encryptedTokens);
        $this->assertStringNotContainsString('fake-encrypted-refresh-token', $store->encryptedTokens);
        Http::assertSentCount(1);
    }

    public function test_refresh_recognizes_an_encrypted_store_commit_at_database_precision(): void
    {
        $store = new TokenRefreshDatabaseStyleTestStore(new Encrypter(str_repeat('x', 32), 'AES-256-CBC'));
        $store->save($this->token('fake-stale-access-token', 'fake-stale-refresh-token', 60));
        $store->throwAfterSave = true;
        $lock = new TokenRefreshTestLock([true]);
        $expiresAt = CarbonImmutable::now('+03:30')->addHours(2)->setMicrosecond(654321);

        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response([
                'token_type' => 'Bearer',
                'access_token' => 'fake-encrypted-access-token',
                'refresh_token' => 'fake-encrypted-refresh-token',
                'expires_in' => 7200,
                'expires_at' => $expiresAt->format('Y-m-d\TH:i:s.uP'),
            ]),
        ]);

        $token = $this->manager($store, $lock)->refresh(force: true);
        $persisted = $store->tokens();

        $this->assertSame('fake-encrypted-access-token', $token->accessToken);
        $this->assertSame(7200, $token->expiresIn);
        $this->assertSame('654321', $token->expiresAt?->format('u'));
        $this->assertNotNull($persisted);
        $this->assertSame($token->accessToken, $persisted->accessToken);
        $this->assertSame($token->refreshToken, $persisted->refreshToken);
        $this->assertSame($token->tokenType, $persisted->tokenType);
        $this->assertNull($persisted->expiresIn);
        $this->assertSame($expiresAt->getTimestamp(), $persisted->expiresAt?->getTimestamp());
        $this->assertSame('000000', $persisted->expiresAt->format('u'));
        $this->assertNotNull($store->encryptedTokens);
        $this->assertStringNotContainsString('fake-encrypted-access-token', $store->encryptedTokens);
        $this->assertStringNotContainsString('fake-encrypted-refresh-token', $store->encryptedTokens);
        $this->assertSame(2, $store->saveCalls);
        $this->assertSame(1, $lock->releaseCalls);
        Http::assertSentCount(1);
    }

    public function test_refresh_confirms_the_commit_after_the_last_local_attempt_throws(): void
    {
        $store = new TokenRefreshTestTokenStore(
            $this->token('fake-stale-access-token', 'fake-stale-refresh-token', 60),
            beforeSave: static function (int $attempt): void {
                if ($attempt === 1) {
                    throw new RuntimeException('Simulated failure before the first local write.');
                }
            },
            afterSave: static fn () => throw new RuntimeException('Simulated failure after the second local write committed.'),
        );
        $lock = new TokenRefreshTestLock([true]);
        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response([
                'access_token' => 'fake-new-access-token',
                'refresh_token' => 'fake-new-refresh-token',
                'expires_in' => 7200,
            ]),
        ]);

        $token = $this->manager($store, $lock)->refresh(force: true);

        $this->assertSame('fake-new-access-token', $token->accessToken);
        $this->assertSame($token, $store->tokens);
        $this->assertSame(2, $store->saveCalls);
        $this->assertSame(1, $lock->releaseCalls);
        Http::assertSentCount(1);
    }

    #[DataProvider('differentPersistedTokenSets')]
    public function test_refresh_rejects_a_different_token_set_read_back_after_a_failed_write(
        string $accessToken,
        string $refreshToken,
        string $tokenType,
        int $expiryOffsetSeconds,
    ): void {
        $expiresAt = CarbonImmutable::now()->addHours(2)->setMicrosecond(0);
        $different = new TokenSet($tokenType, $accessToken, $refreshToken, expiresAt: $expiresAt->addSeconds($expiryOffsetSeconds));
        $store = new TokenRefreshTestTokenStore(
            $this->token('fake-stale-access-token', 'fake-stale-refresh-token', 60),
            afterSave: static function (TokenRefreshTestTokenStore $store) use ($different): never {
                $store->tokens = $different;

                throw new RuntimeException('Simulated write error with different credentials in the store.');
            },
        );
        $lock = new TokenRefreshTestLock([true]);
        Http::fake([
            'https://api.vandar.io/v3/refreshtoken' => Http::response([
                'token_type' => 'Bearer',
                'access_token' => 'fake-new-access-token',
                'refresh_token' => 'fake-new-refresh-token',
                'expires_at' => $expiresAt->format('Y-m-d\TH:i:s.uP'),
            ]),
        ]);

        try {
            $this->manager($store, $lock)->refresh(force: true);
        } catch (VandarTokenRefreshException $exception) {
            $this->assertSame('persistence_failed', $exception->context()['reason'] ?? null);
            $this->assertSame($different, $store->tokens);
            $this->assertSame(1, $store->saveCalls);
            $this->assertSame(1, $lock->releaseCalls);
            Http::assertSentCount(1);

            return;
        }

        $this->fail('Expected the mismatched stored token set to fail persistence verification.');
    }

    /** @return array<string, array{string, string, string, int}> */
    public static function differentPersistedTokenSets(): array
    {
        return [
            'access credential' => ['fake-other-access-token', 'fake-new-refresh-token', 'Bearer', 0],
            'refresh credential' => ['fake-new-access-token', 'fake-other-refresh-token', 'Bearer', 0],
            'token type' => ['fake-new-access-token', 'fake-new-refresh-token', 'Basic', 0],
            'expiration' => ['fake-new-access-token', 'fake-new-refresh-token', 'Bearer', 1],
        ];
    }

    public function test_manual_replacement_uses_and_releases_the_configured_refresh_lock(): void
    {
        Http::fake();
        $store = new TokenRefreshTestTokenStore($this->token('fake-stale-access-token', 'fake-stale-refresh-token', 60));
        $fresh = $this->token('fake-manual-access-token', 'fake-manual-refresh-token', 7200);
        $cache = new ArrayStore;
        $manager = $this->managerWithCache($store, new LaravelCacheRepository($cache));
        config()->set('vandar.tokens.lock_key', 'fake-vandar-refresh-lock');
        $contender = $cache->lock('fake-vandar-refresh-lock', 30);

        $result = $manager->withRefreshLock(function () use ($store, $fresh, $contender): TokenSet {
            $this->assertFalse($contender->get());
            $store->save($fresh);

            return $fresh;
        });

        $this->assertSame($fresh, $result);
        $this->assertSame($fresh, $manager->refresh());
        $this->assertTrue($contender->get());
        $this->assertTrue($contender->release());
        Http::assertNothingSent();
    }

    public function test_strict_locking_will_not_use_a_noop_cache_lock(): void
    {
        Http::fake();
        config()->set('vandar.tokens.strict_locking', true);
        $store = new TokenRefreshTestTokenStore($this->token('fake-stale-access-token', 'fake-stale-refresh-token', 60));
        $manager = $this->managerWithCache($store, new LaravelCacheRepository(new NullStore));

        try {
            $manager->refresh(force: true);
        } catch (VandarTokenRefreshException $exception) {
            $this->assertSame('lock_unavailable', $exception->context()['reason'] ?? null);
            $this->assertSame(0, $store->saveCalls);
            Http::assertNothingSent();

            return;
        }

        $this->fail('Expected a strict locking failure.');
    }

    public function test_unavailable_lock_retries_according_to_configured_attempts(): void
    {
        config()->set('vandar.tokens.lock_wait_seconds', 0);
        config()->set('vandar.tokens.refresh_attempts', 3);
        config()->set('vandar.tokens.refresh_retry_sleep_ms', 123);
        Http::fake();

        $store = new TokenRefreshTestTokenStore($this->token('fake-stale-access-token', 'fake-stale-refresh-token', 60));
        $lock = new TokenRefreshTestLock([false, false, false]);
        $slept = [];

        TokenManager::sleepUsing(function (int $milliseconds) use (&$slept): void {
            $slept[] = $milliseconds;
        });

        try {
            $this->manager($store, $lock)->refresh();
        } catch (VandarTokenRefreshException $exception) {
            $context = $exception->context();

            $this->assertSame(3, $lock->getCalls);
            $this->assertSame([123, 123], $slept);
            $this->assertSame(3, $context['attempts'] ?? null);
            $this->assertSame(0, $context['lock_wait_seconds'] ?? null);
            $this->assertSame('lock_acquisition_failed', $context['reason'] ?? null);
            Http::assertNothingSent();

            return;
        }

        $this->fail('Expected Vandar token refresh exception was not thrown.');
    }

    public function test_exhausted_refresh_attempt_exception_is_safe(): void
    {
        config()->set('vandar.tokens.lock_wait_seconds', 0);
        config()->set('vandar.tokens.refresh_attempts', 2);
        config()->set('vandar.tokens.refresh_retry_sleep_ms', 0);
        Http::fake();

        $store = new TokenRefreshTestTokenStore($this->token('fake-secret-access-token', 'fake-secret-refresh-token', 60));
        $lock = new TokenRefreshTestLock([false, false]);

        try {
            $this->manager($store, $lock)->refresh();
        } catch (VandarTokenRefreshException $exception) {
            $context = json_encode($exception->context());

            $this->assertIsString($context);
            $this->assertStringNotContainsString('fake-secret-access-token', $exception->getMessage());
            $this->assertStringNotContainsString('fake-secret-refresh-token', $exception->getMessage());
            $this->assertStringNotContainsString('fake-secret-access-token', $context);
            $this->assertStringNotContainsString('fake-secret-refresh-token', $context);

            return;
        }

        $this->fail('Expected Vandar token refresh exception was not thrown.');
    }

    private function manager(TokenStore $store, TokenRefreshTestLock $lock): TokenManager
    {
        return $this->managerWithCache($store, new TokenRefreshTestCacheRepository($lock));
    }

    private function managerWithCache(TokenStore $store, LaravelCacheRepository $cache): TokenManager
    {
        return new TokenManager(
            store: $store,
            client: $this->app->make(VandarClient::class),
            config: $this->app['config'],
            cache: $cache,
        );
    }

    private function token(string $accessToken, string $refreshToken, int $expiresIn): TokenSet
    {
        return new TokenSet(
            tokenType: 'Bearer',
            accessToken: $accessToken,
            refreshToken: $refreshToken,
            expiresIn: $expiresIn,
            expiresAt: CarbonImmutable::now()->addSeconds($expiresIn),
        );
    }
}

final class TokenRefreshTestTokenStore implements TokenStore
{
    public int $saveCalls = 0;

    /**
     * @param  (Closure(int): void)|null  $beforeSave
     * @param  (Closure(self): void)|null  $afterSave
     */
    public function __construct(
        public ?TokenSet $tokens,
        private readonly ?Closure $beforeSave = null,
        private readonly ?Closure $afterSave = null,
    ) {}

    public function accessToken(): ?string
    {
        return $this->tokens?->accessToken;
    }

    public function refreshToken(): ?string
    {
        return $this->tokens?->refreshToken;
    }

    public function tokens(): ?TokenSet
    {
        return $this->tokens;
    }

    public function save(TokenSet $tokens): void
    {
        $this->saveCalls++;

        if ($this->beforeSave !== null) {
            ($this->beforeSave)($this->saveCalls);
        }

        $this->tokens = $tokens;

        if ($this->afterSave !== null) {
            ($this->afterSave)($this);
        }
    }

    public function clear(): void
    {
        $this->tokens = null;
    }
}

final class TokenRefreshTestCacheRepository extends LaravelCacheRepository
{
    public function __construct(
        private readonly TokenRefreshTestLock $testLock,
    ) {
        parent::__construct(new ArrayStore);
    }

    public function lock(string $name, int $seconds): TokenRefreshTestLock
    {
        $this->testLock->leaseSeconds = $seconds;

        return $this->testLock;
    }
}

final class TokenRefreshTestLock
{
    public int $getCalls = 0;

    public int $releaseCalls = 0;

    public int $leaseSeconds = 0;

    /**
     * @param  array<int, bool>  $results
     * @param  (Closure(): void)|null  $onAcquire
     */
    public function __construct(
        private array $results,
        private readonly ?Closure $onAcquire = null,
    ) {}

    public function get(): bool
    {
        $this->getCalls++;

        $acquired = array_shift($this->results) ?? false;

        if ($acquired && $this->onAcquire !== null) {
            ($this->onAcquire)();
        }

        return $acquired;
    }

    public function release(): void
    {
        $this->releaseCalls++;
    }
}

class TokenRefreshEncryptedTestStore implements TokenStore
{
    public ?string $encryptedTokens = null;

    public function __construct(
        private readonly Encrypter $encrypter,
    ) {}

    public function accessToken(): ?string
    {
        return $this->read()?->accessToken;
    }

    public function refreshToken(): ?string
    {
        return $this->read()?->refreshToken;
    }

    public function save(TokenSet $tokens): void
    {
        $this->encryptedTokens = $this->encrypter->encryptString(json_encode($tokens->toArray(), JSON_THROW_ON_ERROR));
    }

    public function clear(): void
    {
        $this->encryptedTokens = null;
    }

    protected function read(): ?TokenSet
    {
        if ($this->encryptedTokens === null) {
            return null;
        }

        /** @var array<string, mixed> $payload */
        $payload = json_decode($this->encrypter->decryptString($this->encryptedTokens), true, flags: JSON_THROW_ON_ERROR);

        return TokenSet::fromArray($payload);
    }
}

final class TokenRefreshDatabaseStyleTestStore extends TokenRefreshEncryptedTestStore
{
    public int $saveCalls = 0;

    public bool $throwAfterSave = false;

    public function tokens(): ?TokenSet
    {
        return $this->read();
    }

    public function save(TokenSet $tokens): void
    {
        $this->saveCalls++;
        parent::save(new TokenSet(
            $tokens->tokenType,
            $tokens->accessToken,
            $tokens->refreshToken,
            expiresAt: $tokens->expiresAt?->utc()->startOfSecond(),
        ));

        if ($this->throwAfterSave) {
            throw new RuntimeException('Simulated failure after the encrypted row committed.');
        }
    }
}
