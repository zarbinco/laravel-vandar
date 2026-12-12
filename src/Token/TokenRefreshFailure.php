<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Token;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Psr\Http\Client\NetworkExceptionInterface;
use SensitiveParameter;
use Throwable;
use Zarbinco\LaravelVandar\Exceptions\VandarRequestException;

/** @internal */
enum TokenRefreshFailure: string
{
    case Unauthorized = 'unauthorized';
    case Forbidden = 'forbidden';
    case RateLimited = 'rate_limited';
    case ServerError = 'server_error';
    case ConnectionFailure = 'connection_failure';
    case Timeout = 'timeout';
    case UnknownRemoteOutcome = 'unknown_remote_outcome';
    case InvalidResponse = 'invalid_response';
    case LockUnavailable = 'lock_unavailable';
    case LockAcquisitionFailed = 'lock_acquisition_failed';
    case PersistenceFailed = 'persistence_failed';
    case StoreReadFailed = 'store_read_failed';
    case HttpError = 'http_error';

    public static function forStatus(int $status): self
    {
        return match (true) {
            $status === 401 => self::Unauthorized,
            $status === 403 => self::Forbidden,
            $status === 429 => self::RateLimited,
            $status === 408 => self::Timeout,
            $status >= 500 => self::ServerError,
            default => self::HttpError,
        };
    }

    /** @return array{self, bool} The failure and whether the request might have reached Vandar. */
    public static function forTransport(#[SensitiveParameter] Throwable $exception): array
    {
        $failure = self::UnknownRemoteOutcome;

        // Only unwrap exceptions the package HTTP client and Laravel use to pass along this request's failure.
        if ($exception instanceof VandarRequestException && $exception->status() === 0) {
            $exception = $exception->getPrevious();
        }

        if ($exception instanceof ConnectionException) {
            if (self::reportsTimeout($exception)) {
                return [self::Timeout, true];
            }

            $failure = self::ConnectionFailure;
            $exception = $exception->getPrevious();
        }

        if (! $exception instanceof TransferException) {
            return [$failure, true];
        }

        $errno = $exception instanceof ConnectException ? self::curlErrno($exception) : null;

        if ($errno === 28 || self::reportsTimeout($exception)) {
            return [self::Timeout, true];
        }

        if (in_array($errno, [5, 6, 7], true)) {
            return [self::ConnectionFailure, false];
        }

        return [$exception instanceof NetworkExceptionInterface ? self::ConnectionFailure : $failure, true];
    }

    private static function curlErrno(#[SensitiveParameter] TransferException $exception): ?int
    {
        if (is_callable([$exception, 'getHandlerContext'])) {
            $context = $exception->getHandlerContext();
            $errno = is_array($context) ? ($context['errno'] ?? null) : null;

            if (is_int($errno)) {
                return $errno;
            }
        }

        // Guzzle 8 removed handler context. Both cURL factories put the errno at the start of the transport message.
        return preg_match('/\AcURL error (\d+): /', $exception->getMessage(), $matches) === 1
            ? (int) $matches[1]
            : null;
    }

    private static function reportsTimeout(#[SensitiveParameter] Throwable $exception): bool
    {
        return preg_match('/\AcURL error 28:|\b(?:timed?\s*out|timeout)\b/i', $exception->getMessage()) === 1;
    }
}
