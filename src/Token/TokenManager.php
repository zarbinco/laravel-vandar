<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Token;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use SensitiveParameter;
use Throwable;
use Zarbinco\LaravelVandar\Contracts\TokenStore;
use Zarbinco\LaravelVandar\DTO\TokenSet;
use Zarbinco\LaravelVandar\Exceptions\VandarTokenRefreshException;
use Zarbinco\LaravelVandar\Exceptions\VandarTokenUnavailableException;
use Zarbinco\LaravelVandar\Http\VandarClient;

final class TokenManager
{
    /** @var Closure(int): void|null */
    private static ?Closure $sleepUsing = null;

    private bool $insideRefreshLock = false;

    public function __construct(
        private readonly TokenStore $store,
        private readonly VandarClient $client,
        private readonly ConfigRepository $config,
        private readonly CacheRepository $cache,
    ) {}

    /** @internal */
    public static function sleepUsing(?callable $sleeper): void
    {
        self::$sleepUsing = $sleeper === null ? null : Closure::fromCallable($sleeper);
    }

    public function current(): ?TokenSet
    {
        if (method_exists($this->store, 'tokens')) {
            $tokens = $this->store->tokens();

            if ($tokens instanceof TokenSet) {
                return $tokens;
            }
        }

        $ttl = $this->config->get('vandar.tokens.access_token_ttl_seconds');

        return TokenSet::fromConfig(
            $this->store->accessToken(),
            $this->store->refreshToken(),
            is_numeric($ttl) ? (int) $ttl : null,
        );
    }

    public function accessToken(): ?string
    {
        return $this->current()?->accessToken;
    }

    public function authorizationHeader(): ?string
    {
        return $this->current()?->authorizationHeader();
    }

    public function authorizationHeaderForRequest(): ?string
    {
        if (! $this->boolConfig('vandar.tokens.auto_refresh', false)) {
            return $this->authorizationHeader();
        }

        $tokens = $this->readForRefresh();

        if ($tokens === null) {
            return null;
        }

        return ($this->needsRefresh($tokens) ? $this->refreshFrom($tokens, force: false) : $tokens)
            ->authorizationHeader();
    }

    public function hasToken(): bool
    {
        return $this->accessToken() !== null;
    }

    public function shouldRefresh(): bool
    {
        return $this->current()?->shouldRefresh(refreshBeforeSeconds: $this->refreshBeforeSeconds()) ?? false;
    }

    public function refresh(bool $force = false): TokenSet
    {
        $tokens = $this->readForRefresh();

        if ($tokens === null || $tokens->refreshToken === '') {
            throw $this->missingCredentials();
        }

        return $force || $this->needsRefresh($tokens) ? $this->refreshFrom($tokens, $force) : $tokens;
    }

    /** @internal */
    public function refreshAfterUnauthorized(#[SensitiveParameter] ?string $rejectedAuthorizationHeader): TokenSet
    {
        return $this->refreshFrom(
            original: null,
            force: true,
            reusable: static fn (TokenSet $tokens): bool => $tokens->authorizationHeader() !== $rejectedAuthorizationHeader,
        );
    }

    /**
     * Run a manual credential update under the same lock used by refresh.
     * Call the store directly within the operation to avoid acquiring the lock again.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $operation
     * @return TResult
     */
    public function withRefreshLock(callable $operation): mixed
    {
        return $this->underRefreshLock(static fn (?TokenRefreshLock $lock) => $operation(), required: true);
    }

    public function clear(): void
    {
        $this->store->clear();
    }

    /** @param  (callable(TokenSet): bool)|null  $reusable */
    private function refreshFrom(#[SensitiveParameter] ?TokenSet $original, bool $force, ?callable $reusable = null): TokenSet
    {
        return $this->underRefreshLock(function (?TokenRefreshLock $lock) use ($original, $force, $reusable): TokenSet {
            $tokens = $this->readForRefresh();

            if ($tokens === null) {
                throw $this->missingCredentials();
            }

            $canReuse = $reusable !== null
                ? $reusable($tokens)
                : ! $this->sameCredentials($tokens, $original) || (! $force && ! $this->needsRefresh($tokens));

            if ($this->isUsable($tokens) && $canReuse) {
                return $tokens;
            }

            if ($tokens->refreshToken === '') {
                throw $this->missingCredentials();
            }

            if ($this->store instanceof ConfigTokenStore) {
                throw $this->failure(TokenRefreshFailure::PersistenceFailed);
            }

            return $this->performRefresh($tokens, $lock, $reusable);
        }, required: $this->boolConfig('vandar.tokens.strict_locking', false));
    }

    /** @param  (callable(TokenSet): bool)|null  $reusable */
    private function performRefresh(#[SensitiveParameter] TokenSet $tokens, ?TokenRefreshLock $lock, ?callable $reusable): TokenSet
    {
        $this->checkPreviousFailure($tokens);

        for ($attempt = 1; ; $attempt++) {
            $this->assertLockOwned($lock);

            $response = null;
            $status = 0;
            $retryAfter = null;

            try {
                $response = $this->client->request('POST', 'api', '/v3/refreshtoken', [
                    'json' => ['refreshtoken' => $tokens->refreshToken],
                    'timeout' => $this->httpTimeoutSeconds(),
                    'connect_timeout' => $this->httpConnectTimeoutSeconds(),
                    'allow_redirects' => false,
                    '_omit_sensitive_exchange' => true,
                ], auth: false, allowRetry: false);
            } catch (Throwable $exception) {
                [$reason, $unknown] = TokenRefreshFailure::forTransport($exception);
                $delay = $reason === TokenRefreshFailure::ConnectionFailure && ! $unknown
                    ? $this->refreshRetrySleepMilliseconds()
                    : null;
            }

            if ($response !== null) {
                $status = $response->status();

                if ($response->successful()) {
                    return $this->acceptResponse($response->json(), $tokens, $status, $attempt, $lock);
                }

                $reason = TokenRefreshFailure::forStatus($status);
                $retryAfter = $reason === TokenRefreshFailure::RateLimited ? $response->retryAfter() : null;
                $delay = $reason === TokenRefreshFailure::RateLimited ? $this->rateLimitDelay($retryAfter) : null;
                $unknown = in_array($reason, [TokenRefreshFailure::ServerError, TokenRefreshFailure::Timeout], true)
                    || ($status >= 300 && $status < 400);
            }

            $failure = $this->failure($reason, $status, $attempt, $unknown, $retryAfter);
            if ($delay !== null && $attempt < $this->refreshAttempts()) {
                $this->sleepMilliseconds($delay);
                $current = $this->readForRefresh();

                if ($this->sameCredentials($tokens, $current)) {
                    continue;
                }

                if ($current !== null && $this->isUsable($current) && ($reusable === null || $reusable($current))) {
                    return $current;
                }
            }

            if ($unknown || $reason === TokenRefreshFailure::Unauthorized || $reason === TokenRefreshFailure::Forbidden) {
                $this->rememberFailure($tokens, $reason, $status, $unknown);
            } elseif ($retryAfter !== null && $retryAfter > 0
                && $this->boolConfig('vandar.rate_limit.aware', true)
                && $this->boolConfig('vandar.rate_limit.respect_retry_after', true)) {
                $this->rememberFailure($tokens, $reason, $status, unknown: false, retryAfter: $retryAfter);
            }

            if ($reason === TokenRefreshFailure::Unauthorized) {
                $latest = $this->readForRefresh();

                if ($latest !== null && ! $this->sameCredentials($latest, $tokens) && $this->isUsable($latest)
                    && ($reusable === null || $reusable($latest))) {
                    return $latest;
                }
            }

            throw $failure;
        }
    }

    /** @param  array<string, mixed>  $payload */
    private function acceptResponse(
        #[SensitiveParameter] array $payload,
        #[SensitiveParameter] TokenSet $submitted,
        int $status,
        int $attempt,
        ?TokenRefreshLock $lock,
    ): TokenSet {
        try {
            $duration = $payload['expires_in'] ?? null;

            if (is_string($duration) && ctype_digit(trim($duration))) {
                $duration = ltrim(trim($duration), '0');
            }

            $payload['expires_in'] = is_numeric($duration)
                ? (filter_var($duration, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null)
                : null;
            $payload['expires_at'] = $this->futureRefreshExpiry($payload['expires_at'] ?? null);
            $refreshed = TokenSet::fromArray($payload);

            if ($refreshed->expiresAt === null || $refreshed->isExpired()
                || preg_match('/[\x00-\x20\x7f]/', $refreshed->accessToken.$refreshed->refreshToken) === 1
                || preg_match('/^[A-Za-z][A-Za-z0-9._~-]*$/D', $refreshed->tokenType ?? '') !== 1) {
                throw $this->failure(TokenRefreshFailure::InvalidResponse);
            }
        } catch (Throwable) {
            $this->rememberFailure($submitted, TokenRefreshFailure::InvalidResponse, $status, unknown: true);

            throw $this->failure(TokenRefreshFailure::InvalidResponse, $status, $attempt, unknown: true);
        }

        try {
            $this->persist($refreshed, $submitted, $lock);
        } catch (Throwable) {
            $this->rememberFailure($submitted, TokenRefreshFailure::PersistenceFailed, $status, unknown: false);

            throw $this->failure(TokenRefreshFailure::PersistenceFailed, $status, $attempt);
        }

        return $refreshed;
    }

    private function futureRefreshExpiry(#[SensitiveParameter] mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $parts = date_parse($value);

        // Require an absolute datetime and reject invalid dates that PHP would otherwise normalize.
        if ($parts['error_count'] > 0 || $parts['warning_count'] > 0 || isset($parts['relative'])
            || $parts['year'] === false || $parts['month'] === false || $parts['day'] === false
            || $parts['hour'] === false || $parts['minute'] === false) {
            return null;
        }

        return CarbonImmutable::parse($value)->isFuture() ? $value : null;
    }

    private function persist(#[SensitiveParameter] TokenSet $refreshed, #[SensitiveParameter] TokenSet $submitted, ?TokenRefreshLock $lock): void
    {
        // Check before each write. A store can commit and then throw, or an external writer can replace the snapshot.
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $current = $this->readForRefresh();

            $this->assertLockOwned($lock);

            if (! $this->sameCredentials($submitted, $current)) {
                break;
            }

            try {
                $this->store->save($refreshed);

                return;
            } catch (Throwable) {
                if ($this->wasCommitted($refreshed)) {
                    return;
                }

                // Retry the local write only, after validating ownership and the stored credentials again.
            }
        }

        throw $this->failure(TokenRefreshFailure::PersistenceFailed);
    }

    private function wasCommitted(#[SensitiveParameter] TokenSet $refreshed): bool
    {
        // Only a store-provided snapshot can confirm the saved expiry. current() can synthesize one for legacy stores.
        $stored = method_exists($this->store, 'tokens') ? $this->store->tokens() : null;

        if (! $stored instanceof TokenSet || ! $this->sameCredentials($refreshed, $stored)
            || $refreshed->tokenType !== $stored->tokenType || $refreshed->expiresAt === null || $stored->expiresAt === null) {
            return false;
        }

        if ($refreshed->expiresAt->equalTo($stored->expiresAt)) {
            return true;
        }

        // A seconds-precision store may truncate or round the fractional part.
        return $stored->expiresAt->micro === 0
            && $refreshed->expiresAt->diffInMicroseconds($stored->expiresAt, absolute: true) < 1_000_000;
    }

    private function readForRefresh(): ?TokenSet
    {
        try {
            $tokens = $this->current();

            if ($tokens !== null) {
                return $tokens;
            }

            $refreshToken = $this->store->refreshToken();

            if (($refreshToken === null || $refreshToken === '') && $this->store instanceof CacheTokenStore) {
                $refreshToken = $this->config->get('vandar.tokens.refresh_token');
            }

            return is_string($refreshToken) && $refreshToken !== ''
                ? new TokenSet('Bearer', '', $refreshToken, 0, CarbonImmutable::now())
                : null;
        } catch (Throwable) {
            throw $this->failure(TokenRefreshFailure::StoreReadFailed);
        }
    }

    private function needsRefresh(#[SensitiveParameter] TokenSet $tokens): bool
    {
        return $tokens->accessToken === '' || $tokens->shouldRefresh(refreshBeforeSeconds: $this->refreshBeforeSeconds());
    }

    private function isUsable(#[SensitiveParameter] TokenSet $tokens): bool
    {
        return $tokens->accessToken !== '' && ! $tokens->isExpired();
    }

    private function sameCredentials(#[SensitiveParameter] TokenSet $expected, #[SensitiveParameter] ?TokenSet $actual): bool
    {
        return $actual !== null && $expected->accessToken === $actual->accessToken
            && $expected->refreshToken === $actual->refreshToken;
    }

    private function checkPreviousFailure(#[SensitiveParameter] TokenSet $tokens): void
    {
        try {
            $failure = $this->cache->get($this->failureKey($tokens));
        } catch (Throwable) {
            return;
        }

        if (is_array($failure) && is_string($failure['reason'] ?? null) && is_int($failure['status'] ?? null)
            && ($reason = TokenRefreshFailure::tryFrom($failure['reason'])) !== null) {
            $until = $failure['retry_until'] ?? null;
            $remaining = is_int($until) ? $until - time() : null;

            if ($remaining === null || $remaining > 0) {
                throw $this->failure(
                    $reason,
                    $failure['status'],
                    unknown: ($failure['unknown'] ?? false) === true,
                    retryAfter: $remaining,
                );
            }
        }
    }

    private function rememberFailure(
        #[SensitiveParameter] TokenSet $tokens,
        TokenRefreshFailure $reason,
        int $status,
        bool $unknown,
        ?int $retryAfter = null,
    ): void {
        try {
            $now = time();
            $ttl = $this->intConfig('vandar.tokens.refresh_token_ttl_seconds', 864000, 1);
            $ttl = $retryAfter === null ? $ttl : min($retryAfter, $ttl);
            $this->cache->put($this->failureKey($tokens), [
                'reason' => $reason->value,
                'status' => $status,
                'unknown' => $unknown,
                'retry_until' => $retryAfter !== null ? $now + min($retryAfter, PHP_INT_MAX - $now) : null,
            ], $ttl);
        } catch (Throwable) {
            // The caller still receives the classified failure and can apply durable application-side handling.
        }
    }

    private function failureKey(#[SensitiveParameter] TokenSet $tokens): string
    {
        return $this->lockKey().'.failure.'.hash('sha256', $tokens->refreshToken);
    }

    /**
     * @template TResult
     *
     * @param  callable(?TokenRefreshLock): TResult  $operation
     * @return TResult
     */
    private function underRefreshLock(callable $operation, bool $required): mixed
    {
        if ($this->insideRefreshLock) {
            throw $this->failure(TokenRefreshFailure::LockAcquisitionFailed);
        }

        try {
            $lock = TokenRefreshLock::forCache($this->cache, $this->lockKey(), $this->lockSeconds());
        } catch (Throwable) {
            throw $this->failure(TokenRefreshFailure::LockAcquisitionFailed);
        }

        if ($lock === null && $required) {
            throw $this->failure(TokenRefreshFailure::LockUnavailable);
        }

        if ($lock !== null) {
            $this->acquireRefreshLock($lock);
        }

        $this->insideRefreshLock = true;

        try {
            $this->assertLockOwned($lock);

            return $operation($lock);
        } finally {
            $this->insideRefreshLock = false;

            if ($lock !== null) {
                try {
                    $lock->release();
                } catch (Throwable) {
                    // The lock expires even when the cache backend cannot release it immediately.
                }
            }
        }
    }

    private function acquireRefreshLock(TokenRefreshLock $lock): void
    {
        $attempts = $this->refreshAttempts();

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                if ($lock->acquire($this->lockWaitSeconds(), max(50, $this->refreshRetrySleepMilliseconds()), $this->sleepMilliseconds(...))) {
                    return;
                }
            } catch (Throwable) {
                throw $this->failure(TokenRefreshFailure::LockAcquisitionFailed, attempts: $attempt);
            }

            if ($attempt < $attempts) {
                $this->sleepMilliseconds($this->refreshRetrySleepMilliseconds());
            }
        }

        throw $this->failure(TokenRefreshFailure::LockAcquisitionFailed, attempts: $attempts);
    }

    private function assertLockOwned(?TokenRefreshLock $lock): void
    {
        try {
            if ($lock === null || $lock->isOwned()) {
                return;
            }
        } catch (Throwable) {
            // Treat an unverified lease as lost.
        }

        throw $this->failure(TokenRefreshFailure::LockAcquisitionFailed);
    }

    private function lockKey(): string
    {
        $key = $this->config->get('vandar.tokens.lock_key', 'vandar.tokens.refresh.lock');

        return is_string($key) && $key !== '' ? $key : 'vandar.tokens.refresh.lock';
    }

    private function lockSeconds(): int
    {
        $httpSeconds = max($this->httpTimeoutSeconds(), $this->httpConnectTimeoutSeconds());
        $retrySeconds = max($this->maxRetryAfterSeconds(), (int) ceil($this->refreshRetrySleepMilliseconds() / 1000));
        $minimum = ($this->refreshAttempts() * $httpSeconds) + (($this->refreshAttempts() - 1) * $retrySeconds) + 10;

        return max($this->intConfig('vandar.tokens.lock_seconds', 30, 1), $minimum);
    }

    private function httpTimeoutSeconds(): int
    {
        return $this->intConfig('vandar.http.timeout', 20, 1);
    }

    private function httpConnectTimeoutSeconds(): int
    {
        return $this->intConfig('vandar.http.connect_timeout', 10, 1);
    }

    private function lockWaitSeconds(): int
    {
        return $this->intConfig('vandar.tokens.lock_wait_seconds', 5, 0);
    }

    private function refreshAttempts(): int
    {
        return $this->intConfig('vandar.tokens.refresh_attempts', 3, 1);
    }

    private function refreshRetrySleepMilliseconds(): int
    {
        return $this->intConfig('vandar.tokens.refresh_retry_sleep_ms', 250, 0);
    }

    private function refreshBeforeSeconds(): int
    {
        $value = $this->config->get('vandar.tokens.refresh_before_expiration_seconds', 3600);

        return is_numeric($value) ? (int) $value : 3600;
    }

    private function maxRetryAfterSeconds(): int
    {
        return $this->intConfig('vandar.rate_limit.max_retry_after_seconds', 3, 0);
    }

    private function rateLimitDelay(?int $retryAfter): ?int
    {
        if (! $this->boolConfig('vandar.rate_limit.aware', true)) {
            return null;
        }

        if ($retryAfter === null || ! $this->boolConfig('vandar.rate_limit.respect_retry_after', true)) {
            return $this->refreshRetrySleepMilliseconds();
        }

        return $retryAfter <= $this->maxRetryAfterSeconds() ? $retryAfter * 1000 : null;
    }

    private function intConfig(string $key, int $default, int $minimum): int
    {
        $value = $this->config->get($key, $default);

        return max($minimum, is_numeric($value) ? (int) $value : $default);
    }

    private function boolConfig(string $key, bool $default): bool
    {
        $value = $this->config->get($key, $default);

        if (is_bool($value) || is_string($value) || is_numeric($value)) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
        }

        return $default;
    }

    private function sleepMilliseconds(int $milliseconds): void
    {
        if ($milliseconds <= 0) {
            return;
        }

        if (self::$sleepUsing instanceof Closure) {
            (self::$sleepUsing)($milliseconds);

            return;
        }

        usleep($milliseconds * 1000);
    }

    private function missingCredentials(): VandarTokenUnavailableException
    {
        return new VandarTokenUnavailableException('No Vandar refresh token is available.', context: [
            'reason' => 'missing_credentials',
            'remote_outcome_unknown' => false,
            'attempts' => 0,
            'status' => 0,
        ]);
    }

    private function failure(TokenRefreshFailure $reason, int $status = 0, int $attempts = 0, bool $unknown = false, ?int $retryAfter = null): VandarTokenRefreshException
    {
        $context = [
            'reason' => $reason->value,
            'remote_outcome_unknown' => $unknown,
            'attempts' => $attempts,
            'lock_wait_seconds' => $this->lockWaitSeconds(),
        ];

        if ($retryAfter !== null) {
            $context['retry_after_seconds'] = $retryAfter;
        }

        return new VandarTokenRefreshException(
            status: $status,
            response: $status > 0 ? ['status' => $status] : [],
            context: $context,
        );
    }
}
