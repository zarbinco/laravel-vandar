<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Token;

use Closure;
use Illuminate\Cache\NoLock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository as CacheRepository;

/** @internal */
final class TokenRefreshLock
{
    private int|float|null $acquiredAt = null;

    /**
     * @param  Closure(): bool  $get
     * @param  Closure(): void  $release
     * @param  (Closure(int): bool)|null  $block
     * @param  (Closure(): bool)|null  $ownsLock
     */
    private function __construct(
        private readonly Closure $get,
        private readonly Closure $release,
        private readonly ?Closure $block,
        private readonly ?Closure $ownsLock,
        private readonly int $leaseSeconds,
    ) {}

    public static function forCache(CacheRepository $cache, string $key, int $seconds): ?self
    {
        $provider = method_exists($cache, 'lock') ? $cache : $cache->getStore();

        if (! is_callable([$provider, 'lock'])) {
            return null;
        }

        $lock = $provider->lock($key, $seconds);

        if ($lock instanceof NoLock || ! is_object($lock) || ! is_callable([$lock, 'get']) || ! is_callable([$lock, 'release'])) {
            return null;
        }

        return new self(
            get: static fn (): bool => (bool) $lock->get(),
            release: static function () use ($lock): void {
                $lock->release();
            },
            block: is_callable([$lock, 'block']) ? static fn (int $wait): bool => (bool) $lock->block($wait) : null,
            ownsLock: is_callable([$lock, 'isOwnedByCurrentProcess']) ? static fn (): bool => (bool) $lock->isOwnedByCurrentProcess() : null,
            leaseSeconds: $seconds,
        );
    }

    /** @param  callable(int): void  $sleep */
    public function acquire(int $seconds, int $pollMilliseconds, callable $sleep): bool
    {
        if (! $this->getWithin($seconds, $pollMilliseconds, $sleep)) {
            return false;
        }

        $this->acquiredAt = hrtime(true);

        return true;
    }

    /** @param  callable(int): void  $sleep */
    private function getWithin(int $seconds, int $pollMilliseconds, callable $sleep): bool
    {
        $remaining = $seconds * 1000;

        while (! ($this->get)()) {
            if ($remaining <= 0) {
                return false;
            }

            if ($this->block !== null) {
                try {
                    return ($this->block)($seconds);
                } catch (LockTimeoutException) {
                    return false;
                }
            }

            $delay = min($pollMilliseconds, $remaining);
            $sleep($delay);
            $remaining -= $delay;
        }

        return true;
    }

    public function isOwned(): bool
    {
        return $this->acquiredAt !== null
            && hrtime(true) - $this->acquiredAt < $this->leaseSeconds * 1_000_000_000
            && ($this->ownsLock === null || ($this->ownsLock)());
    }

    public function release(): void
    {
        ($this->release)();
    }
}
